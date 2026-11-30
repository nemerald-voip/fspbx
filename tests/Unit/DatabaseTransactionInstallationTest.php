<?php

namespace Tests\Unit;

use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class DatabaseTransactionInstallationTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_legacy_writes_record_history_on_a_native_install(): void
    {
        if (! is_file(public_path('resources/classes/database.php'))) {
            $this->markTestSkipped('This integration test requires the public checkout.');
        }
        config([
            'database.default' => 'transaction_history_test',
            'database.connections.transaction_history_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        require_once public_path('resources/classes/database.php');
        require_once public_path('resources/classes/permissions.php');

        if (! defined('PROJECT_PATH')) {
            define('PROJECT_PATH', '');
        }
        $_SERVER['DOCUMENT_ROOT'] = $_SERVER['PROJECT_ROOT'] = public_path();
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SESSION['domain_uuid'] = (string) Str::uuid();
        $_SESSION['user_uuid'] = (string) Str::uuid();
        $writer = new \database();
        $writer->app_name = 'widgets';
        $writer->db = DB::connection()->getPdo();
        $writer->type = 'sqlite';
        $writer->db->sqliteCreateFunction('now', fn () => '2026-01-01 12:00:00');
        DB::statement('CREATE TABLE v_widgets (widget_uuid TEXT PRIMARY KEY, label TEXT, insert_date TEXT, insert_user TEXT, update_date TEXT, update_user TEXT)');

        $uuid = (string) Str::uuid();
        $data = ['widgets' => [['widget_uuid' => $uuid, 'label' => 'original']]];
        $writer->save($data);
        $this->assertDatabaseHas('v_widgets', ['widget_uuid' => $uuid, 'label' => 'original']);

        $installer = app(InstallSchema::class);
        $installer->ensureDatabaseTransactionsSchema();
        $writer->save($data, false);
        $this->assertDatabaseCount('v_database_transactions', 0);

        $data['widgets'][0]['label'] = 'updated';
        $writer->save($data);
        $writer->delete(['widgets' => [['widget_uuid' => $uuid]]]);
        $installer->ensureDatabaseTransactionsSchema();
        $history = DB::table('v_database_transactions')->get()->keyBy('transaction_type');
        $this->assertCount(2, $history);
        $this->assertSame('original', json_decode($history['update']->transaction_old, true)['widgets'][0]['label']);
        $this->assertSame('updated', json_decode($history['update']->transaction_new, true)['widgets'][0]['label']);
        $this->assertSame('updated', json_decode($history['delete']->transaction_old, true)['widgets'][0]['label']);
        $this->assertSame($_SESSION['domain_uuid'], $history['delete']->domain_uuid);
        $this->assertSame($_SESSION['user_uuid'], $history['delete']->user_uuid);
        $this->assertDatabaseCount('v_widgets', 0);
    }
}
