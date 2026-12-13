<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Support;

use Gemvc\Mesh\Contracts\Identity\EnrollmentRequest;
use Gemvc\Mesh\Contracts\Identity\EnrollmentResult;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\KeyId;
use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Identity\TrustAnchor;
use Gemvc\Mesh\Contracts\Manifest\HttpEndpoint;
use Gemvc\Mesh\Contracts\Manifest\HttpMethod;
use Gemvc\Mesh\Contracts\Manifest\MessageEndpoint;
use Gemvc\Mesh\Contracts\Manifest\OperationRef;
use Gemvc\Mesh\Contracts\Manifest\ServiceDefinition;
use Gemvc\Mesh\Contracts\Manifest\TransportKind;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Security\AuthorizationPolicy;
use Gemvc\Mesh\Contracts\Security\AuthRequirement;
use Gemvc\Mesh\Contracts\Support\PublicMaterial;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Identity\Enrollment\InMemoryChallengeStore;
use Gemvc\Mesh\Identity\Enrollment\InMemoryMembershipDirectory;
use Gemvc\Mesh\Identity\Enrollment\MemberKeyId;
use Gemvc\Mesh\Identity\Enrollment\Rs256Enrollment;
use Gemvc\Mesh\Identity\Jws\Rs256Signer;
use Gemvc\Mesh\Identity\Replay\InMemoryReplayGuard;
use Gemvc\Mesh\Identity\Trust\Rs256TrustAnchors;
use Gemvc\Mesh\Registry\Destination\AdvertisedDestinationPolicy;
use Gemvc\Mesh\Registry\Local\LocalRegistry;
use Gemvc\Mesh\Registry\Store\InMemoryRegistryStore;
use Gemvc\Mesh\Registry\Store\RegistryStore;

final class RegistryHarness
{
    public NetworkId $network;

    public TrustAnchor $issuer;

    public RsaKeyPair $authority;

    public InMemoryMembershipDirectory $directory;

    public ScriptedRevocation $revocations;

    public InMemoryReplayGuard $replays;

    public FixedClock $clock;

    public ConfigurableAuthorizer $authorizer;

    public Rs256Enrollment $enrollment;

    public AdvertisedDestinationPolicy $destinations;

    public function __construct()
    {
        $this->authority = RsaKeyPair::generate();
        $this->issuer = Rs256TrustAnchors::create(new KeyId('issuer-lab'), $this->authority->publicPem());
        $this->network = new NetworkId('lab');
        $this->clock = new FixedClock(UtcTimestamp::parse('2026-06-01T00:00:00Z'));
        $this->authorizer = new ConfigurableAuthorizer();
        $this->revocations = new ScriptedRevocation();
        $this->directory = new InMemoryMembershipDirectory($this->issuer);
        $this->replays = new InMemoryReplayGuard();
        $this->destinations = new AdvertisedDestinationPolicy(true, []);
        $this->enrollment = new Rs256Enrollment(
            $this->authority->privateKey(),
            $this->issuer,
            $this->authorizer,
            new InMemoryChallengeStore(new InMemoryReplayGuard(), 600),
            $this->directory,
            $this->revocations,
            $this->clock,
            3600,
        );
    }

    public function registry(?RegistryStore $store = null): LocalRegistry
    {
        return new LocalRegistry(
            $store ?? new InMemoryRegistryStore(),
            $this->directory,
            $this->issuer,
            $this->network,
            $this->clock,
            $this->revocations,
            $this->replays,
            $this->destinations,
        );
    }

    public function enroll(RsaKeyPair $node, ServiceId $service, InstanceId $instance): EnrollmentResult
    {
        $keyId = MemberKeyId::fromPublicPem($node->publicPem());
        $challenge = $this->enrollment->issueChallenge($this->network, $service, $instance, $keyId);
        $proof = (new Rs256Signer($keyId, $node->privateKey()))->sign($challenge, $keyId);

        return $this->enrollment->enroll(
            new EnrollmentRequest($this->network, $service, $instance, $keyId, new PublicMaterial($node->publicPem()), $challenge),
            $proof,
        );
    }

    public function signer(RsaKeyPair $node): Rs256Signer
    {
        return new Rs256Signer(MemberKeyId::fromPublicPem($node->publicPem()), $node->privateKey());
    }

    public function later(int $seconds = 3600): UtcTimestamp
    {
        return UtcTimestamp::parse(
            $this->clock->now()->instant->setTimestamp($this->clock->now()->instant->getTimestamp() + $seconds)->format('Y-m-d\TH:i:s\Z')
        );
    }

    public function definition(
        ServiceId $service,
        int $revision = 1,
        ?UtcTimestamp $notAfter = null,
        bool $withMessage = false,
    ): ServiceDefinition {
        $http = [
            new HttpEndpoint(
                new OperationRef(
                    'Sales',
                    'ping',
                    new AuthorizationPolicy(AuthRequirement::Workload, ['sales.ping']),
                    true,
                ),
                HttpMethod::Post,
                '/api/Sales/ping',
            ),
        ];
        $messages = [];
        $events = [];
        $transports = [TransportKind::Http];
        if ($withMessage) {
            $transports[] = TransportKind::Message;
            $messages[] = new MessageEndpoint(
                new OperationRef(
                    'Sales',
                    'queue',
                    new AuthorizationPolicy(AuthRequirement::Workload, ['sales.queue']),
                    true,
                ),
                'sales.queue',
            );
        }

        return new ServiceDefinition(
            2,
            $this->network,
            $service,
            'lab-1',
            new Revision($revision),
            $this->clock->now(),
            $notAfter ?? $this->later(3000),
            $transports,
            $http,
            $messages,
            $events,
            [$this->issuer],
        );
    }

    public function instance(
        ServiceId $service,
        InstanceId $instance,
        string $url,
        int $revision = 1,
        ?UtcTimestamp $notAfter = null,
    ): InstanceRecord {
        return new InstanceRecord(
            $service,
            $instance,
            new Revision($revision),
            $url,
            $notAfter ?? $this->later(600),
        );
    }
}
