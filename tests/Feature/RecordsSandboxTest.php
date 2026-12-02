<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Demo only: on the demo, each visitor writes to their own copy of the seeded database (App\Support\Sandbox), so one
 * visitor's added, changed and removed orders never reach another. The demo_sid cookie picks the copy.
 */
class RecordsSandboxTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'records-sandbox-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->directory);
        $seed = $this->directory.DIRECTORY_SEPARATOR.'seed.sqlite';
        touch($seed);
        config(['database.connections.sqlite.database' => $seed]);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--seed' => true, '--force' => true])->assertSuccessful();
        config(['surveyjs.demo_mode' => true, 'surveyjs.demo.seed_database' => $seed, 'surveyjs.demo.sandbox_path' => $this->directory]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_one_visitors_writes_do_not_show_for_another(): void
    {
        $ann = str_repeat('a', 32);
        $ben = str_repeat('b', 32);
        $as = fn (string $id) => $this->withCredentials()->withUnencryptedCookie('demo_sid', $id);   // JSON requests send cookies only withCredentials()

        $as($ann)->patchJson('/api/orders/1', ['quantity' => 99])->assertNoContent();
        $as($ann)->deleteJson('/api/orders/2')->assertNoContent();
        $as($ann)->postJson('/api/orders', ['customer' => 'Ann'])->assertCreated();

        $annOrders = collect($as($ann)->getJson('/api/orders')->assertOk()->json());
        $benOrders = collect($as($ben)->getJson('/api/orders')->assertOk()->json());

        $this->assertSame([99, null, 241], [$annOrders->firstWhere('id', 1)['quantity'], $annOrders->firstWhere('id', 2), $annOrders->last()['id']]);
        $this->assertSame(json_decode((string) file_get_contents(base_path('shared/seed/orders.json')), true), $benOrders->all());
        $seed = new \PDO('sqlite:'.config('surveyjs.demo.seed_database'));   // the seed itself doesn't change
        $this->assertSame(240, (int) $seed->query('SELECT COUNT(*) FROM orders')->fetchColumn());
    }
}
