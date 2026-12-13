<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Http\Invoke\HttpSynchronousInvoker;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Http\DiscoveredPeerCatalog;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;

if (!class_exists(HttpSynchronousInvoker::class)) {
    fwrite(STDERR, "Install gemvc/mesh-http:0.2.0 to run this optional example.\n");
    exit(1);
}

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
$catalog = DiscoveredPeerCatalog::build([$registry->lookup($service)], true);
echo $catalog->policyFor($service, $instance)->baseUrl, PHP_EOL;
