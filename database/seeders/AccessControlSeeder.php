<?php

namespace Database\Seeders;

use App\Models\AccessControl;
use App\Models\DefaultSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AccessControlSeeder extends Seeder
{
    /** Populate an empty ACL database during initial installation. */
    public function run(): void
    {
        DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE v_access_controls IN SHARE ROW EXCLUSIVE MODE');
            }
            if (AccessControl::query()->exists()) {
                return;
            }

            $conf = DefaultSettings::query()
                ->where('default_setting_category', 'switch')
                ->where('default_setting_subcategory', 'conf')
                ->where('default_setting_name', 'dir')
                ->value('default_setting_value');
            $aclFile = rtrim($conf ?: '/etc/freeswitch', '/').'/autoload_configs/acl.conf';
            $source = is_file($aclFile.'.xml') ? $aclFile.'.xml' : $aclFile;
            if (! is_file($source)) {
                $source = __DIR__.'/data/acl.conf';
            }
            $xml = simplexml_load_file($source, options: LIBXML_NONET);
            if ($xml === false || ! count($xml->{'network-lists'}->list ?? [])) {
                throw new RuntimeException("No FreeSWITCH network lists found in {$source}.");
            }

            $hasProviders = (bool) $xml->xpath('/configuration/network-lists/list[@name="providers"]');
            foreach ($xml->{'network-lists'}->list as $list) {
                $name = (string) $list['name'];
                $default = (string) $list['default'];
                if ($name === '' || ! in_array($default, ['deny', 'allow'], true)) {
                    throw new RuntimeException("Invalid access control list in {$source}.");
                }
                // The shipped SIP profiles use providers for the old domains list.
                if ($name === 'domains' && ! $hasProviders) {
                    $name = 'providers';
                }
                $acl = AccessControl::create([
                    'access_control_name' => $name,
                    'access_control_default' => $default,
                    'access_control_description' => (string) $list['description'] ?: null,
                ]);
                foreach ($list->node as $node) {
                    // The XML handler builds provider domain entries from enabled extensions.
                    if (in_array($name, ['providers', 'domains'], true) && isset($node['domain']) && ! isset($node['cidr']) && (string) $node['type'] === 'allow') {
                        continue;
                    }
                    if ((string) $node['cidr'] === '' || ! in_array((string) $node['type'], ['deny', 'allow'], true)) {
                        throw new RuntimeException("Cannot import a node in the {$name} ACL from {$source}.");
                    }
                    $acl->nodes()->create([
                        'node_type' => (string) $node['type'],
                        'node_cidr' => (string) $node['cidr'],
                        'node_description' => (string) $node['description'] ?: null,
                    ]);
                }
            }
            if ($source === $aclFile.'.xml') {
                $this->command?->warn("Imported {$source}. The static ACL file is still in place.");
            }
        });
    }
}
