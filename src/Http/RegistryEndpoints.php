<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Http;

use Gemvc\Mesh\Contracts\Manifest\HttpEndpoint;
use Gemvc\Mesh\Contracts\Manifest\HttpMethod;
use Gemvc\Mesh\Contracts\Manifest\OperationRef;
use Gemvc\Mesh\Contracts\Security\AuthorizationPolicy;
use Gemvc\Mesh\Contracts\Security\AuthRequirement;

final class RegistryEndpoints
{
    public const API_SERVICE = 'Registry';

    /**
     * @return list<HttpEndpoint>
     */
    public static function http(): array
    {
        return [
            self::post('registerService', '/api/Registry/registerService', 'registry.register-service'),
            self::post('registerInstance', '/api/Registry/registerInstance', 'registry.register-instance'),
            self::post('renewInstance', '/api/Registry/renewInstance', 'registry.renew-instance'),
            self::post('removeInstance', '/api/Registry/removeInstance', 'registry.remove-instance'),
            self::post('lookup', '/api/Registry/lookup', 'registry.lookup'),
            self::post('snapshot', '/api/Registry/snapshot', 'registry.snapshot'),
        ];
    }

    private static function post(string $method, string $path, string $permission): HttpEndpoint
    {
        return new HttpEndpoint(
            new OperationRef(
                self::API_SERVICE,
                $method,
                new AuthorizationPolicy(AuthRequirement::Workload, [$permission]),
                true,
            ),
            HttpMethod::Post,
            $path,
        );
    }
}
