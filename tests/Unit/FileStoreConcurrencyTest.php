<?php

declare(strict_types=1);

namespace Gemvc\Mesh\Registry\Tests\Unit;

use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Registry\Store\FileRegistryStore;
use Gemvc\Mesh\Registry\Store\RegistryState;
use PHPUnit\Framework\TestCase;

final class FileStoreConcurrencyTest extends TestCase
{
    public function testConcurrentTransactsRemainAtomic(): void
    {
        $path = sys_get_temp_dir() . '/mesh-registry-conc-' . bin2hex(random_bytes(4)) . '.json';
        $script = sys_get_temp_dir() . '/mesh-registry-conc-' . bin2hex(random_bytes(4)) . '.php';
        try {
            (new FileRegistryStore($path))->save(RegistryState::empty());
            $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
            file_put_contents($script, <<<'PHP'
<?php
declare(strict_types=1);
require $argv[1];
use Gemvc\Mesh\Contracts\Identity\Revision;
use Gemvc\Mesh\Registry\Store\FileRegistryStore;
use Gemvc\Mesh\Registry\Store\RegistryState;
$store = new FileRegistryStore($argv[2]);
$store->transact(function (RegistryState $state): RegistryState {
    usleep(200000);
    return new RegistryState(
        new Revision($state->revision->value + 1),
        $state->definitions,
        $state->instances,
        $state->removedDigests,
    );
});
PHP);
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $cmd = [PHP_BINARY, $script, $autoload, $path];
            $one = proc_open($cmd, $descriptors, $pipesOne);
            $two = proc_open($cmd, $descriptors, $pipesTwo);
            self::assertIsResource($one);
            self::assertIsResource($two);
            fclose($pipesOne[0]);
            fclose($pipesTwo[0]);
            $outOne = stream_get_contents($pipesOne[1]);
            $errOne = stream_get_contents($pipesOne[2]);
            $outTwo = stream_get_contents($pipesTwo[1]);
            $errTwo = stream_get_contents($pipesTwo[2]);
            fclose($pipesOne[1]);
            fclose($pipesOne[2]);
            fclose($pipesTwo[1]);
            fclose($pipesTwo[2]);
            $statusOne = proc_close($one);
            $statusTwo = proc_close($two);
            self::assertSame(0, $statusOne, $outOne . $errOne);
            self::assertSame(0, $statusTwo, $outTwo . $errTwo);
            self::assertSame(2, (new FileRegistryStore($path))->load()->revision->value);
        } finally {
            @unlink($path);
            @unlink($script);
        }
    }
}
