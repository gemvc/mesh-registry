<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Destination\AdvertisedDestinationPolicy;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Document\SignedDocumentCodec;
use Gemvc\Mesh\Registry\Http\RegistryHttpFacade;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use PHPUnit\Framework\TestCase;

final class DestinationAndDocumentTest extends TestCase
{
    public function testPlainHttpCanBeForbidden(): void
    {
        $h = new RegistryHarness();
        $h->destinations = new AdvertisedDestinationPolicy(false, []);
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
        $this->expectException(MembershipRejected::class);
        $registry->registerInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80'),
        ));
    }

    public function testViewCodecRoundTrip(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry();
        $signer = $h->signer($node);
        $document = RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        );
        $again = SignedDocumentCodec::fromPayload(SignedDocumentCodec::toPayload($document));
        self::assertSame($document->payloadJson, $again->payloadJson);
        $registry->registerService($document);
        $registry->registerInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://inventory:80'),
        ));
        $view = $registry->lookup($service);
        $encoded = RegistryHttpFacade::encodeView($view);
        $decoded = RegistryHttpFacade::decodeView(new \Gemvc\Mesh\Contracts\Payload\ApplicationPayload(
            json_encode($encoded, JSON_THROW_ON_ERROR),
            'application/json',
        ));
        self::assertSame('inventory', explode(':', str_replace('http://', '', $decoded->instances[0]->baseUrl))[0]);
    }
}
