<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Identity\EnrollmentResult;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Security\SignedDocument;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Identity\Jws\Rs256Signer;
use Gemvc\Mesh\Identity\Replay\InMemoryReplayGuard;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Local\LocalRegistry;
use Gemvc\Mesh\Registry\Store\FileRegistryStore;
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
        $registered = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = $this->removal($signer, $enrolled, $service, $instance, $registered);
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
        $registered = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = $this->removal($signer, $enrolled, $service, $instance, $registered);
        $registry->removeInstance($instance, $removal->signature);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($instance, $removal->signature);
    }

    public function testLostReplayStoreRejectsTheSameRemovalJwsAgainstAReplacement(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $registered = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = $this->removal($signer, $enrolled, $service, $instance, $registered);
        $registry->removeInstance($instance, $removal->signature);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
        $h->replays = new InMemoryReplayGuard();
        $fresh = $h->registry($store);
        $this->expectException(MembershipRejected::class);
        $fresh->removeInstance($instance, $removal->signature);
    }

    public function testRemovalAfterRenewalRequiresTheRenewedRegistrationDigest(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $registered = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $staleRemoval = $this->removal($signer, $enrolled, $service, $instance, $registered);
        $renewed = RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80', 1, $h->later(900)),
        );
        $registry->renewInstance($renewed);
        $h->replays = new InMemoryReplayGuard();
        $fresh = $h->registry($store);
        try {
            $fresh->removeInstance($instance, $staleRemoval->signature);
            self::fail('stale removal must not bind to a renewed registration');
        } catch (MembershipRejected) {
        }
        $fresh->removeInstance($instance, $this->removal($signer, $enrolled, $service, $instance, $renewed)->signature);
        $this->expectException(NoSuitableInstanceException::class);
        $fresh->lookup($service);
    }

    public function testRepeatedRegistrationOfTheSameInstanceIdRequiresANewRemoval(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $first = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $firstRemoval = $this->removal($signer, $enrolled, $service, $instance, $first);
        $registry->removeInstance($instance, $firstRemoval->signature);
        $second = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:82', false);
        $h->replays = new InMemoryReplayGuard();
        $fresh = $h->registry($store);
        try {
            $fresh->removeInstance($instance, $firstRemoval->signature);
            self::fail('obsolete removal must not remove a later registration');
        } catch (MembershipRejected) {
        }
        $fresh->removeInstance($instance, $this->removal($signer, $enrolled, $service, $instance, $second)->signature);
        $this->expectException(NoSuitableInstanceException::class);
        $fresh->lookup($service);
    }

    public function testRemovalThenIdenticalInstanceBytes(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $first = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removal = $this->removal($signer, $enrolled, $service, $instance, $first);
        $registry->removeInstance($instance, $removal->signature);
        $second = RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80'),
        );
        self::assertSame($first->payloadJson, $second->payloadJson);
        self::assertSame(RegistrationDocuments::digest($first), RegistrationDocuments::digest($second));
        $h->replays = new InMemoryReplayGuard();
        $fresh = $h->registry($store);
        try {
            $fresh->registerInstance($second);
            self::fail('identical removed bytes must not recreate a registration');
        } catch (MembershipRejected) {
        }
        $distinct = $this->register($h, $fresh, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
        try {
            $fresh->removeInstance($instance, $removal->signature);
            self::fail('obsolete removal must not remove a distinct replacement');
        } catch (MembershipRejected) {
        }
        $fresh->removeInstance($instance, $this->removal($signer, $enrolled, $service, $instance, $distinct)->signature);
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
        $registered = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $h->network = new NetworkId('other');
        $other = $h->registry($store);
        $removal = $this->removal($signer, $enrolled, $service, $instance, $registered);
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
        $registered = $this->register($h, $registry, $h->signer($salesNode), $salesEnroll, $sales, $salesId, 'http://sales:80', true);
        $registry->renewInstance(RegistrationDocuments::instance(
            $h->signer($salesNode),
            $salesEnroll->credential->publicKeyId,
            $salesEnroll->credential->credentialId,
            $h->instance($sales, $salesId, 'http://sales:80', 1, $h->later(900)),
        ));
        $removal = $this->removal($h->signer($invNode), $invEnroll, $sales, $salesId, $registered);
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($salesId, $removal->signature);
    }

    public function testConcurrentReplacementWinsOverAnObsoleteRemoval(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $original = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $obsolete = $this->removal($signer, $enrolled, $service, $instance, $original);
        $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
        $this->expectException(MembershipRejected::class);
        $registry->removeInstance($instance, $obsolete->signature);
    }

    public function testFileStoreTombstoneSurvivesRestart(): void
    {
        $h = new RegistryHarness();
        $path = sys_get_temp_dir() . '/mesh-registry-tombstone-' . bin2hex(random_bytes(4)) . '.json';
        try {
            $store = new FileRegistryStore($path);
            $node = RsaKeyPair::generate();
            $service = new ServiceId('sales');
            $instance = new InstanceId('sales-01');
            $enrolled = $h->enroll($node, $service, $instance);
            $registry = $h->registry($store);
            $signer = $h->signer($node);
            $first = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
            $registry->removeInstance($instance, $this->removal($signer, $enrolled, $service, $instance, $first)->signature);
            $h->replays = new InMemoryReplayGuard();
            $reloaded = $h->registry(new FileRegistryStore($path));
            $identical = RegistrationDocuments::instance(
                $signer,
                $enrolled->credential->publicKeyId,
                $enrolled->credential->credentialId,
                $h->instance($service, $instance, 'http://sales:80'),
            );
            self::assertSame($first->payloadJson, $identical->payloadJson);
            try {
                $reloaded->registerInstance($identical);
                self::fail('file-backed tombstone must survive restart');
            } catch (MembershipRejected) {
            }
            $this->register($h, $reloaded, $signer, $enrolled, $service, $instance, 'http://sales:81', false);
            self::assertSame('http://sales:81', $reloaded->lookup($service)->instances[0]->baseUrl);
        } finally {
            @unlink($path);
        }
    }

    public function testMultipleRemovalReplacementCyclesCannotReviveOlderRemovals(): void
    {
        $h = new RegistryHarness();
        $store = new InMemoryRegistryStore();
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $registry = $h->registry($store);
        $signer = $h->signer($node);
        $removals = [];
        $first = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:80', true);
        $removals[] = $this->removal($signer, $enrolled, $service, $instance, $first);
        $registry->removeInstance($instance, $removals[0]->signature);
        foreach ([81, 82] as $port) {
            $h->replays = new InMemoryReplayGuard();
            $registry = $h->registry($store);
            $current = $this->register($h, $registry, $signer, $enrolled, $service, $instance, 'http://sales:' . $port, false);
            $removals[] = $this->removal($signer, $enrolled, $service, $instance, $current);
            $registry->removeInstance($instance, $removals[array_key_last($removals)]->signature);
        }
        $h->replays = new InMemoryReplayGuard();
        $fresh = $h->registry($store);
        $latest = $this->register($h, $fresh, $signer, $enrolled, $service, $instance, 'http://sales:83', false);
        foreach (array_slice($removals, 0, -1) as $stale) {
            try {
                $fresh->removeInstance($instance, $stale->signature);
                self::fail('an older removal must not become valid after later cycles');
            } catch (MembershipRejected) {
            }
        }
        $fresh->removeInstance($instance, $this->removal($signer, $enrolled, $service, $instance, $latest)->signature);
        $this->expectException(NoSuitableInstanceException::class);
        $fresh->lookup($service);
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
    ): SignedDocument {
        if ($definition) {
            $registry->registerService(RegistrationDocuments::definition(
                $signer,
                $enrolled->credential->publicKeyId,
                $enrolled->credential->credentialId,
                $h->definition($service),
            ));
        }
        $document = RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, $url),
        );
        $registry->registerInstance($document);

        return $document;
    }

    private function removal(
        Rs256Signer $signer,
        EnrollmentResult $enrolled,
        ServiceId $service,
        InstanceId $instance,
        SignedDocument $registration,
    ): SignedDocument {
        return RegistrationDocuments::removal(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $service,
            $instance,
            RegistrationDocuments::digest($registration),
        );
    }
}
