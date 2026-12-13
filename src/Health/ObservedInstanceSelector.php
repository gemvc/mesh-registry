<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Health;

use Gemvc\Mesh\Contracts\Exception\NoSuitableInstanceException;
use Gemvc\Mesh\Contracts\Health\HealthObservation;
use Gemvc\Mesh\Contracts\Health\HealthStatus;
use Gemvc\Mesh\Contracts\Health\InstanceSelector;
use Gemvc\Mesh\Contracts\Health\SelectionPolicy;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Support\UtcTimestamp;

final class ObservedInstanceSelector implements InstanceSelector
{
    public function __construct(private readonly ?InstanceSelector $inner = null)
    {
    }

    /**
     * @param list<InstanceRecord> $candidates
     * @param list<HealthObservation> $observations
     */
    public function select(
        array $candidates,
        array $observations,
        SelectionPolicy $policy,
        UtcTimestamp $now,
    ): InstanceRecord {
        $usable = [];
        foreach ($candidates as $candidate) {
            if ($candidate->isExpired($now)) {
                continue;
            }
            if ($this->notReady($candidate, $observations, $now)) {
                continue;
            }
            $usable[] = $candidate;
        }
        if ($usable === []) {
            throw new NoSuitableInstanceException('No unexpired and ready instance is available.');
        }
        if ($this->inner instanceof InstanceSelector) {
            return $this->inner->select($usable, $observations, $policy, $now);
        }
        if ($policy === SelectionPolicy::LowestDefinitionRevision) {
            usort(
                $usable,
                static fn (InstanceRecord $left, InstanceRecord $right): int => $left->definitionRevision->value <=> $right->definitionRevision->value
            );
        }

        return $usable[0];
    }

    /**
     * @param list<HealthObservation> $observations
     */
    private function notReady(InstanceRecord $candidate, array $observations, UtcTimestamp $now): bool
    {
        foreach ($observations as $observation) {
            if ($observation->targetId->value !== $candidate->instanceId->value) {
                continue;
            }
            if (!$observation->isFresh($now)) {
                continue;
            }

            return $observation->status === HealthStatus::NotReady;
        }

        return false;
    }
}
