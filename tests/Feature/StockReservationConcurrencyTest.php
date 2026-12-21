<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Produit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockReservationConcurrencyTest extends TestCase
{
    public function test_two_independent_mysql_transactions_cannot_reserve_the_last_unit(): void
    {
        $databaseName = (string) config('database.connections.mysql.database');

        if (
            config('database.default') !== 'mysql'
            || ! app()->environment('testing')
            || ! str_ends_with($databaseName, '_test')
        ) {
            $this->markTestSkipped(
                'Requires an explicitly configured MySQL testing database whose name ends with _test.'
            );
        }

        $store = Boutique::create([
            'nom' => 'Concurrent stock test',
            'slug' => 'concurrent-stock-'.Str::uuid(),
            'statut' => 'active',
        ]);
        $product = $store->produits()->create([
            'nom' => 'Dernière unité concurrente',
            'slug' => 'concurrent-product-'.Str::uuid(),
            'prix' => 10,
            'stock' => 1,
            'actif' => true,
        ]);
        $readyPath = tempnam(sys_get_temp_dir(), 'stock-ready-');
        $resultPath = tempnam(sys_get_temp_dir(), 'stock-result-');
        $process = null;
        $pipes = [];

        try {
            DB::beginTransaction();
            app(\App\Services\StockCommandeService::class)->reserverStock($product, null, 1);

            $script = <<<'PHP'
require getcwd().DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require getcwd().DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
file_put_contents(__READY_PATH__, 'attempting');
try {
    $product = App\Models\Produit::query()->findOrFail(__PRODUCT_ID__);
    app(App\Services\StockCommandeService::class)->reserverStock($product, null, 1);
    file_put_contents(__RESULT_PATH__, 'reserved');
} catch (Illuminate\Validation\ValidationException) {
    file_put_contents(__RESULT_PATH__, 'insufficient');
} catch (Throwable $exception) {
    file_put_contents(__RESULT_PATH__, 'error:'.$exception->getMessage());
}
PHP;
            $script = strtr($script, [
                '__READY_PATH__' => var_export($readyPath, true),
                '__RESULT_PATH__' => var_export($resultPath, true),
                '__PRODUCT_ID__' => (string) $product->id,
            ]);

            $process = proc_open(
                [PHP_BINARY, '-r', $script],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
                base_path()
            );

            if (! is_resource($process)) {
                self::fail('Could not start the independent MySQL reservation process.');
            }

            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $readyDeadline = microtime(true) + 10;

            while (! file_exists($readyPath) && microtime(true) < $readyDeadline) {
                usleep(10000);
            }

            self::assertFileExists($readyPath, 'The second connection did not start its reservation attempt.');
            usleep(250000);
            DB::commit();

            $resultDeadline = microtime(true) + 10;

            while (! file_exists($resultPath) && microtime(true) < $resultDeadline) {
                $status = proc_get_status($process);

                if (! $status['running']) {
                    break;
                }

                usleep(10000);
            }

            self::assertFileExists($resultPath, 'The concurrent reservation process did not finish.');
            self::assertSame('insufficient', file_get_contents($resultPath));
            self::assertSame(0, $product->fresh()->stock);
        } finally {
            if (is_resource($process)) {
                $status = proc_get_status($process);

                if ($status['running']) {
                    proc_terminate($process);
                }

                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }

                proc_close($process);
            }

            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (file_exists($readyPath)) {
                unlink($readyPath);
            }

            if (file_exists($resultPath)) {
                unlink($resultPath);
            }

            $product->delete();
            $store->delete();
        }
    }
}
