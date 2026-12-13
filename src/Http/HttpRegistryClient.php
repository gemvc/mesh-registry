<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Http;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Exception\TransportException;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Payload\ApplicationPayload;
use Gemvc\Mesh\Contracts\Registry\RegistryReader;
use Gemvc\Mesh\Contracts\Registry\RegistrySnapshot;
use Gemvc\Mesh\Contracts\Registry\RegistryWriter;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Routing\LogicalRoute;
use Gemvc\Mesh\Contracts\Manifest\HttpMethod;
use Gemvc\Mesh\Contracts\Security\Signature;
use Gemvc\Mesh\Contracts\Security\SignedDocument;
use Gemvc\Mesh\Contracts\Transport\HeaderMap;
use Gemvc\Mesh\Contracts\Transport\InvocationRequest;
use Gemvc\Mesh\Contracts\Transport\SynchronousInvoker;
use Gemvc\Mesh\Registry\Canonical\Json;
use Gemvc\Mesh\Registry\Document\SignedDocumentCodec;

/**
 * Authenticated HTTP adapter. The registry is not on the business data path.
 */
final class HttpRegistryClient implements RegistryWriter, RegistryReader
{
    public function __construct(
        private readonly SynchronousInvoker $invoker,
        private readonly ServiceId $registryServiceId,
        private readonly float $deadlineSeconds = 8.0,
    ) {
    }

    public function registerService(SignedDocument $definition): Revision
    {
        return $this->mutate('registerService', SignedDocumentCodec::toPayload($definition));
    }

    public function registerInstance(SignedDocument $instance): Revision
    {
        return $this->mutate('registerInstance', SignedDocumentCodec::toPayload($instance));
    }

    public function renewInstance(SignedDocument $instance): Revision
    {
        return $this->mutate('renewInstance', SignedDocumentCodec::toPayload($instance));
    }

    public function removeInstance(InstanceId $instanceId, Signature $authorization): Revision
    {
        return $this->mutate(
            'removeInstance',
            SignedDocumentCodec::toPayload(new SignedDocument(
                Json::encode([
                    'action' => 'remove_instance',
                    'credential_id' => 'unused',
                    'instance_id' => $instanceId->value,
                    'service_id' => 'unused',
                ]),
                $authorization,
                1,
            )),
        );
    }

    public function lookup(ServiceId $serviceId): ServiceView
    {
        $response = $this->call('lookup', new ApplicationPayload(
            Json::encode(['service_id' => $serviceId->value]),
            'application/json',
        ));

        return RegistryHttpFacade::decodeView($response);
    }

    public function snapshot(): RegistrySnapshot
    {
        throw new TransportException('HTTP snapshot decoding is not used by discovery.');
    }

    private function mutate(string $method, ApplicationPayload $payload): Revision
    {
        $body = Json::object($this->call($method, $payload)->bytes);
        $revision = $body['revision'] ?? null;
        if (!is_int($revision)) {
            throw new InvalidContractException('Registry mutation response is invalid.');
        }

        return new Revision($revision);
    }

    private function call(string $method, ApplicationPayload $payload): ApplicationPayload
    {
        $response = $this->invoker->invoke(new InvocationRequest(
            new LogicalRoute($this->registryServiceId, RegistryEndpoints::API_SERVICE, $method, HttpMethod::Post),
            new HeaderMap([]),
            [],
            $payload,
            $this->deadlineSeconds,
            null,
            null,
        ));
        if ($response->status < 200 || $response->status >= 300) {
            throw new TransportException('Registry HTTP operation returned status ' . $response->status . '.');
        }

        return $response->payload;
    }
}
