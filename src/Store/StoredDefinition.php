<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Manifest\ServiceDefinition;
use Gemvc\Mesh\Contracts\Security\SignedDocument;

final readonly class StoredDefinition
{
    public function __construct(
        public CredentialId $credentialId,
        public ServiceDefinition $definition,
        public SignedDocument $document,
    ) {
    }
}
