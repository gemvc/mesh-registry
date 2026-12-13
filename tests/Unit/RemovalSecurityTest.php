<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Identity\EnrollmentResult;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Identity\Jws\Rs256Signer;
use Gemvc\Mesh\Identity\Replay\InMemoryReplayGuard;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Local\LocalRegistry;
use Gemvc\Mesh\Registry\Store\InMemoryRegistryStore;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use PHPUnit\Framework\TestCase;

final class RemovalSecurityTest extends TestCase
{
    public function testOwnerCanRemoveAndReplayIsRejected(): void
    {
        $h = new RegistryHarness();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry();
        $signer = $h->signer($node);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = RegistrationDocuments::removal(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $service,
            $instance,
        );
        $registry->removeInstance($instance, $removal->signature);
        try {
            $registry->lookup($service);
            self::fail('lookup should fail after removal');
        } catch (NoSuitableInstanceException) {
        }
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($instance, $removal->signature);
    }

    public function testRemovalReplayAgainstSameStoreIsRejected(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = RegistrationDocuments::removal(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $service,
            $instance,
        );
        $registry->removeInstance($instance, $removal->signature);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($instance, $removal->signature);
    }

    public function testLostReplayStoreAllowsTheSameRemovalJwsAgainstAReplacement(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = RegistrationDocuments::removal(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $service,
            $instance,
        );
        $registry->removeInstance($instance, $removal->signature);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
        $h->replays = new InMemoryReplayGuard();
        $fresh = $h->registry($store);
        $fresh->removeInstance($instance, $removal->signature);
        $this->expectException(NoSuitableInstanceException::class);
        $fresh->lookup($service);
    }

    public function testWrongNetworkCannotRemove(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $h->network = new NetworkId('other');
        $other = $h->registry($store);
        $removal = RegistrationDocuments::removal(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $service,
            $instance,
        );
        $this->expectException(MembershipRejected::class);
        $other->removeInstance($instance, $removal->signature);
    }

    public function testRenewalDoesNotAuthorizeAForeignRemoval(): void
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
        $this->register($h, $registry, $h->signer($salesNode), $salesEnroll, $sales, $salesId, 'http://sales:80', true);
        $registry->renewInstance(RegistrationDocuments::instance(
            $h->signer($salesNode),
            $salesEnroll->credential->publicKeyId,
            $salesEnroll->credential->credentialId,
            $h->instance($sales, $salesId, 'http://sales:80', 1, $h->later(900)),
        ));
        $removal = RegistrationDocuments::removal(
            $h->signer($invNode),
            $invEnroll->credential->publicKeyId,
            $invEnroll->credential->credentialId,
            $sales,
            $salesId,
        );
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($salesId, $removal->signature);
    }

    private function register(
        RegistryHarness $h,
        LocalRegistry $registry,
        Rs256Signer $signer,
        EnrollmentResult $enrolled,
        ServiceId $service,
        InstanceId $instance,
        string $url,
        bool $definition,
    ): void {
        if ($definition) {
            $registry->registerService(RegistrationDocuments::definition(
                $signer,
                $enrolled->credential->publicKeyId,
                $enrolled->credential->credentialId,
                $h->definition($service),
            ));
        }
        $registry->registerInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, $url),
        ));
    }
}
