<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;

$h = new RegistryHarness();
$node = RsaKeyPair::generate();
$service = new ServiceId('sales');
$instance = new InstanceId('sales-01');
$enrolled = $h->enroll($node, $service, $instance);
$registry = $h->registry();
$signer = $h->signer($node);
$registry->registerService(RegistrationDocuments::definition(
    $signer,
    $enrolled->credential->publicKeyId,
    $enrolled->credential->credentialId,
    $h->definition($service),
));
$registry->registerInstance(RegistrationDocuments::instance(
    $signer,
    $enrolled->credential->publicKeyId,
    $enrolled->credential->credentialId,
    $h->instance($service, $instance, 'http://sales:80'),
));
$view = $registry->lookup($service);
echo $view->definition->serviceId->value, ' -> ', $view->instances[0]->baseUrl, PHP_EOL;
