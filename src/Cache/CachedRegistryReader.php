<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Cache;

use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\RegistryReader;
use Gemvc\Mesh\Contracts\Registry\RegistrySnapshot;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Identity\Clock\InstantClock;

/**
 * Uses a remote or local reader. On transport failure, a still-valid cached view may be used.
 * Expired cache plus an unavailable registry fails closed.
 */
final class CachedRegistryReader implements RegistryReader
{
    public function __construct(
        private readonly RegistryReader $inner,
        private readonly VerifiedServiceCache $cache,
        private readonly InstantClock $clock,
        private readonly int $cacheSeconds = 30,
    ) {
        if ($this->cacheSeconds < 1 || $this->cacheSeconds > 3600) {
            throw new \InvalidArgumentException('Discovery cache lifetime must be 1 to 3600 seconds.');
        }
    }

    public function lookup(ServiceId $serviceId): ServiceView
    {
        $now = $this->clock->now();
        $cached = $this->cache->get($serviceId, $now);
        if ($cached !== null) {
            return $cached;
        }
        try {
            $fresh = $this->inner->lookup($serviceId);
        } catch (NoSuitableInstanceException $exception) {
            $this->cache->forget($serviceId);
            throw $exception;
        }
        $this->cache->put($fresh, $this->until($fresh, $now));

        return $fresh;
    }

    public function snapshot(): RegistrySnapshot
    {
        return $this->inner->snapshot();
    }

    private function until(ServiceView $view, \Gemvc\Mesh\Contracts\Support\UtcTimestamp $now): \Gemvc\Mesh\Contracts\Support\UtcTimestamp
    {
        $candidate = $now->instant->modify('+' . $this->cacheSeconds . ' seconds');
        $limit = $view->definition->notAfter->instant;
        foreach ($view->instances as $instance) {
            if ($instance->notAfter->instant < $limit) {
                $limit = $instance->notAfter->instant;
            }
        }
        if ($candidate > $limit) {
            $candidate = $limit;
        }

        return new \Gemvc\Mesh\Contracts\Support\UtcTimestamp($candidate);
    }
}
