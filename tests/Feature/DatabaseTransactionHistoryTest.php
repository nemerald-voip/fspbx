<?php

namespace Tests\Feature;

use App\Http\Controllers\DatabaseTransactionController;
use App\Models\DatabaseTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseTransactionHistoryTest extends TestCase
{
    public function test_transaction_history_has_only_read_routes(): void
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'database-transactions.')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
                $names[] = $route->getName();
            }
        }

        $this->assertEqualsCanonicalizing([
            'database-transactions.index', 'database-transactions.data', 'database-transactions.show',
        ], $names);
    }

    public function test_history_still_shows_changes_only_to_authorized_users_in_the_account(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('create table v_domains (domain_uuid text primary key, domain_name text, domain_description text)');
        DB::statement('create table v_database_transactions (database_transaction_uuid text primary key,
            domain_uuid text, transaction_type text, transaction_old text, transaction_new text)');
        $entry = DatabaseTransaction::create([
            'domain_uuid' => (string) Str::uuid(),
            'transaction_type' => 'update',
            'transaction_old' => '{"devices":[{"device_label":"Desk"}]}',
            'transaction_new' => '{"devices":[{"device_label":"Lobby"}]}',
        ]);
        $controller = app(DatabaseTransactionController::class);
        session(['domain_uuid' => $entry->domain_uuid]);
        $this->assertSame(403, $controller->show($entry->getKey())->getStatusCode());
        session(['permissions' => [(object) ['permission_name' => 'database_transaction_view']]]);
        $response = $controller->show($entry->getKey());
        $this->assertSame(200, $response->getStatusCode());
        $item = $response->getData(true)['item'];
        $this->assertArrayNotHasKey('can_undo', $item);
        $this->assertNotEmpty($item['diff']);
        $this->assertSame($entry->transaction_old, $item['raw']['old']);
        $this->assertSame($entry->transaction_new, $item['raw']['new']);

        session(['domain_uuid' => (string) Str::uuid()]);
        $this->assertSame(404, $controller->show($entry->getKey())->getStatusCode());
        $this->assertDatabaseCount('v_database_transactions', 1);
    }
}
