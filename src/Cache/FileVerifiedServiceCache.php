<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Cache;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Registry\Canonical\CanonicalDefinition;
use Gemvc\Mesh\Registry\Canonical\CanonicalInstance;
use Gemvc\Mesh\Registry\Canonical\Json;
use Gemvc\Mesh\Contracts\Identity\CredentialId;

/**
 * Request-oriented cache. Entries expire. This file is not a cryptographic proof store.
 */
final class FileVerifiedServiceCache implements VerifiedServiceCache
{
    public function __construct(
        private readonly string $path,
        private readonly int $maxServices = 64,
    ) {
        if ($path === '' || str_contains($path, "\0") || $this->maxServices < 1) {
            throw new InvalidContractException('Verified cache path is invalid.');
        }
    }

    public function put(ServiceView $view, UtcTimestamp $cachedUntil): void
    {
        $handle = $this->open();
        try {
            $entries = $this->read($handle);
            $entries[$view->definition->serviceId->value] = [
                'cached_until' => Json::stamp($cachedUntil->instant),
                'definition_json' => CanonicalDefinition::encode(new CredentialId('cache-placeholder'), $view->definition),
                'instances_json' => array_map(
                    static fn (InstanceRecord $instance): string => CanonicalInstance::encode(new CredentialId('cache-placeholder'), $instance),
                    $view->instances,
                ),
            ];
            if (count($entries) > $this->maxServices) {
                $this->evict($entries);
            }
            $this->write($handle, $entries);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function get(ServiceId $serviceId, UtcTimestamp $now): ?ServiceView
    {
        $handle = $this->open();
        try {
            $entries = $this->read($handle);
            $row = $entries[$serviceId->value] ?? null;
            if (!is_array($row)) {
                return null;
            }
            $until = $row['cached_until'] ?? null;
            if (!is_string($until) || !$now->isBefore(UtcTimestamp::parse($until))) {
                unset($entries[$serviceId->value]);
                $this->write($handle, $entries);

                return null;
            }
            $definitionJson = $row['definition_json'] ?? null;
            $instancesJson = $row['instances_json'] ?? null;
            if (!is_string($definitionJson) || !is_array($instancesJson)) {
                return null;
            }
            $definition = CanonicalDefinition::decode($definitionJson)['definition'];
            $instances = [];
            foreach ($instancesJson as $json) {
                if (!is_string($json)) {
                    continue;
                }
                $instances[] = CanonicalInstance::decode($json)['instance'];
            }

            return new ServiceView($definition, $instances);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function forget(ServiceId $serviceId): void
    {
        $handle = $this->open();
        try {
            $entries = $this->read($handle);
            unset($entries[$serviceId->value]);
            $this->write($handle, $entries);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return resource */
    private function open()
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new InvalidContractException('Verified cache directory could not be created.');
        }
        $handle = fopen($this->path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new InvalidContractException('Verified cache could not be locked.');
        }
        rewind($handle);

        return $handle;
    }

    /**
     * @param resource $handle
     * @return array<string, mixed>
     */
    private function read(mixed $handle): array
    {
        if (!is_resource($handle)) {
            throw new InvalidContractException('Verified cache handle is invalid.');
        }
        $raw = stream_get_contents($handle);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            return [];
        }
        $entries = [];
        foreach ($decoded as $name => $value) {
            if (is_string($name)) {
                $entries[$name] = $value;
            }
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $entries
     */
    private function write(mixed $handle, array $entries): void
    {
        if (!is_resource($handle)) {
            throw new InvalidContractException('Verified cache handle is invalid.');
        }
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, Json::encode($entries));
        fflush($handle);
    }

    /**
     * @param array<string, mixed> $entries
     */
    private function evict(array &$entries): void
    {
        $oldestKey = array_key_first($entries);
        if (is_string($oldestKey)) {
            unset($entries[$oldestKey]);
        }
    }
}
