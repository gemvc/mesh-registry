<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Http;

use Gemvc\Mesh\Contracts\Exception\InvalidContractException;
use Gemvc\Mesh\Contracts\Identity\CredentialId;
use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Contracts\Payload\ApplicationPayload;
use Gemvc\Mesh\Contracts\Registry\RegistryReader;
use Gemvc\Mesh\Contracts\Registry\RegistryWriter;
use Gemvc\Mesh\Contracts\Registry\ServiceView;
use Gemvc\Mesh\Http\Inbound\VerifiedInboundCall;
use Gemvc\Mesh\Registry\Canonical\CanonicalDefinition;
use Gemvc\Mesh\Registry\Canonical\CanonicalInstance;
use Gemvc\Mesh\Registry\Canonical\Json;
use Gemvc\Mesh\Registry\Document\SignedDocumentCodec;

final class RegistryHttpFacade
{
    public function __construct(
        private readonly RegistryWriter $writer,
        private readonly RegistryReader $reader,
    ) {
    }

    public function handle(VerifiedInboundCall $call): ApplicationPayload
    {
        $method = $call->endpoint->operation->apiMethod;

        return match ($method) {
            'registerService' => $this->revision($this->writer->registerService(SignedDocumentCodec::fromPayload($call->payload))),
            'registerInstance' => $this->revision($this->writer->registerInstance(SignedDocumentCodec::fromPayload($call->payload))),
            'renewInstance' => $this->revision($this->writer->renewInstance(SignedDocumentCodec::fromPayload($call->payload))),
            'removeInstance' => $this->remove($call->payload),
            'lookup' => $this->lookup($call->payload),
            'snapshot' => $this->snapshot(),
            default => throw new InvalidContractException('Registry method is not published.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function encodeView(ServiceView $view): array
    {
        $placeholder = new CredentialId('view-placeholder');
        $instances = [];
        foreach ($view->instances as $instance) {
            $instances[] = json_decode(CanonicalInstance::encode($placeholder, $instance), true, 16, JSON_THROW_ON_ERROR);
        }

        return [
            'definition' => json_decode(CanonicalDefinition::encode($placeholder, $view->definition), true, 32, JSON_THROW_ON_ERROR),
            'instances' => $instances,
        ];
    }

    public static function decodeView(ApplicationPayload $payload): ServiceView
    {
        $root = Json::object($payload->bytes);
        $definitionRow = $root['definition'] ?? null;
        $instanceRows = $root['instances'] ?? null;
        if (!is_array($definitionRow) || !is_array($instanceRows) || !array_is_list($instanceRows)) {
            throw new InvalidContractException('Lookup response is invalid.');
        }
        $definition = CanonicalDefinition::decode(Json::encode($definitionRow))['definition'];
        $instances = [];
        foreach ($instanceRows as $row) {
            if (!is_array($row)) {
                throw new InvalidContractException('Lookup response is invalid.');
            }
            $instances[] = CanonicalInstance::decode(Json::encode($row))['instance'];
        }

        return new ServiceView($definition, $instances);
    }

    private function remove(ApplicationPayload $payload): ApplicationPayload
    {
        $document = SignedDocumentCodec::fromPayload($payload);
        $decoded = json_decode($document->payloadJson, true);
        if (!is_array($decoded) || !isset($decoded['instance_id']) || !is_string($decoded['instance_id'])) {
            throw new InvalidContractException('Removal document is invalid.');
        }

        return $this->revision($this->writer->removeInstance(new InstanceId($decoded['instance_id']), $document->signature));
    }

    private function lookup(ApplicationPayload $payload): ApplicationPayload
    {
        $body = Json::object($payload->bytes);
        $service = $body['service_id'] ?? null;
        if (!is_string($service)) {
            throw new InvalidContractException('Lookup requires service_id.');
        }

        return new ApplicationPayload(Json::encode(self::encodeView($this->reader->lookup(new ServiceId($service)))), 'application/json');
    }

    private function snapshot(): ApplicationPayload
    {
        $snap = $this->reader->snapshot();
        $definitions = [];
        foreach ($snap->definitions as $document) {
            $definitions[] = SignedDocumentCodec::toArray($document);
        }
        $instances = [];
        foreach ($snap->instances as $document) {
            $instances[] = SignedDocumentCodec::toArray($document);
        }

        return new ApplicationPayload(Json::encode([
            'captured_at' => Json::stamp($snap->capturedAt->instant),
            'definitions' => $definitions,
            'instances' => $instances,
            'revision' => $snap->revision->value,
        ]), 'application/json');
    }

    private function revision(Revision $revision): ApplicationPayload
    {
        return new ApplicationPayload(Json::encode(['revision' => $revision->value]), 'application/json');
    }
}
