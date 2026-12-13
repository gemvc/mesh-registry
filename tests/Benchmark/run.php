<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Gemvc\Mesh\Contracts\Identity\InstanceId;
use Gemvc\Mesh\Contracts\Identity\ServiceId;
use Gemvc\Mesh\Identity\Crypto\RsaKeyPair;
use Gemvc\Mesh\Registry\Cache\CachedRegistryReader;
use Gemvc\Mesh\Registry\Cache\InMemoryVerifiedServiceCache;
use Gemvc\Mesh\Registry\Document\RegistrationDocuments;
use Gemvc\Mesh\Registry\Tests\Support\RegistryHarness;

$h = new RegistryHarness();
$node = RsaKeyPair::generate();
$service = new ServiceId('sales');
$instance = new InstanceId('sales-01');
$enrolled = $h->enroll($node, $service, $instance);
$registry = $h->registry();
$signer = $h->signer($node);
$def = RegistrationDocuments::definition($signer, $enrolled->credential->publicKeyId, $enrolled->credential->credentialId, $h->definition($service));
$inst = RegistrationDocuments::instance($signer, $enrolled->credential->publicKeyId, $enrolled->credential->credentialId, $h->instance($service, $instance, 'http://sales:80'));

$samples = 30;
$reg = [];
for ($i = 0; $i < $samples; $i++) {
    $h->replays = new \Gemvc\Mesh\Identity\Replay\InMemoryReplayGuard();
    $local = $h->registry();
    $t = hrtime(true);
    $local->registerService(RegistrationDocuments::definition($signer, $enrolled->credential->publicKeyId, $enrolled->credential->credentialId, $h->definition($service)));
    $local->registerInstance(RegistrationDocuments::instance($signer, $enrolled->credential->publicKeyId, $enrolled->credential->credentialId, $h->instance($service, $instance, 'http://sales:80')));
    $reg[] = (hrtime(true) - $t) / 1e6;
}
$registry->registerService($def);
$registry->registerInstance($inst);
$uncached = [];
for ($i = 0; $i < $samples; $i++) {
    $t = hrtime(true);
    $registry->lookup($service);
    $uncached[] = (hrtime(true) - $t) / 1e6;
}
$cache = new InMemoryVerifiedServiceCache();
$reader = new CachedRegistryReader($registry, $cache, $h->clock, 30);
$reader->lookup($service);
$cached = [];
for ($i = 0; $i < $samples; $i++) {
    $t = hrtime(true);
    $reader->lookup($service);
    $cached[] = (hrtime(true) - $t) / 1e6;
}
$stat = static function (array $rows): array {
    sort($rows);
    return [
        'n' => count($rows),
        'min_ms' => round($rows[0], 3),
        'p50_ms' => round($rows[(int) floor(count($rows) * 0.5)], 3),
        'max_ms' => round($rows[count($rows) - 1], 3),
    ];
};
$out = [
    'php' => PHP_VERSION,
    'samples' => $samples,
    'register_service_and_instance' => $stat($reg),
    'lookup_no_cache' => $stat($uncached),
    'lookup_valid_cache' => $stat($cached),
];
file_put_contents(dirname(__DIR__, 2) . '/docs/validation/benchmark.json', json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
echo json_encode($out, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
