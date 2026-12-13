<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Manifest\HttpMethod;
use Gemvc\Mesh\Contracts\Payload\ApplicationPayload;
use Gemvc\Mesh\Contracts\Transport\HeaderMap;
use Gemvc\Mesh\Contracts\Transport\InvocationRequest;
use Gemvc\Mesh\Contracts\Transport\InvocationResponse;
use Gemvc\Mesh\Contracts\Transport\SynchronousInvoker;
use Gemvc\Mesh\Http\Invoke\HttpSynchronousInvoker;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Canonical\Json;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Document\SignedDocumentCodec;
use Gemvc\Mesh\Registry\Http\DiscoveredPeerCatalog;
use Gemvc\Mesh\Registry\Http\HttpRegistryClient;
use Gemvc\Mesh\Registry\Http\RegistryHttpFacade;
use Gemvc\Mesh\Registry\Local\LocalRegistry;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use PHPUnit\Framework\TestCase;

final class OptionalHttpIntegrationTest extends TestCase
{
    public function testPublishedMeshHttpCatalogAdapterLoads(): void
    {
        self::assertTrue(class_exists(HttpSynchronousInvoker::class));
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry();
        $signer = $h->signer($node);
        $registry->registerService(RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        ));
        $registry->registerInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80'),
        ));
        $catalog = DiscoveredPeerCatalog::build([$registry->lookup($service)], true);
        self::assertSame('http://sales:80', $catalog->policyFor($service, $instance)->baseUrl);
        self::assertCount(1, $catalog->peersFor(
            $h->network,
            $service,
            HttpMethod::Post,
            'Sales',
            'ping',
            'lab-1',
            $h->clock->now(),
        ));
    }

    public function testHttpRegistryClientRoundTripThroughInvokerContract(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry();
        $signer = $h->signer($node);
        $client = new HttpRegistryClient(new LocalRegistryInvoker($registry), new ServiceId('registry'));
        self::assertSame(1, $client->registerService(RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        ))->value);
        self::assertSame(2, $client->registerInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80'),
        ))->value);
        self::assertSame('http://sales:80', $client->lookup($service)->instances[0]->baseUrl);
    }
}

final class LocalRegistryInvoker implements SynchronousInvoker
{
    public function __construct(private readonly LocalRegistry $registry)
    {
    }

    public function invoke(InvocationRequest $request): InvocationResponse
    {
        $method = $request->route->apiMethod;
        $payload = match ($method) {
            'registerService' => $this->revision($this->registry->registerService(SignedDocumentCodec::fromPayload($request->payload))),
            'registerInstance' => $this->revision($this->registry->registerInstance(SignedDocumentCodec::fromPayload($request->payload))),
            'lookup' => $this->lookup($request->payload),
            default => throw new \RuntimeException('unexpected Registry method ' . $method),
        };

        return new InvocationResponse(200, new HeaderMap([]), $payload);
    }

    private function lookup(ApplicationPayload $payload): ApplicationPayload
    {
        $serviceId = Json::object($payload->bytes)['service_id'] ?? null;
        if (!is_string($serviceId) || $serviceId === '') {
            throw new InvalidContractException('Lookup requires service_id.');
        }

        return new ApplicationPayload(
            Json::encode(RegistryHttpFacade::encodeView($this->registry->lookup(new ServiceId($serviceId)))),
            'application/json',
        );
    }

    private function revision(Revision $revision): ApplicationPayload
    {
        return new ApplicationPayload(Json::encode(['revision' => $revision->value]), 'application/json');
    }
}
