<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

/**
 * Replaceable persistence for verified registration documents.
 * Implementations must serialize writers; a lost lock is a storage failure.
 */
interface RegistryStore
{
    public function load(): RegistryState;

    public function save(RegistryState $state): void;

    /**
     * Load, mutate, and persist under one exclusive lock.
     *
     * @param callable(RegistryState): RegistryState $mutation
     */
    public function transact(callable $mutation): RegistryState;
}
