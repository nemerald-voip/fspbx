<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Domain;
use App\Services\FreeswitchEslService;
use App\Services\Install\InstallSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DomainFeatureDataPostgresTest extends TestCase
{
    private const TABLES = [
        'v_domains', 'v_devices', 'v_bridges', 'v_device_keys',
        'v_device_logs', 'v_device_settings', 'device_keys', 'business_hours',
        'business_hour_periods', 'business_hour_holidays', 'v_sms_destinations', 'message_groups',
        'messages', 'sms_destination_members', 'ringotel_conversations', 'ringotel_message_deliveries',
        'ringotel_message_syncs', 'message_auto_replies', 'message_opt_outs', 'message_webhook_settings',
        'message_api_requests', 'outbound_message_webhook_events', 'outbound_webhook_logs', 'call_webhook_subscriptions',
        'organizations', 'contacts', 'contact_phones', 'contact_emails',
        'contact_addresses', 'customer_notes', 'bridge_headers', 'device_key_templates',
        'device_key_template_keys', 'phonebooks', 'phonebook_contacts', 'device_phonebook',
        'call_flow_groups', 'dynamic_routes', 'dynamic_route_rules', 'paging_groups',
        'paging_group_extensions', 'flags', 'flag_rules', 'flag_extensions',
        'flag_overrides', 'ai_agents', 'ai_tool_invocations', 'ldap_directories',
        'ldap_directory_users', 'ldap_directory_groups', 'ldap_directory_group_members', 'ldap_directory_group_mappings',
        'ldap_directory_user_group_assignments', 'ldap_sync_runs', 'scheduled_announcement_schedules', 'scheduled_announcement_events',
        'scheduled_announcement_exceptions', 'scheduled_announcement_runs', 'basic_dialer_contact_lists', 'basic_dialer_contacts',
        'basic_dialer_campaigns', 'basic_dialer_campaign_recipients', 'basic_dialer_campaign_attempts', 'vm_notify_profiles',
        'vm_notify_profile_recipients', 'vm_notify_notifications', 'vm_notify_attempts', 'vm_notify_logs',
        'outbound_faxes', 'tigertms_api_logs', 'v_pin_numbers', 'v_contact_phones', 'v_contact_users',
        'v_users', 'users_adv_fields', 'user_domain_group_permissions', 'personal_access_tokens',
        'v_gateways', 'v_access_control_nodes',
        'v_extensions', 'v_extension_users', 'extension_advanced_settings', 'mobile_app_password_reset_links',
        'activity_log', 'v_music_on_hold', 'contact_center_callbacks', 'contact_center_callback_attempts',
    ];

    public function test_account_deletion_with_real_feature_migrations(): void
    {
        $lab = getenv('FSPBX_DOMAIN_DELETION_LAB');
        if (! $lab) {
            $this->markTestSkipped('Run tests/Feature/run-domain-deletion-lab.sh for the disposable PostgreSQL fixture.');
        }
        config(['database.default' => 'deletion_lab', 'database.connections.deletion_lab' => [
            'driver' => 'pgsql', 'host' => $lab, 'port' => 15467, 'database' => 'postgres',
            'username' => 'postgres', 'password' => '', 'charset' => 'utf8', 'search_path' => 'public',
        ], 'cache.default' => 'array', 'queue.default' => 'sync', 'session.driver' => 'array',
            'filesystems.disks.sounds.root' => $lab.'/sounds', 'filesystems.disks.recordings.root' => $lab.'/recordings']);
        $this->assertSame($lab.'/data', DB::selectOne("select current_setting('data_directory') as path")->path);
        Http::preventStrayRequests();
        Queue::fake();
        $esl = $this->createStub(FreeswitchEslService::class);
        $esl->method('isConnected')->willReturn(true);
        $esl->method('executeCommand')->willReturn('+OK');
        $this->app->instance(FreeswitchEslService::class, $esl);
        $this->createSchema();

        $keys = [];
        foreach (self::TABLES as $table) {
            $columns = DB::select("select column_name, udt_name, is_nullable, column_default from information_schema.columns
                where table_schema = 'public' and table_name = ? order by ordinal_position", [$table]);
            $this->assertNotEmpty($columns, $table);
            foreach ([1, 2] as $account) {
                $row = $this->fixture($table, $columns, $account);
                DB::table($table)->insert($row);
                $key = array_key_first($row);
                $keys[$table][$account] = [$key => $row[$key]];
            }
        }

        app(InstallSchema::class)->ensureDomainsSchema();
        $domain = Domain::where('domain_name', 'account1.invalid')->firstOrFail();
        session(['domain_uuid' => $domain->getKey()]);
        DB::transaction(fn () => $domain->delete());
        $survivors = [];
        foreach ($keys as $table => $accounts) {
            if (DB::table($table)->where($accounts[1])->exists()) {
                $survivors[] = $table;
            }
            $this->assertDatabaseHas($table, $accounts[2]);
        }
        $this->assertSame([], $survivors, 'Deleted account still owns rows.');
        $this->assertDatabaseMissing('activity_log', ['domain_uuid' => $domain->getKey()]);
    }

    private function createSchema(): void
    {
        DB::statement('CREATE EXTENSION "uuid-ossp"');
        app(InstallSchema::class)->ensureMusicOnHoldSchema();
        app(InstallSchema::class)->ensureDomainsSchema();
        foreach ([
            'v_sms_destinations' => 'sms_destination_uuid uuid primary key, domain_uuid uuid',
            'v_default_settings' => 'default_setting_category text, default_setting_name text, default_setting_subcategory text, default_setting_value text, default_setting_enabled boolean',
            'v_devices' => 'device_uuid uuid primary key, domain_uuid uuid, device_profile_uuid uuid',
            'v_bridges' => 'bridge_uuid uuid primary key, domain_uuid uuid',
            'v_fax_logs' => 'fax_log_uuid uuid primary key, domain_uuid uuid',
            'v_users' => 'user_uuid uuid primary key, domain_uuid uuid, add_user text, user_email text',
            'v_extensions' => 'extension_uuid uuid primary key, domain_uuid uuid, extension text',
            'v_voicemails' => 'voicemail_uuid uuid primary key, domain_uuid uuid, voicemail_id text',
            'v_call_center_agents' => 'call_center_agent_uuid uuid primary key, domain_uuid uuid, agent_contact text',
            'v_extension_users' => 'extension_user_uuid uuid primary key, domain_uuid uuid, extension_uuid uuid, user_uuid uuid',
            'users_adv_fields' => 'id uuid primary key, user_uuid uuid',
            'user_domain_permission' => 'id uuid primary key, user_uuid uuid, domain_uuid uuid',
            'user_domain_group_permissions' => 'id uuid primary key, user_uuid uuid, domain_group_uuid uuid',
            'personal_access_tokens' => 'id uuid primary key, tokenable_type text not null, tokenable_id uuid',
            'v_user_settings' => 'user_setting_uuid uuid primary key, domain_uuid uuid, user_uuid uuid',
            'v_user_groups' => 'user_group_uuid uuid primary key, domain_uuid uuid, user_uuid uuid, group_uuid uuid',
            'v_pin_numbers' => 'pin_number_uuid uuid primary key, domain_uuid uuid',
            'v_contact_phones' => 'contact_phone_uuid uuid primary key, domain_uuid uuid',
            'v_contact_users' => 'contact_user_uuid uuid primary key, domain_uuid uuid, user_uuid uuid',
            'v_gateways' => 'gateway_uuid uuid primary key, domain_uuid uuid, gateway text',
            'v_access_controls' => 'access_control_uuid uuid primary key, access_control_name text',
            'v_access_control_nodes' => 'access_control_node_uuid uuid primary key, access_control_uuid uuid, node_description text, node_cidr text',
            'locationables' => 'uuid uuid primary key, locationable_type text, locationable_id uuid',
            'messages' => 'message_uuid uuid primary key, domain_uuid uuid, source text, destination text, direction text, created_at timestamp',
            'v_device_keys' => 'device_key_uuid uuid primary key, domain_uuid uuid, device_uuid uuid',
            'v_device_logs' => 'device_log_uuid uuid primary key, domain_uuid uuid, device_uuid uuid',
            'v_device_settings' => 'device_setting_uuid uuid primary key, domain_uuid uuid, device_uuid uuid',
        ] as $table => $columns) {
            DB::statement("CREATE TABLE {$table} ({$columns})");
        }
        DB::table('v_access_controls')->insert(['access_control_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'access_control_name' => 'providers']);
        foreach (['2024_05_14_054105_create_activity_log_table' => \CreateActivityLogTable::class,
            '2024_05_21_162557_add_domain_uuid_to_activity_log_table' => \AddDomainUuidToActivityLogTable::class,
            '2024_07_03_153944_create_mobile_app_password_reset_links_table' => \CreateMobileAppPasswordResetLinksTable::class,
            '2024_12_19_324567_add_domain_to_mobile_app_password_reset_links_table' => \AddDomainToMobileAppPasswordResetLinksTable::class] as $file => $class) {
            require_once database_path("migrations/{$file}.php");
            (new $class)->up();
        }
        foreach (['2024_06_24', '2025_05_01', '2026_01_22', '2026_03_05', '2026_03_10', '2026_04_27', '2026_05_04',
            '2026_05_15', '2026_05_21', '2026_05_28', '2026_06_15', '2026_06_23', '2026_07_06', '2026_07_12',
            '2026_08_10', '2026_08_11', '2026_08_21', '2026_08_24', '2026_08_30', '2026_09_09', '2026_10_01', '2026_10_12',
            '2026_11_04', '2026_11_09'] as $date) {
            foreach (glob(database_path("migrations/{$date}*.php")) as $migration) {
                (require $migration)->up();
            }
        }
    }

    private function fixture(string $table, array $columns, int $account): array
    {
        $row = [];
        foreach ($columns as $column) {
            $name = $column->column_name;
            if ($name === 'current_attempt_uuid' && $table === 'contact_center_callbacks') {
                continue;
            }
            if ($column->udt_name === 'uuid') {
                // Give parents, accounts and children different UUIDs so the test detects wrong joins.
                $entity = match ($name) {
                    'uuid' => ['business_hours' => 'business_hour_uuid', 'paging_groups' => 'paging_group_uuid',
                        'flags' => 'flag_uuid'][$table] ?? $table,
                    'phoneable_id', 'addressable_id', 'emailable_id' => 'contact_uuid',
                    'tokenable_id' => 'user_uuid',
                    'callback_uuid' => 'contact_center_callback_uuid',
                    'id' => $table,
                    default => $name,
                };
                $row[$name] = \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_DNS, $account.'.'.$entity)->toString();
                if ($name === 'access_control_uuid') {
                    $row[$name] = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
                }
            } elseif (in_array($name, ['phoneable_type', 'addressable_type', 'emailable_type'], true)) {
                $row[$name] = Contact::class;
            } elseif ($name === 'music_on_hold_path') {
                $row[$name] = '$${sounds_dir}/music/account'.$account.'.invalid/fixture/8000';
            } elseif ($name === 'name_path' && $table === 'contact_center_callbacks') {
                $row[$name] = 'account'.$account.'.invalid/contact-center-callbacks/'.$row['contact_center_callback_uuid'].'/caller-name.wav';
            } elseif ($name === 'domain_name') {
                $row[$name] = "account{$account}.invalid";
            } elseif ($name === 'tokenable_type') {
                $row[$name] = \App\Models\User::class;
            } elseif ($name === 'node_description') {
                $row[$name] = 'Managed gateway:'.\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_DNS, $account.'.gateway_uuid');
            } elseif ($table === 'ai_agents' && $name === 'provider') {
                $row[$name] = 'retell';
            } elseif ($name === 'signing_secret') {
                $row[$name] = encrypt('fixture-secret', false);
            } elseif ($column->is_nullable === 'NO' && $column->column_default === null) {
                $row[$name] = match ($column->udt_name) {
                    'json', 'jsonb' => '[]', 'bool' => true, 'int2', 'int4', 'int8', 'numeric' => $account,
                    'timestamp', 'timestamptz' => '2026-01-01 00:00:00', 'date' => '2026-01-01', 'time' => '00:00:00',
                    default => (string) $account,
                };
            }
        }
        return $row;
    }
}
