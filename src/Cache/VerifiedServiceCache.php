<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Cache;

use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

/**
 * Bounded local copy of already-verified service views.
 * Expired entries are not trusted. Secrets are not stored.
 */
interface VerifiedServiceCache
{
    public function put(ServiceView $view, UtcTimestamp $cachedUntil): void;

    public function get(ServiceId $serviceId, UtcTimestamp $now): ?ServiceView;

    public function forget(ServiceId $serviceId): void;
}
