<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('business_hour_holidays', 'calendar')) {
            Schema::table('business_hour_holidays', function (Blueprint $table) {
                $table->json('calendar')->nullable();
            });
        }

        if (! Schema::hasTable('holiday_calendar_refreshes')) {
            Schema::create('holiday_calendar_refreshes', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->string('revision')->nullable();
                $table->uuid('cursor')->nullable();
                $table->boolean('scanned')->default(false);
                $table->json('failed')->nullable();
                $table->json('pending_contexts')->nullable();
                $table->string('completed_revision')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_calendar_refreshes');

        if (Schema::hasColumn('business_hour_holidays', 'calendar')) {
            Schema::table('business_hour_holidays', function (Blueprint $table) {
                $table->dropColumn('calendar');
            });
        }
    }
};
