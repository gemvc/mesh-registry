<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Http;

use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Identity\TrustAnchor;
use Gemvc\Mesh\Contracts\Manifest\ServiceDefinition;
use Gemvc\Mesh\Contracts\Manifest\TransportKind;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

final class RegistryServiceDefinition
{
    public static function create(
        NetworkId $network,
        ServiceId $serviceId,
        string $contractVersion,
        TrustAnchor $issuer,
        UtcTimestamp $notBefore,
        UtcTimestamp $notAfter,
    ): ServiceDefinition {
        return new ServiceDefinition(
            2,
            $network,
            $serviceId,
            $contractVersion,
            new Revision(1),
            $notBefore,
            $notAfter,
            [TransportKind::Http],
            RegistryEndpoints::http(),
            [],
            [],
            [$issuer],
        );
    }
}
