<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('v_xml_cdr', 'cdr_diagnostics')) {
            Schema::table('v_xml_cdr', fn (Blueprint $table) => $table->json('cdr_diagnostics')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('v_xml_cdr', fn (Blueprint $table) => $table->dropColumn('cdr_diagnostics'));
    }
};
