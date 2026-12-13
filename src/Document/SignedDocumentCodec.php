<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Document;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\KeyId;
use Gemvc\Mesh\Contracts\Payload\ApplicationPayload;
use Gemvc\Mesh\Contracts\Security\Signature;
use Gemvc\Mesh\Contracts\Security\SignedDocument;
use Gemvc\Mesh\Registry\Canonical\Json;

final class SignedDocumentCodec
{
    /**
     * @return array{payload_json: string, schema_version: int, signature_alg: string, signature_jws: string, signature_kid: string}
     */
    public static function toArray(SignedDocument $document): array
    {
        return [
            'payload_json' => $document->payloadJson,
            'schema_version' => $document->schemaVersion,
            'signature_alg' => $document->signature->algorithm,
            'signature_jws' => $document->signature->detachedJws,
            'signature_kid' => $document->signature->keyId->value,
        ];
    }

    /**
     * @param array<mixed> $row
     */
    public static function fromArray(array $row): SignedDocument
    {
        $payload = $row['payload_json'] ?? null;
        $schema = $row['schema_version'] ?? null;
        $alg = $row['signature_alg'] ?? null;
        $jws = $row['signature_jws'] ?? null;
        $kid = $row['signature_kid'] ?? null;
        if (!is_string($payload) || !is_int($schema) || !is_string($alg) || !is_string($jws) || !is_string($kid)) {
            throw new InvalidContractException('Signed document encoding is invalid.');
        }

        return new SignedDocument($payload, new Signature(new KeyId($kid), $alg, $jws), $schema);
    }

    public static function toPayload(SignedDocument $document): ApplicationPayload
    {
        return new ApplicationPayload(Json::encode(self::toArray($document)), 'application/json');
    }

    public static function fromPayload(ApplicationPayload $payload): SignedDocument
    {
        return self::fromArray(Json::object($payload->bytes));
    }
}
