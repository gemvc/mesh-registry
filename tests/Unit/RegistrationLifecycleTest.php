<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Store\FileRegistryStore;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use PHPUnit\Framework\TestCase;

final class RegistrationLifecycleTest extends TestCase
{
    public function testRenewalAndDeregistration(): void
    {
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
        $renewed = RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80', 1, $h->later(900)),
        );
        $registry->renewInstance($renewed);
        self::assertSame(900, $registry->lookup($service)->instances[0]->notAfter->instant->getTimestamp() - $h->clock->now()->instant->getTimestamp());
        $removal = RegistrationDocuments::removal(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $service,
            $instance,
            RegistrationDocuments::digest($renewed),
        );
        $registry->removeInstance($instance, $removal->signature);
        $this->expectException(NoSuitableInstanceException::class);
        $registry->lookup($service);
    }

    public function testMultipleInstances(): void
    {
        $h = new RegistryHarness();
        $a = RsaKeyPair::generate();
        $b = RsaKeyPair::generate();
        $service = new ServiceId('inventory');
        $one = new InstanceId('inventory-01');
        $two = new InstanceId('inventory-02');
        $enrollA = $h->enroll($a, $service, $one);
        $enrollB = $h->enroll($b, $service, $two);
        $registry = $h->registry();
        $def = $h->definition($service);
        $registry->registerService(RegistrationDocuments::definition(
            $h->signer($a),
            $enrollA->credential->publicKeyId,
            $enrollA->credential->credentialId,
            $def,
        ));
        $registry->registerInstance(RegistrationDocuments::instance(
            $h->signer($a),
            $enrollA->credential->publicKeyId,
            $enrollA->credential->credentialId,
            $h->instance($service, $one, 'http://inventory-a:80'),
        ));
        $registry->registerInstance(RegistrationDocuments::instance(
            $h->signer($b),
            $enrollB->credential->publicKeyId,
            $enrollB->credential->credentialId,
            $h->instance($service, $two, 'http://inventory-b:80'),
        ));
        self::assertCount(2, $registry->lookup($service)->instances);
    }

    public function testExpiredRegistrationDisappearsFromLookup(): void
    {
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
            $h->instance($service, $instance, 'http://sales:80', 1, $h->later(30)),
        ));
        $h->clock->set(UtcTimestamp::parse('2026-06-01T00:00:31Z'));
        $this->expectException(NoSuitableInstanceException::class);
        $registry->lookup($service);
    }

    public function testFileStoreSurvivesReload(): void
    {
        $h = new RegistryHarness();
        $path = sys_get_temp_dir() . '/mesh-registry-' . bin2hex(random_bytes(4)) . '.json';
        $node = RsaKeyPair::generate();
        $service = new ServiceId('sales');
        $instance = new InstanceId('sales-01');
        $enrolled = $h->enroll($node, $service, $instance);
        $store = new FileRegistryStore($path);
        $registry = $h->registry($store);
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
        $reloaded = $h->registry(new FileRegistryStore($path));
        self::assertSame('http://sales:80', $reloaded->lookup($service)->instances[0]->baseUrl);
        @unlink($path);
    }

    public function testRenewalWithoutRegistrationFails(): void
    {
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
        $this->expectException(MembershipRejected::class);
        $registry->renewInstance(RegistrationDocuments::instance(
            $signer,
            $enrolled->credential->publicKeyId,
            $enrolled->credential->credentialId,
            $h->instance($service, $instance, 'http://sales:80'),
        ));
    }
}
