<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dialplan_templates')) {
            Schema::create('dialplan_templates', function (Blueprint $table) {
                $table->uuid('template_uuid')->primary()->default(DB::raw('uuid_generate_v4()'));
                $table->string('template_key');
                $table->string('type', 10);
                $table->string('name');
                $table->integer('dialplan_order')->default(0);
                $table->text('content');
                $table->timestamps(6);
                $table->index(['template_key', 'type']);
            });
        }

        if (Schema::hasTable('v_dialplans') && ! Schema::hasColumn('v_dialplans', 'template_signature')) {
            Schema::table('v_dialplans', fn (Blueprint $table) => $table->char('template_signature', 64)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('v_dialplans') && Schema::hasColumn('v_dialplans', 'template_signature')) {
            Schema::table('v_dialplans', fn (Blueprint $table) => $table->dropColumn('template_signature'));
        }
        Schema::dropIfExists('dialplan_templates');
    }
};
