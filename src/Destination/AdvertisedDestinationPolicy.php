<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Destination;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;

/**
 * Local operator policy for advertised instance URLs.
 * A registry record is metadata. It does not override TLS verification or become an open proxy.
 * URL parsing is local so Registry core does not require mesh-http.
 */
final readonly class AdvertisedDestinationPolicy
{
    /**
     * @param list<string> $allowedHostSuffixes empty means any host InstanceRecord already accepted
     */
    public function __construct(
        public bool $allowPlainHttp,
        public array $allowedHostSuffixes = [],
    ) {
    }

    public function assertAllowed(InstanceRecord $instance): void
    {
        $parts = parse_url($instance->baseUrl);
        if (!is_array($parts)) {
            throw new MembershipRejected('Advertised destination is not a usable instance URL.');
        }
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            throw new MembershipRejected('Advertised destination is not a usable instance URL.');
        }
        $path = $parts['path'] ?? '';
        if ($path !== '' && $path !== '/') {
            throw new MembershipRejected('Advertised destination must not include an application path.');
        }
        if ($scheme === 'http' && !$this->allowPlainHttp) {
            throw new MembershipRejected('Plain HTTP destinations are not authorized.');
        }
        if ($this->allowedHostSuffixes === []) {
            return;
        }
        foreach ($this->allowedHostSuffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return;
            }
        }
        throw new MembershipRejected('Advertised host is outside the local destination policy.');
    }
}
