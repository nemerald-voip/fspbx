<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DeviceCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE v_device_vendors IN SHARE ROW EXCLUSIVE MODE');
            }
            if (DB::table('v_device_vendors')->exists()) {
                return;
            }

            $groups = DB::table('v_groups')->whereNull('domain_uuid')
                ->whereIn('group_name', ['admin', 'superadmin'])->pluck('group_uuid', 'group_name');
            $catalog = json_decode(file_get_contents(__DIR__.'/data/device_vendor_functions.json'), true, flags: JSON_THROW_ON_ERROR);
            foreach ($catalog as $name => $functions) {
                $vendorUuid = (string) Str::uuid();
                DB::table('v_device_vendors')->insert([
                    'device_vendor_uuid' => $vendorUuid, 'name' => $name, 'enabled' => 'true',
                ]);
                $rows = [];
                $grants = [];
                foreach ($functions as $function) {
                    $functionUuid = (string) Str::uuid();
                    $rows[] = [
                        'device_vendor_uuid' => $vendorUuid,
                        'device_vendor_function_uuid' => $functionUuid,
                        'type' => $function['type'],
                        'subtype' => $function['subtype'] ?? null,
                        'value' => $function['value'] ?? null,
                        'description' => $function['description'] ?? null,
                        'enabled' => 'true',
                    ];
                    foreach ($groups as $groupName => $groupUuid) {
                        $grants[] = [
                            'device_vendor_function_group_uuid' => (string) Str::uuid(),
                            'device_vendor_uuid' => $vendorUuid,
                            'device_vendor_function_uuid' => $functionUuid,
                            'group_name' => $groupName,
                            'group_uuid' => $groupUuid,
                        ];
                    }
                }
                DB::table('v_device_vendor_functions')->insert($rows);
                DB::table('v_device_vendor_function_groups')->insert($grants);
            }
        });
    }
}
