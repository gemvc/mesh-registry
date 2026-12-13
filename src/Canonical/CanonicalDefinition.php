<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Canonical;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Identity\KeyId;
use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Identity\TrustAnchor;
use Gemvc\Mesh\Contracts\Manifest\EventEndpoint;
use Gemvc\Mesh\Contracts\Manifest\HttpEndpoint;
use Gemvc\Mesh\Contracts\Manifest\HttpMethod;
use Gemvc\Mesh\Contracts\Manifest\MessageEndpoint;
use Gemvc\Mesh\Contracts\Manifest\OperationRef;
use Gemvc\Mesh\Contracts\Manifest\ServiceDefinition;
use Gemvc\Mesh\Contracts\Manifest\TransportKind;
use Gemvc\Mesh\Contracts\Security\AuthorizationPolicy;
use Gemvc\Mesh\Contracts\Security\AuthRequirement;
use Gemvc\Mesh\Contracts\Support\PublicMaterial;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

final class CanonicalDefinition
{
    public static function encode(CredentialId $credentialId, ServiceDefinition $definition): string
    {
        return Json::encode([
            'credential_id' => $credentialId->value,
            'definition' => [
                'contract_version' => $definition->contractVersion,
                'event_endpoints' => array_map(self::event(...), $definition->eventEndpoints),
                'http_endpoints' => array_map(self::http(...), $definition->httpEndpoints),
                'manifest_version' => $definition->manifestVersion,
                'message_endpoints' => array_map(self::message(...), $definition->messageEndpoints),
                'network_id' => $definition->networkId->value,
                'not_after' => Json::stamp($definition->notAfter->instant),
                'not_before' => Json::stamp($definition->notBefore->instant),
                'public_keys' => array_map(self::anchor(...), $definition->publicKeys),
                'revision' => $definition->revision->value,
                'service_id' => $definition->serviceId->value,
                'transports' => array_map(static fn (TransportKind $kind): string => $kind->value, $definition->transports),
            ],
        ]);
    }

    /**
     * @return array{credential: CredentialId, definition: ServiceDefinition}
     */
    public static function decode(string $json): array
    {
        $root = Json::object($json);
        $credential = $root['credential_id'] ?? null;
        $body = $root['definition'] ?? null;
        if (!is_string($credential) || !is_array($body) || array_is_list($body)) {
            throw new InvalidContractException('Service definition document is invalid.');
        }
        $transports = [];
        $rawTransports = $body['transports'] ?? null;
        if (!is_array($rawTransports)) {
            throw new InvalidContractException('Service definition transports are invalid.');
        }
        foreach ($rawTransports as $raw) {
            if (!is_string($raw)) {
                throw new InvalidContractException('Service definition transports are invalid.');
            }
            $kind = TransportKind::tryFrom($raw);
            if ($kind === null) {
                throw new InvalidContractException('Service definition transport is unknown.');
            }
            $transports[] = $kind;
        }
        $http = [];
        foreach (self::list($body['http_endpoints'] ?? null) as $row) {
            $http[] = self::httpFrom($row);
        }
        $messages = [];
        foreach (self::list($body['message_endpoints'] ?? null) as $row) {
            $messages[] = self::messageFrom($row);
        }
        $events = [];
        foreach (self::list($body['event_endpoints'] ?? null) as $row) {
            $events[] = self::eventFrom($row);
        }
        $keys = [];
        foreach (self::list($body['public_keys'] ?? null) as $row) {
            $keys[] = self::anchorFrom($row);
        }
        $network = self::string($body, 'network_id');
        $service = self::string($body, 'service_id');
        $contract = self::string($body, 'contract_version');
        $revision = $body['revision'] ?? null;
        $manifest = $body['manifest_version'] ?? null;
        if (!is_int($revision) || !is_int($manifest)) {
            throw new InvalidContractException('Service definition revision is invalid.');
        }

        return [
            'credential' => new CredentialId($credential),
            'definition' => new ServiceDefinition(
                $manifest,
                new NetworkId($network),
                new ServiceId($service),
                $contract,
                new Revision($revision),
                UtcTimestamp::parse(self::string($body, 'not_before')),
                UtcTimestamp::parse(self::string($body, 'not_after')),
                $transports,
                $http,
                $messages,
                $events,
                $keys,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function http(HttpEndpoint $endpoint): array
    {
        return [
            'http_method' => $endpoint->httpMethod->value,
            'idempotent' => $endpoint->operation->idempotent,
            'input_schema_ref' => $endpoint->operation->inputSchemaRef,
            'operation_method' => $endpoint->operation->apiMethod,
            'operation_service' => $endpoint->operation->apiService,
            'output_schema_ref' => $endpoint->operation->outputSchemaRef,
            'path' => $endpoint->path,
            'permissions' => $endpoint->operation->policy->permissions,
            'requirement' => $endpoint->operation->policy->requirement->value,
        ];
    }

    /**
     * @param array<mixed> $row
     */
    private static function httpFrom(array $row): HttpEndpoint
    {
        $method = HttpMethod::tryFrom(self::field($row, 'http_method'));
        if ($method === null) {
            throw new InvalidContractException('HTTP method is unknown.');
        }

        return new HttpEndpoint(self::operation($row), $method, self::field($row, 'path'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function message(MessageEndpoint $endpoint): array
    {
        return [
            'command_name' => $endpoint->commandName,
            'idempotent' => $endpoint->operation->idempotent,
            'input_schema_ref' => $endpoint->operation->inputSchemaRef,
            'operation_method' => $endpoint->operation->apiMethod,
            'operation_service' => $endpoint->operation->apiService,
            'output_schema_ref' => $endpoint->operation->outputSchemaRef,
            'permissions' => $endpoint->operation->policy->permissions,
            'requirement' => $endpoint->operation->policy->requirement->value,
        ];
    }

    /**
     * @param array<mixed> $row
     */
    private static function messageFrom(array $row): MessageEndpoint
    {
        return new MessageEndpoint(self::operation($row), self::field($row, 'command_name'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function event(EventEndpoint $endpoint): array
    {
        return [
            'event_type' => $endpoint->eventType,
            'idempotent' => $endpoint->operation->idempotent,
            'input_schema_ref' => $endpoint->operation->inputSchemaRef,
            'operation_method' => $endpoint->operation->apiMethod,
            'operation_service' => $endpoint->operation->apiService,
            'output_schema_ref' => $endpoint->operation->outputSchemaRef,
            'permissions' => $endpoint->operation->policy->permissions,
            'requirement' => $endpoint->operation->policy->requirement->value,
        ];
    }

    /**
     * @param array<mixed> $row
     */
    private static function eventFrom(array $row): EventEndpoint
    {
        return new EventEndpoint(self::operation($row), self::field($row, 'event_type'));
    }

    /**
     * @param array<mixed> $row
     */
    private static function operation(array $row): OperationRef
    {
        $requirement = AuthRequirement::tryFrom(self::field($row, 'requirement'));
        if ($requirement === null) {
            throw new InvalidContractException('Authorization requirement is unknown.');
        }
        $permissions = $row['permissions'] ?? null;
        if (!is_array($permissions)) {
            throw new InvalidContractException('Permissions are invalid.');
        }
        $list = [];
        foreach ($permissions as $permission) {
            if (!is_string($permission)) {
                throw new InvalidContractException('Permissions are invalid.');
            }
            $list[] = $permission;
        }
        $input = $row['input_schema_ref'] ?? null;
        $output = $row['output_schema_ref'] ?? null;
        $idempotent = $row['idempotent'] ?? null;
        if (!is_bool($idempotent)) {
            throw new InvalidContractException('Idempotent flag is invalid.');
        }

        return new OperationRef(
            self::field($row, 'operation_service'),
            self::field($row, 'operation_method'),
            new AuthorizationPolicy($requirement, $list),
            $idempotent,
            is_string($input) ? $input : null,
            is_string($output) ? $output : null,
        );
    }

    /**
     * @return array{algorithm: string, key_id: string, public_key: string}
     */
    private static function anchor(TrustAnchor $anchor): array
    {
        return [
            'algorithm' => $anchor->algorithm,
            'key_id' => $anchor->keyId->value,
            'public_key' => $anchor->publicKey->value,
        ];
    }

    /**
     * @param array<mixed> $row
     */
    private static function anchorFrom(array $row): TrustAnchor
    {
        return new TrustAnchor(
            new KeyId(self::field($row, 'key_id')),
            self::field($row, 'algorithm'),
            new PublicMaterial(self::field($row, 'public_key')),
        );
    }

    /**
     * @param mixed $value
     * @return list<array<mixed>>
     */
    private static function list(mixed $value): array
    {
        if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
            throw new InvalidContractException('Endpoint list is invalid.');
        }
        $rows = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                throw new InvalidContractException('Endpoint list is invalid.');
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param array<mixed> $row
     */
    private static function field(array $row, string $name): string
    {
        $value = $row[$name] ?? null;
        if (!is_string($value) || $value === '') {
            throw new InvalidContractException('Registry field ' . $name . ' is invalid.');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function string(array $body, string $name): string
    {
        $value = $body[$name] ?? null;
        if (!is_string($value) || $value === '') {
            throw new InvalidContractException('Registry field ' . $name . ' is invalid.');
        }

        return $value;
    }
}
