<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Discovery;

use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

/**
 * Discovery metadata TTL only. Cached views do not authorize outbound communication.
 * Membership, revocation freshness, and destination policy are checked at send time.
 */
final class CacheValidity
{
    public static function until(ServiceView $view, UtcTimestamp $now, int $cacheSeconds): UtcTimestamp
    {
        $candidate = $now->instant->modify('+' . $cacheSeconds . ' seconds');
        $limit = $view->definition->notAfter->instant;
        foreach ($view->instances as $instance) {
            if ($instance->notAfter->instant < $limit) {
                $limit = $instance->notAfter->instant;
            }
        }
        if ($candidate > $limit) {
            $candidate = $limit;
        }

        return new UtcTimestamp($candidate);
    }
}
