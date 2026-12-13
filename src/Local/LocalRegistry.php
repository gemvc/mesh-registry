<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Local;

use Gemvc\Mesh\Contracts\Exception\MembershipRejected;
use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Exception\ReplayRejectedException;
use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\NetworkId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Identity\TrustAnchor;
use Gemvc\Mesh\Contracts\Manifest\ServiceDefinition;
use Gemvc\Mesh\Contracts\Manifest\TransportKind;
use Gemvc\Mesh\Contracts\Node\NodeCapability;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Registry\RegistryReader;
use Gemvc\Mesh\Contracts\Registry\RegistrySnapshot;
use Gemvc\Mesh\Contracts\Registry\RegistryWriter;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Contracts\Security\MembershipState;
use Gemvc\Mesh\Contracts\Security\ReplayGuard;
use Gemvc\Mesh\Contracts\Security\Signature;
use Gemvc\Mesh\Contracts\Security\SignedDocument;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;
use Gemvc\Mesh\Identity\Clock\InstantClock;
use Gemvc\Mesh\Identity\Enrollment\MembershipDirectory;
use Gemvc\Mesh\Identity\Enrollment\NetworkRevocationSource;
use Gemvc\Mesh\Identity\Enrollment\StoredMembership;
use Gemvc\Mesh\Identity\Jws\Rs256SignatureVerifier;
use Gemvc\Mesh\Identity\Membership\MembershipAssessor;
use Gemvc\Mesh\Identity\Trust\Rs256TrustAnchors;
use Gemvc\Mesh\Registry\Canonical\CanonicalDefinition;
use Gemvc\Mesh\Registry\Canonical\CanonicalInstance;
use Gemvc\Mesh\Registry\Canonical\CanonicalRemoval;
use Gemvc\Mesh\Registry\Destination\AdvertisedDestinationPolicy;
use Gemvc\Mesh\Registry\Store\RegistryState;
use Gemvc\Mesh\Registry\Store\RegistryStore;
use Gemvc\Mesh\Registry\Store\StoredDefinition;
use Gemvc\Mesh\Registry\Store\StoredInstance;

/**
 * Transport-independent registry. Callers supply already-signed documents.
 * HTTP authentication, when used, is an additional hop around this class.
 */
final class LocalRegistry implements RegistryWriter, RegistryReader
{
    public function __construct(
        private readonly RegistryStore $store,
        private readonly MembershipDirectory $directory,
        private readonly TrustAnchor $issuer,
        private readonly NetworkId $network,
        private readonly InstantClock $clock,
        private readonly NetworkRevocationSource $revocations,
        private readonly ReplayGuard $replays,
        private readonly AdvertisedDestinationPolicy $destinations,
        private readonly Rs256SignatureVerifier $signatures = new Rs256SignatureVerifier(),
        private readonly MembershipAssessor $assessor = new MembershipAssessor(),
    ) {
    }

    public function registerService(SignedDocument $definition): Revision
    {
        return $this->mutate(function (RegistryState $state) use ($definition): RegistryState {
            $decoded = CanonicalDefinition::decode($definition->payloadJson);
            $membership = $this->authenticatedMember($decoded['credential'], $definition);
            $this->assertServiceOwnership($membership, $decoded['definition']->serviceId, $decoded['definition']->networkId);
            $this->assertDefinition($decoded['definition'], $membership->credential);
            $existing = $state->definitions[$decoded['definition']->serviceId->value] ?? null;
            if ($existing !== null) {
                if ($decoded['definition']->revision->value < $existing->definition->revision->value) {
                    throw new MembershipRejected('Stale service definition revision.');
                }
                if (
                    $decoded['definition']->revision->value === $existing->definition->revision->value
                    && $existing->document->payloadJson !== $definition->payloadJson
                ) {
                    throw new MembershipRejected('Conflicting service definition at the same revision.');
                }
                if ($existing->document->payloadJson === $definition->payloadJson) {
                    return $state;
                }
            }
            $definitions = $state->definitions;
            $definitions[$decoded['definition']->serviceId->value] = new StoredDefinition(
                $decoded['credential'],
                $decoded['definition'],
                $definition,
            );

            return new RegistryState($this->next($state->revision), $definitions, $state->instances, $state->removedDigests);
        });
    }

    public function registerInstance(SignedDocument $instance): Revision
    {
        return $this->writeInstance($instance, false);
    }

    public function renewInstance(SignedDocument $instance): Revision
    {
        return $this->writeInstance($instance, true);
    }

    public function removeInstance(InstanceId $instanceId, Signature $authorization): Revision
    {
        return $this->mutate(function (RegistryState $state) use ($instanceId, $authorization): RegistryState {
            $existing = $state->instances[$instanceId->value] ?? null;
            if ($existing === null) {
                throw new MembershipRejected('Instance is not registered.');
            }
            $payload = CanonicalRemoval::encode(
                $existing->credentialId,
                $existing->instance->serviceId,
                $existing->instance->instanceId,
                hash('sha256', $existing->document->payloadJson),
            );
            $document = new SignedDocument($payload, $authorization, 1);
            $membership = $this->authenticatedMember($existing->credentialId, $document);
            $this->assertServiceOwnership($membership, $existing->instance->serviceId, $this->network);
            if ($membership->credential->instanceId->value !== $instanceId->value) {
                throw new MembershipRejected('Workload is not authorized to deregister this instance.');
            }
            $instances = $state->instances;
            unset($instances[$instanceId->value]);
            $removed = $state->removedDigests;
            $removed[$instanceId->value] = hash('sha256', $existing->document->payloadJson);

            return new RegistryState($this->next($state->revision), $state->definitions, $instances, $removed);
        });
    }

    public function lookup(ServiceId $serviceId): ServiceView
    {
        $state = $this->store->load();
        $now = $this->clock->now();
        $stored = $state->definitions[$serviceId->value] ?? null;
        if ($stored === null) {
            throw new NoSuitableInstanceException('Service is not registered.');
        }
        $this->assertActiveMembership($stored->credentialId, $now);
        if ($now->isBefore($stored->definition->notBefore) || !$now->isBefore($stored->definition->notAfter)) {
            throw new NoSuitableInstanceException('Service definition is not within its validity window.');
        }
        $instances = [];
        foreach ($state->instances as $record) {
            if ($record->instance->serviceId->value !== $serviceId->value) {
                continue;
            }
            if ($record->instance->isExpired($now)) {
                continue;
            }
            if ($record->instance->definitionRevision->value !== $stored->definition->revision->value) {
                continue;
            }
            try {
                $this->assertActiveMembership($record->credentialId, $now);
            } catch (MembershipRejected) {
                continue;
            }
            $instances[] = $record->instance;
        }
        if ($instances === []) {
            throw new NoSuitableInstanceException('No valid instance is registered for ' . $serviceId->value . '.');
        }

        return new ServiceView($stored->definition, $instances);
    }

    public function snapshot(): RegistrySnapshot
    {
        $state = $this->store->load();
        $definitions = [];
        foreach ($state->definitions as $stored) {
            $definitions[] = $stored->document;
        }
        $instances = [];
        foreach ($state->instances as $stored) {
            $instances[] = $stored->document;
        }

        return new RegistrySnapshot($state->revision, $this->clock->now(), $definitions, $instances, []);
    }

    private function writeInstance(SignedDocument $document, bool $renewal): Revision
    {
        return $this->mutate(function (RegistryState $state) use ($document, $renewal): RegistryState {
            $decoded = CanonicalInstance::decode($document->payloadJson);
            $membership = $this->authenticatedMember($decoded['credential'], $document);
            $this->assertServiceOwnership($membership, $decoded['instance']->serviceId, $this->network);
            if ($membership->credential->instanceId->value !== $decoded['instance']->instanceId->value) {
                throw new MembershipRejected('Workload is not authorized to register this instance.');
            }
            $definition = $state->definitions[$decoded['instance']->serviceId->value] ?? null;
            if ($definition === null) {
                throw new MembershipRejected('Service definition is not registered.');
            }
            if ($decoded['instance']->definitionRevision->value !== $definition->definition->revision->value) {
                throw new MembershipRejected('Instance names a definition revision that is not current.');
            }
            $this->destinations->assertAllowed($decoded['instance']);
            $this->assertInstanceWindow($decoded['instance'], $definition->definition, $membership->credential->notAfter);
            $existing = $state->instances[$decoded['instance']->instanceId->value] ?? null;
            if ($renewal && $existing === null) {
                throw new MembershipRejected('Instance is not registered.');
            }
            if ($existing !== null && $existing->document->payloadJson === $document->payloadJson) {
                return $state;
            }
            $digest = hash('sha256', $document->payloadJson);
            $prior = $state->removedDigests[$decoded['instance']->instanceId->value] ?? null;
            if ($existing === null && $prior === $digest) {
                throw new MembershipRejected('Removed registration bytes cannot be reused.');
            }
            $instances = $state->instances;
            $instances[$decoded['instance']->instanceId->value] = new StoredInstance(
                $decoded['credential'],
                $decoded['instance'],
                $document,
            );
            $removed = $state->removedDigests;
            unset($removed[$decoded['instance']->instanceId->value]);

            return new RegistryState($this->next($state->revision), $state->definitions, $instances, $removed);
        });
    }

    /**
     * @param callable(RegistryState): RegistryState $mutation
     */
    private function mutate(callable $mutation): Revision
    {
        return $this->store->transact($mutation)->revision;
    }

    private function authenticatedMember(CredentialId $credentialId, SignedDocument $document): StoredMembership
    {
        $now = $this->clock->now();
        $stored = $this->assertActiveMembership($credentialId, $now);
        if ($document->signature->keyId->value !== $stored->credential->publicKeyId->value) {
            throw new MembershipRejected('Registration is not signed by the member key.');
        }
        $anchor = Rs256TrustAnchors::create($stored->credential->publicKeyId, $stored->publicPem);
        $this->signatures->verify($document, $anchor);
        try {
            $this->replays->accept(hash('sha256', $document->signature->detachedJws), $now);
        } catch (ReplayRejectedException $exception) {
            throw new MembershipRejected('Registration document was already accepted.', 0, $exception);
        }

        return $stored;
    }

    private function assertActiveMembership(CredentialId $credentialId, UtcTimestamp $now): StoredMembership
    {
        $stored = $this->directory->find($this->network, $credentialId);
        if ($stored === null) {
            throw new MembershipRejected('Membership is not known in this network.');
        }
        $scoped = $this->revocations->observe($stored->credential, $now);
        if ($scoped->networkId->value !== $this->network->value) {
            throw new MembershipRejected('Revocation observation is outside this network.');
        }
        $assessment = $this->assessor->assess(
            $stored->document,
            $this->issuer,
            $this->network,
            $now,
            $scoped->observation,
        );
        if ($assessment->state !== MembershipState::Active || $assessment->credential === null) {
            throw new MembershipRejected('Membership is not active (' . $assessment->state->value . ').');
        }

        return $stored;
    }

    private function assertServiceOwnership(StoredMembership $membership, ServiceId $serviceId, NetworkId $networkId): void
    {
        if ($membership->credential->networkId->value !== $this->network->value || $networkId->value !== $this->network->value) {
            throw new MembershipRejected('Registration is outside this network.');
        }
        if ($membership->credential->serviceId->value !== $serviceId->value) {
            throw new MembershipRejected('Workload is not authorized to register another service identity.');
        }
    }

    private function assertDefinition(ServiceDefinition $definition, \Gemvc\Mesh\Contracts\Identity\MembershipCredential $credential): void
    {
        $now = $this->clock->now();
        if ($now->isBefore($definition->notBefore) || !$now->isBefore($definition->notAfter)) {
            throw new MembershipRejected('Service definition is not within its validity window.');
        }
        if ($credential->notAfter->isBefore($definition->notAfter)) {
            throw new MembershipRejected('Service definition must not outlive membership.');
        }
        foreach ($definition->transports as $transport) {
            $authorized = match ($transport) {
                TransportKind::Http => $credential->authorizes(NodeCapability::SynchronousCommunication),
                TransportKind::Message => $credential->authorizes(NodeCapability::MessagePublish)
                    || $credential->authorizes(NodeCapability::MessageConsume),
                TransportKind::Event => $credential->authorizes(NodeCapability::EventPublish)
                    || $credential->authorizes(NodeCapability::EventConsume),
            };
            if (!$authorized) {
                throw new MembershipRejected('Advertised transport is not an authorized membership capability.');
            }
        }
    }

    private function assertInstanceWindow(InstanceRecord $instance, ServiceDefinition $definition, UtcTimestamp $membershipEnds): void
    {
        $now = $this->clock->now();
        if ($instance->isExpired($now)) {
            throw new MembershipRejected('Instance registration has already expired.');
        }
        if ($membershipEnds->isBefore($instance->notAfter)) {
            throw new MembershipRejected('Instance registration must not outlive membership.');
        }
        if ($definition->notAfter->isBefore($instance->notAfter)) {
            throw new MembershipRejected('Instance registration must not outlive the service definition.');
        }
    }

    private function next(Revision $current): Revision
    {
        return new Revision($current->value + 1);
    }
}
