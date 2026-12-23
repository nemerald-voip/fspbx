<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Schema only. Existing null providers are interpreted as Ringotel at runtime.
        if (Schema::hasTable('mobile_app_users')) {
            if (! Schema::hasColumn('mobile_app_users', 'provider')) {
                Schema::table('mobile_app_users', fn (Blueprint $table) => $table->string('provider')->nullable());
            }

            // Fonimo uses the account and SIP username. Preserve the existing PostgreSQL column types.
            $columns = collect(Schema::getColumns('mobile_app_users'))->keyBy('name');
            foreach (['conn_id', 'user_id'] as $column) {
                if (isset($columns[$column]) && ! $columns[$column]['nullable']) {
                    DB::statement("ALTER TABLE mobile_app_users ALTER COLUMN {$column} DROP NOT NULL");
                }
            }

            $keys = ['domain_uuid', 'extension_uuid'];
            if (Schema::hasColumns('mobile_app_users', $keys) && ! Schema::hasIndex('mobile_app_users', $keys)) {
                Schema::table('mobile_app_users', fn (Blueprint $table) => $table->index($keys));
            }
        }

        $links = 'mobile_app_password_reset_links';
        if (Schema::hasTable($links)) {
            if (! Schema::hasColumn($links, 'mobile_app_user_uuid')) {
                Schema::table($links, fn (Blueprint $table) => $table->uuid('mobile_app_user_uuid')->nullable());
            }
            if (! Schema::hasIndex($links, ['mobile_app_user_uuid'])) {
                Schema::table($links, fn (Blueprint $table) => $table->index('mobile_app_user_uuid'));
            }
        }

        if (! Schema::hasTable('mobile_app_integrations')) {
            Schema::create('mobile_app_integrations', function (Blueprint $table) {
                $table->string('provider')->primary();
                $table->text('credentials');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Objects may have existed before this migration. Never drop shared credentials or assignments.
        throw new RuntimeException('Mobile app provider data must be preserved. Automatic rollback is unavailable.');
    }
};
