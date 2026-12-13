<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Exception\TransportException;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Registry\RegistryReader;
use Gemvc\Mesh\Contracts\Registry\RegistrySnapshot;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Security\RevocationObservationKind;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Cache\CachedRegistryReader;
use Gemvc\Mesh\Registry\Cache\InMemoryVerifiedServiceCache;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;
use PHPUnit\Framework\TestCase;

final class TrustLifecycleTest extends TestCase
{
    public function testCachedViewSurvivesRegistryTransportOutage(): void
    {
        [$h, $service, $registry] = $this->registered();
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

    public function testExpiredCacheIsRejectedWhenRegistryIsDown(): void
    {
        [$h, $service, $registry] = $this->registered();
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
        $reader = new CachedRegistryReader($failing, $cache, $h->clock, 5);
        $cache->put($registry->lookup($service), $h->later(5));
        $h->clock->set(UtcTimestamp::parse('2026-06-01T00:00:06Z'));
        $this->expectException(TransportException::class);
        $reader->lookup($service);
    }

    public function testLookupRejectsExpiredMembershipEvenIfRegistrationExists(): void
    {
        [$h, $service, $registry] = $this->registered();
        self::assertSame('sales', $registry->lookup($service)->definition->serviceId->value);
        $h->clock->set(UtcTimestamp::parse('2026-06-02T00:00:00Z'));
        $this->expectException(MembershipRejected::class);
        $registry->lookup($service);
    }

    public function testLookupRejectsRevokedMembership(): void
    {
        [$h, $service, $registry] = $this->registered();
        $h->revocations->kind = RevocationObservationKind::Effective;
        $this->expectException(MembershipRejected::class);
        $registry->lookup($service);
    }

    public function testLookupRejectsStaleRevocationObservation(): void
    {
        [$h, $service, $registry] = $this->registered();
        $h->revocations->kind = RevocationObservationKind::Stale;
        $this->expectException(MembershipRejected::class);
        $registry->lookup($service);
    }

    public function testLookupRejectsUnavailableRevocationObservation(): void
    {
        [$h, $service, $registry] = $this->registered();
        $h->revocations->kind = RevocationObservationKind::Unavailable;
        $this->expectException(MembershipRejected::class);
        $registry->lookup($service);
    }

    public function testCachedMetadataDoesNotBypassLocalRegistryMembershipChecks(): void
    {
        [$h, $service, $registry] = $this->registered();
        $cache = new InMemoryVerifiedServiceCache();
        $cache->put($registry->lookup($service), $h->later(30));
        $h->revocations->kind = RevocationObservationKind::Effective;
        self::assertNotNull($cache->get($service, $h->clock->now()));
        $this->expectException(MembershipRejected::class);
        $registry->lookup($service);
    }

    /**
     * @return array{0: RegistryHarness, 1: ServiceId, 2: \Gemvc\Mesh\Registry\Local\LocalRegistry}
     */
    private function registered(): array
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

        return [$h, $service, $registry];
    }
}
