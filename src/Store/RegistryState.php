<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

use Gemvc\Mesh\Contracts\Identity\Revision;

final readonly class RegistryState
{
    /**
     * @param array<string, StoredDefinition> $definitions keyed by service id
     * @param array<string, StoredInstance> $instances keyed by instance id
     */
    public function __construct(
        public Revision $revision,
        public array $definitions,
        public array $instances,
    ) {
    }

    public static function empty(): self
    {
        return new self(new Revision(0), [], []);
    }
}
