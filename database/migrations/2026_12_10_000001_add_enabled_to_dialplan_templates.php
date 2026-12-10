<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dialplan_templates', 'enabled')) {
            Schema::table('dialplan_templates', function (Blueprint $table) {
                $table->boolean('enabled')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('dialplan_templates', 'enabled')) {
            Schema::table('dialplan_templates', function (Blueprint $table) {
                $table->dropColumn('enabled');
            });
        }
    }
};
