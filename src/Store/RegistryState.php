<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

use Gemvc\Mesh\Contracts\Identity\Revision;

final readonly class RegistryState
{
    /**
     * @param array<string, StoredDefinition> $definitions keyed by service id
     * @param array<string, StoredInstance> $instances keyed by instance id
     * @param array<string, string> $removedDigests instance id => SHA-256 of last removed payload
     */
    public function __construct(
        public Revision $revision,
        public array $definitions,
        public array $instances,
        public array $removedDigests = [],
    ) {
    }

    public static function empty(): self
    {
        return new self(new Revision(0), [], [], []);
    }
}
