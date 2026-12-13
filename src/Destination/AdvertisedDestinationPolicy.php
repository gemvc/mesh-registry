<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Destination;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Http\Destination\DestinationGuard;

/**
 * Local operator policy for advertised instance URLs.
 * A registry record is metadata. It does not override TLS verification or become an open proxy.
 */
final readonly class AdvertisedDestinationPolicy
{
    /**
     * @param list<string> $allowedHostSuffixes empty means any host that DestinationGuard accepts
     */
    public function __construct(
        public bool $allowPlainHttp,
        public array $allowedHostSuffixes = [],
    ) {
    }

    public function assertAllowed(InstanceRecord $instance): void
    {
        try {
            $base = DestinationGuard::validatedBase($instance->baseUrl);
        } catch (\Throwable $exception) {
            throw new MembershipRejected('Advertised destination is not a usable instance URL.', 0, $exception);
        }
        if ($base['scheme'] === 'http' && !$this->allowPlainHttp) {
            throw new MembershipRejected('Plain HTTP destinations are not authorized.');
        }
        if ($this->allowedHostSuffixes === []) {
            return;
        }
        foreach ($this->allowedHostSuffixes as $suffix) {
            if ($base['host'] === $suffix || str_ends_with($base['host'], '.' . $suffix)) {
                return;
            }
        }
        throw new MembershipRejected('Advertised host is outside the local destination policy.');
    }
}
