<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Store;

use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Registry\InstanceRecord;
use Gemvc\Mesh\Contracts\Security\SignedDocument;

final readonly class StoredInstance
{
    public function __construct(
        public CredentialId $credentialId,
        public InstanceRecord $instance,
        public SignedDocument $document,
    ) {
    }
}
