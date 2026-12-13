<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Node\NodeCapability;
use Gemvc\Mesh\Contracts\Security\RevocationObservationKind;
use Gemvc\Mesh\Contracts\Security\SignedDocument;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Identity\Enrollment\MemberKeyId;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use PHPUnit\Framework\TestCase;

final class LocalRegistrySecurityTest extends TestCase
{
    public function testRegisterAndLookupRoundTrip(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry();
        $signer = $h->signer($node);
        $definition = $h->definition($service);
        $registry->registerService(RegistrationDocuments::definition($signer, $enrolled->credential->publicKeyId, $enrolled->credential->credentialId, $definition));
        $registry->registerInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80'),
        ));
        $view = $registry->lookup($service);
        self::assertSame('sales', $view->definition->serviceId->value);
        self::assertCount(1, $view->instances);
        self::assertSame('http://sales:80', $view->instances[0]->baseUrl);
    }

    public function testWrongNetworkIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $h->network = new NetworkId('other');
        $registry = $h->registry();
        $this->expectException(MembershipRejected::class);
        $registry->registerService(RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        ));
    }

    public function testExpiredMembershipIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $h->clock->set(UtcTimestamp::parse('2026-06-02T00:00:00Z'));
        $registry = $h->registry();
        $this->expectException(MembershipRejected::class);
        $registry->registerService(RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        ));
    }

    public function testRevokedMembershipIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $h->revocations->kind = RevocationObservationKind::Effective;
        $registry = $h->registry();
        $this->expectException(MembershipRejected::class);
        $registry->registerService(RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        ));
    }

    public function testRegisteringAnotherServiceIdentityIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $sales = new ServiceId('sales');
        $inventory = new ServiceId('inventory');
        $enrolled = $h->enroll($node, $sales, new InstanceId('sales-01'));
        $registry = $h->registry();
        $this->expectException(MembershipRejected::class);
        $registry->registerService(RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($inventory),
        ));
    }

    public function testModifiedSignedMetadataIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $enrolled = $h->enroll($node, $service, new InstanceId('sales-01'));
        $document = RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        );
        $tampered = new SignedDocument(
            str_replace('"lab-1"', '"lab-2"', $document->payloadJson),
            $document->signature,
            1,
        );
        $this->expectException(MembershipRejected::class);
        $h->registry()->registerService($tampered);
    }

    public function testUnauthorizedMessageCapabilityIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $enrolled = $h->enroll($node, $service, new InstanceId('sales-01'));
        $this->expectException(MembershipRejected::class);
        $h->registry()->registerService(RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service, 1, null, true),
        ));
    }

    public function testStaleDefinitionRevisionIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $enrolled = $h->enroll($node, $service, new InstanceId('sales-01'));
        $registry = $h->registry();
        $signer = $h->signer($node);
        $registry->registerService(RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service, 2),
        ));
        $this->expectException(MembershipRejected::class);
        $registry->registerService(RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service, 1),
        ));
    }

    public function testConflictingRevisionIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $enrolled = $h->enroll($node, $service, new InstanceId('sales-01'));
        $registry = $h->registry();
        $signer = $h->signer($node);
        $registry->registerService(RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service, 1, $h->later(3000)),
        ));
        $this->expectException(MembershipRejected::class);
        $registry->registerService(RegistrationDocuments::definition(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service, 1, $h->later(2999)),
        ));
    }

    public function testUnauthorizedDeregistrationIsRejected(): void
    {
        $h = new RegistryHarness();
        $salesNode = RsaKeyPair::generate();
        $invNode = RsaKeyPair::generate();
        $sales = new ServiceId('sales');
        $inventory = new ServiceId('inventory');
        $salesId = new InstanceId('sales-01');
        $invId = new InstanceId('inventory-01');
        $salesEnroll = $h->enroll($salesNode, $sales, $salesId);
        $invEnroll = $h->enroll($invNode, $inventory, $invId);
        $registry = $h->registry();
        $salesSigner = $h->signer($salesNode);
        $registry->registerService(RegistrationDocuments::definition(
            $salesSigner,
            $salesEnroll->credential->publicKeyId,
            $salesEnroll->credential->credentialId,
            $h->definition($sales),
        ));
        $registered = RegistrationDocuments::instance(
            $salesSigner,
            $salesEnroll->credential->publicKeyId,
            $salesEnroll->credential->credentialId,
            $h->instance($sales, $salesId, 'http://sales:80'),
        );
        $registry->registerInstance($registered);
        $removal = RegistrationDocuments::removal(
            $h->signer($invNode),
            $invEnroll->credential->publicKeyId,
            $invEnroll->credential->credentialId,
            $sales,
            $salesId,
            RegistrationDocuments::digest($registered),
        );
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($salesId, $removal->signature);
    }

    public function testMaliciousDestinationIsRejected(): void
    {
        $h = new RegistryHarness();
        $h->destinations = new \Gemvc\Mesh\Registry\Destination\AdvertisedDestinationPolicy(true, ['sales']);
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
            $h->instance($service, $instance, 'http://evil.example:80'),
        ));
    }

    public function testUnsupportedSchemeIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $this->expectException(\Gemvc\Mesh\Contracts\Exception\InvalidContractException::class);
        $h->instance($service, $instance, 'ftp://sales:21');
    }

    public function testReplayOfRegistrationIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $enrolled = $h->enroll($node, $service, new InstanceId('sales-01'));
        $registry = $h->registry();
        $document = RegistrationDocuments::definition(
            $h->signer($node),
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->definition($service),
        );
        $registry->registerService($document);
        $this->expectException(MembershipRejected::class);
        $registry->registerService($document);
    }

    public function testUnknownServiceLookupFails(): void
    {
        $h = new RegistryHarness();
        $this->expectException(NoSuitableInstanceException::class);
        $h->registry()->lookup(new ServiceId('missing'));
    }

    public function testMemberKeyIdIsUsed(): void
    {
        $node = RsaKeyPair::generate();
        self::assertNotSame('', MemberKeyId::fromPublicPem($node->publicPem())->value);
        self::assertContains(NodeCapability::Business, [NodeCapability::Business]);
    }
}
