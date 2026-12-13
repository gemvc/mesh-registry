<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Canonical;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;

final class CanonicalRemoval
{
    public static function encode(CredentialId $credentialId, ServiceId $serviceId, InstanceId $instanceId): string
    {
        return Json::encode([
            'action' => 'remove_instance',
            'credential_id' => $credentialId->value,
            'instance_id' => $instanceId->value,
            'service_id' => $serviceId->value,
        ]);
    }

    /**
     * @return array{credential: CredentialId, service: ServiceId, instance: InstanceId}
     */
    public static function decode(string $json): array
    {
        $root = Json::object($json);
        if (($root['action'] ?? null) !== 'remove_instance') {
            throw new InvalidContractException('Removal document is invalid.');
        }
        $credential = $root['credential_id'] ?? null;
        $service = $root['service_id'] ?? null;
        $instance = $root['instance_id'] ?? null;
        if (!is_string($credential) || !is_string($service) || !is_string($instance)) {
            throw new InvalidContractException('Removal document is invalid.');
        }

        return [
            'credential' => new CredentialId($credential),
            'service' => new ServiceId($service),
            'instance' => new InstanceId($instance),
        ];
    }
}
