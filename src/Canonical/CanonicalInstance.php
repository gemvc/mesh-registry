<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Canonical;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

final class CanonicalInstance
{
    public static function encode(CredentialId $credentialId, InstanceRecord $instance): string
    {
        return Json::encode([
            'base_url' => $instance->baseUrl,
            'credential_id' => $credentialId->value,
            'definition_revision' => $instance->definitionRevision->value,
            'instance_id' => $instance->instanceId->value,
            'not_after' => Json::stamp($instance->notAfter->instant),
            'service_id' => $instance->serviceId->value,
        ]);
    }

    /**
     * @return array{credential: CredentialId, instance: InstanceRecord}
     */
    public static function decode(string $json): array
    {
        $root = Json::object($json);
        $credential = $root['credential_id'] ?? null;
        $revision = $root['definition_revision'] ?? null;
        if (!is_string($credential) || !is_int($revision)) {
            throw new InvalidContractException('Instance document is invalid.');
        }
        $service = $root['service_id'] ?? null;
        $instanceId = $root['instance_id'] ?? null;
        $url = $root['base_url'] ?? null;
        $notAfter = $root['not_after'] ?? null;
        if (!is_string($service) || !is_string($instanceId) || !is_string($url) || !is_string($notAfter)) {
            throw new InvalidContractException('Instance document is invalid.');
        }

        return [
            'credential' => new CredentialId($credential),
            'instance' => new InstanceRecord(
                new ServiceId($service),
                new InstanceId($instanceId),
                new Revision($revision),
                $url,
                UtcTimestamp::parse($notAfter),
            ),
        ];
    }
}
