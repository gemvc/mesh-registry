<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Exception\TransportException;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\RegistryReader;
use Gemvc\Mesh\Contracts\Registry\RegistrySnapshot;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Cache\CachedRegistryReader;
use Gemvc\Mesh\Registry\Cache\InMemoryVerifiedServiceCache;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Health\ObservedInstanceSelector;
use Gemvc\Mesh\Registry\Tests\Support\FixedClock;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use Gemvc\Mesh\Contracts\Health\HealthObservation;
use Gemvc\Mesh\Contracts\Health\HealthStatus;
use Gemvc\Mesh\Contracts\Health\SelectionPolicy;
use PHPUnit\Framework\TestCase;

final class VerifiedCacheTest extends TestCase
{
    public function testExpiredCacheIsNotTrusted(): void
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
        $cache = new InMemoryVerifiedServiceCache();
        $view = $registry->lookup($service);
        $cache->put($view, $h->later(10));
        self::assertNotNull($cache->get($service, $h->clock->now()));
        $later = UtcTimestamp::parse('2026-06-01T00:00:11Z');
        self::assertNull($cache->get($service, $later));
    }

    public function testUnavailableRegistryUsesValidCache(): void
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
        $cache = new InMemoryVerifiedServiceCache();
        $failing = new class ($registry) implements RegistryReader {
            public bool $down = false;

            public function __construct(private RegistryReader $inner)
            {
            }

            public function lookup(ServiceId $serviceId): ServiceView
            {
                if ($this->down) {
                    throw new TransportException('registry down');
                }

                return $this->inner->lookup($serviceId);
            }

            public function snapshot(): RegistrySnapshot
            {
                return $this->inner->snapshot();
            }
        };
        $reader = new CachedRegistryReader($failing, $cache, $h->clock, 30);
        $first = $reader->lookup($service);
        $failing->down = true;
        $second = $reader->lookup($service);
        self::assertSame($first->instances[0]->baseUrl, $second->instances[0]->baseUrl);
    }

    public function testUnavailableRegistryWithExpiredCacheFailsClosed(): void
    {
        $clock = new FixedClock(UtcTimestamp::parse('2026-06-01T00:00:00Z'));
        $cache = new InMemoryVerifiedServiceCache();
        $failing = new class implements RegistryReader {
            public function lookup(ServiceId $serviceId): ServiceView
            {
                throw new TransportException('registry down');
            }

            public function snapshot(): RegistrySnapshot
            {
                throw new TransportException('registry down');
            }
        };
        $reader = new CachedRegistryReader($failing, $cache, $clock, 30);
        $this->expectException(TransportException::class);
        $reader->lookup(new ServiceId('sales'));
    }

    public function testSelectorSkipsNotReady(): void
    {
        $h = new RegistryHarness();
        $one = $h->instance(new ServiceId('inventory'), new InstanceId('inventory-01'), 'http://a:80');
        $two = $h->instance(new ServiceId('inventory'), new InstanceId('inventory-02'), 'http://b:80');
        $now = $h->clock->now();
        $obs = new HealthObservation(
            new InstanceId('observer-01'),
            new InstanceId('inventory-01'),
            HealthStatus::NotReady,
            $now,
            $h->later(30),
        );
        $selected = (new ObservedInstanceSelector())->select([$one, $two], [$obs], SelectionPolicy::FirstReady, $now);
        self::assertSame('inventory-02', $selected->instanceId->value);
        self::assertInstanceOf(Revision::class, $selected->definitionRevision);
        $this->expectException(NoSuitableInstanceException::class);
        (new ObservedInstanceSelector())->select([$one], [$obs], SelectionPolicy::FirstReady, $now);
    }
}
