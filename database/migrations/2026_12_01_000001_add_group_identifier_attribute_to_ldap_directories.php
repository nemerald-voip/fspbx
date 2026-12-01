<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ldap_directories', 'group_identifier_attribute')) {
            return;
        }

        Schema::table('ldap_directories', function (Blueprint $table) {
            $table->string('group_identifier_attribute', 128)->default('uid');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ldap_directories', 'group_identifier_attribute')) {
            return;
        }

        Schema::table('ldap_directories', function (Blueprint $table) {
            $table->dropColumn('group_identifier_attribute');
        });
    }
};
