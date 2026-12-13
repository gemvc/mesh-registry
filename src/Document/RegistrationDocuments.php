<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Document;

use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\KeyId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Manifest\ServiceDefinition;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Security\SignedDocument;
use Gemvc\Mesh\Identity\Jws\Rs256Signer;
use Gemvc\Mesh\Registry\Canonical\CanonicalDefinition;
use Gemvc\Mesh\Registry\Canonical\CanonicalInstance;
use Gemvc\Mesh\Registry\Canonical\CanonicalRemoval;

final class RegistrationDocuments
{
    public static function definition(
        Rs256Signer $signer,
        KeyId $memberKeyId,
        CredentialId $credentialId,
        ServiceDefinition $definition,
    ): SignedDocument {
        $payload = CanonicalDefinition::encode($credentialId, $definition);

        return new SignedDocument($payload, $signer->sign($payload, $memberKeyId), 1);
    }

    public static function instance(
        Rs256Signer $signer,
        KeyId $memberKeyId,
        CredentialId $credentialId,
        InstanceRecord $instance,
    ): SignedDocument {
        $payload = CanonicalInstance::encode($credentialId, $instance);

        return new SignedDocument($payload, $signer->sign($payload, $memberKeyId), 1);
    }

    public static function removal(
        Rs256Signer $signer,
        KeyId $memberKeyId,
        CredentialId $credentialId,
        ServiceId $serviceId,
        InstanceId $instanceId,
        string $registrationDigest,
    ): SignedDocument {
        $payload = CanonicalRemoval::encode($credentialId, $serviceId, $instanceId, $registrationDigest);

        return new SignedDocument($payload, $signer->sign($payload, $memberKeyId), 1);
    }

    public static function digest(SignedDocument $document): string
    {
        return hash('sha256', $document->payloadJson);
    }
}
