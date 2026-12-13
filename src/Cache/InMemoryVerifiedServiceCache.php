<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Cache;

use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

final class InMemoryVerifiedServiceCache implements VerifiedServiceCache
{
    /** @var array<string, array{until: UtcTimestamp, view: ServiceView}> */
    private array $entries = [];

    public function __construct(private readonly int $maxServices = 64)
    {
        if ($this->maxServices < 1) {
            throw new \InvalidArgumentException('Verified cache size must be at least 1.');
        }
    }

    public function put(ServiceView $view, UtcTimestamp $cachedUntil): void
    {
        $key = $view->definition->serviceId->value;
        if (!isset($this->entries[$key]) && count($this->entries) >= $this->maxServices) {
            $this->evictOldest();
        }
        $this->entries[$key] = ['until' => $cachedUntil, 'view' => $view];
    }

    public function get(ServiceId $serviceId, UtcTimestamp $now): ?ServiceView
    {
        $entry = $this->entries[$serviceId->value] ?? null;
        if ($entry === null) {
            return null;
        }
        if (!$now->isBefore($entry['until'])) {
            unset($this->entries[$serviceId->value]);

            return null;
        }

        return $entry['view'];
    }

    public function forget(ServiceId $serviceId): void
    {
        unset($this->entries[$serviceId->value]);
    }

    private function evictOldest(): void
    {
        $oldestKey = null;
        $oldestUntil = null;
        foreach ($this->entries as $key => $entry) {
            if ($oldestUntil === null || $entry['until']->isBefore($oldestUntil)) {
                $oldestUntil = $entry['until'];
                $oldestKey = $key;
            }
        }
        if ($oldestKey !== null) {
            unset($this->entries[$oldestKey]);
        }
    }
}
