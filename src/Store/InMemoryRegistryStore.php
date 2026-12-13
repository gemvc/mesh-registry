<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

/** Process-local store. Every PHP request starts empty unless the process is long-lived. */
final class InMemoryRegistryStore implements RegistryStore
{
    private RegistryState $state;

    public function __construct()
    {
        $this->state = RegistryState::empty();
    }

    public function load(): RegistryState
    {
        return $this->state;
    }

    public function save(RegistryState $state): void
    {
        $this->state = $state;
    }

    /**
     * @param callable(RegistryState): RegistryState $mutation
     */
    public function transact(callable $mutation): RegistryState
    {
        $this->state = $mutation($this->state);

        return $this->state;
    }
}
