<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Registry\Canonical\CanonicalDefinition;
use Gemvc\Mesh\Registry\Canonical\CanonicalInstance;
use Gemvc\Mesh\Registry\Canonical\Json;
use Gemvc\Mesh\Registry\Document\SignedDocumentCodec;

/**
 * Exclusive-locked JSON file. Suitable for request-oriented PHP when the file is shared
 * across requests on one host. This is not a distributed database.
 */
final class FileRegistryStore implements RegistryStore
{
    public function __construct(private readonly string $path)
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new InvalidContractException('Registry store path is invalid.');
        }
    }

    public function load(): RegistryState
    {
        $handle = $this->open();
        try {
            return $this->decode(stream_get_contents($handle));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function save(RegistryState $state): void
    {
        $handle = $this->open();
        try {
            $this->write($handle, $state);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param callable(RegistryState): RegistryState $mutation
     */
    public function transact(callable $mutation): RegistryState
    {
        $handle = $this->open();
        try {
            $next = $mutation($this->decode(stream_get_contents($handle)));
            $this->write($handle, $next);

            return $next;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @param resource $handle */
    private function write($handle, RegistryState $state): void
    {
        $json = Json::encode($this->encode($state));
        rewind($handle);
        if (ftruncate($handle, 0) === false || fwrite($handle, $json) === false) {
            throw new InvalidContractException('Registry store could not be written.');
        }
        fflush($handle);
    }

    /** @return resource */
    private function open()
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new InvalidContractException('Registry store directory could not be created.');
        }
        $handle = fopen($this->path, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new InvalidContractException('Registry store could not be locked.');
        }
        rewind($handle);

        return $handle;
    }

    /**
     * @return array<string, mixed>
     */
    private function encode(RegistryState $state): array
    {
        $definitions = [];
        foreach ($state->definitions as $stored) {
            $definitions[] = SignedDocumentCodec::toArray($stored->document);
        }
        $instances = [];
        foreach ($state->instances as $stored) {
            $instances[] = SignedDocumentCodec::toArray($stored->document);
        }
        $removed = [];
        foreach ($state->removedDigests as $instanceId => $digest) {
            $removed[] = ['digest' => $digest, 'instance_id' => $instanceId];
        }

        return [
            'definitions' => $definitions,
            'instances' => $instances,
            'removed' => $removed,
            'revision' => $state->revision->value,
        ];
    }

    private function decode(string|false $raw): RegistryState
    {
        if ($raw === false || $raw === '') {
            return RegistryState::empty();
        }
        $root = Json::object($raw);
        $revision = $root['revision'] ?? null;
        if (!is_int($revision)) {
            throw new InvalidContractException('Registry store revision is invalid.');
        }
        $definitions = [];
        foreach ($this->documents($root['definitions'] ?? null) as $document) {
            $decoded = CanonicalDefinition::decode($document->payloadJson);
            $definitions[$decoded['definition']->serviceId->value] = new StoredDefinition(
                $decoded['credential'],
                $decoded['definition'],
                $document,
            );
        }
        $instances = [];
        foreach ($this->documents($root['instances'] ?? null) as $document) {
            $decoded = CanonicalInstance::decode($document->payloadJson);
            $instances[$decoded['instance']->instanceId->value] = new StoredInstance(
                $decoded['credential'],
                $decoded['instance'],
                $document,
            );
        }

        return new RegistryState(new Revision($revision), $definitions, $instances, $this->removedDigests($root['removed'] ?? []));
    }

    /**
     * @param mixed $value
     * @return list<\Gemvc\Mesh\Contracts\Security\SignedDocument>
     */
    private function documents(mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
            throw new InvalidContractException('Registry store document list is invalid.');
        }
        $documents = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                throw new InvalidContractException('Registry store document list is invalid.');
            }
            $documents[] = SignedDocumentCodec::fromArray($row);
        }

        return $documents;
    }

    /**
     * @return array<string, string>
     */
    private function removedDigests(mixed $value): array
    {
        if ($value === [] || $value === null) {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidContractException('Registry store removal tombstones are invalid.');
        }
        $removed = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                throw new InvalidContractException('Registry store removal tombstones are invalid.');
            }
            $instanceId = $row['instance_id'] ?? null;
            $digest = $row['digest'] ?? null;
            if (!is_string($instanceId) || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/', $digest) !== 1) {
                throw new InvalidContractException('Registry store removal tombstones are invalid.');
            }
            $removed[$instanceId] = $digest;
        }

        return $removed;
    }
}
