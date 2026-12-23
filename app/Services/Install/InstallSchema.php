<?php

namespace App\Services\Install;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InstallSchema
{
    private const EXTENSIONS_APP_UUID = 'e68d9689-2769-e013-28fa-6214bf47fca3';
    private const RING_GROUPS_APP_UUID = '1d61fb65-1eec-bc73-a6ee-a6203b4fe6f2';
    private const IVR_MENUS_APP_UUID = 'a5788e9b-58bc-bd1b-df59-fff5d51253ab';
    private const FOLLOW_ME_APP_UUID = 'f5210fba-337d-4e05-86b6-7a2fd9dc7c42';
    private const ACTIVE_CALLS_APP_UUID = 'ec8530a9-903a-469d-3717-281f798b9ef6';

    public function ensureSchemas(): void
    {
        $this->ensureDomainsSchema();
        $this->ensureSettingsSchema();
        $this->ensureUsersSchema();
        $this->ensureGroupsSchema();
        $this->ensureMenuSchema();
        $this->ensureDialplansSchema();
        $this->ensurePhoneNumbersSchema();
        $this->ensureExtensionsSchema();
        $this->ensureRingGroupsSchema();
        $this->ensureIvrMenusSchema();
        $this->ensureFollowMeSchema();
        $this->ensureAccessControlsSchema();
        $this->ensureEventGuardLogsSchema();
        $this->ensureBasicQueuesSchema();
        $this->ensureConferenceCentersSchema();
        $this->ensureConferencesSchema();
        $this->ensureNumberTranslationsSchema();
        $this->ensurePinNumbersSchema();
        $this->ensureDevicesSchema();
        $this->ensureContactDirectorySchema();
        $this->ensureGatewaysSchema();
        $this->ensureSipProfilesSchema();
        $this->ensureRecordingsSchema();
        $this->ensureStreamsSchema();
        $this->ensureSwitchVariablesSchema();
        $this->ensureCallDetailRecordsSchema();
        $this->ensureVoicemailsSchema();
        $this->ensureVoicemailGreetingsSchema();
        $this->ensureBridgesSchema();
        $this->ensureCallBlockSchema();
        $this->ensureCallFlowsSchema();
        $this->ensureCnamSchema();
        $this->ensureFaxSchema();
        $this->ensureModulesSchema();
        $this->ensureMusicOnHoldSchema();
        $this->ensureEmailTemplatesSchema();
    }

    public function ensureMetadata(): void
    {
        $this->seedExtensionPermissions();
        $this->seedExtensionDefaultSettings();
        $this->seedRingGroupPermissions();
        $this->seedRingGroupDefaultSettings();
        $this->seedIvrMenuPermissions();
        $this->seedIvrMenuDefaultSettings();
        $this->seedFollowMeDefaultSettings();
        $this->seedActiveCallPermissions();
    }

    public function ensureDomainsSchema(): void
    {
        if (Schema::hasTable('v_domains')) {
            return;
        }

        Schema::create('v_domains', function (Blueprint $table) {
            $table->uuid('domain_uuid')->primary();
            $table->uuid('domain_parent_uuid')->nullable();
            $table->text('domain_name')->nullable();
            $table->boolean('domain_enabled')->nullable();
            $table->text('domain_description')->nullable();
            $this->addAuditColumns($table);
        });
    }

    public function ensureSettingsSchema(): void
    {
        foreach (['default', 'domain'] as $scope) {
            $name = "v_{$scope}_settings";
            if (Schema::hasTable($name)) {
                continue;
            }
            Schema::create($name, function (Blueprint $table) use ($scope) {
                $prefix = $scope.'_setting_';
                $table->uuid($prefix.'uuid')->primary();
                if ($scope === 'domain') {
                    $table->uuid('domain_uuid')->nullable();
                }
                $table->uuid('app_uuid')->nullable();
                $table->text($prefix.'category')->nullable();
                $table->text($prefix.'subcategory')->nullable();
                $table->text($prefix.'name')->nullable();
                $table->text($prefix.'value')->nullable();
                $table->rawColumn($prefix.'order', 'numeric')->nullable();
                $table->boolean($prefix.'enabled')->nullable();
                $table->text($prefix.'description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_languages')) {
            Schema::create('v_languages', function (Blueprint $table) {
                $table->uuid('language_uuid')->primary();
                $table->text('language')->nullable();
                $table->text('code')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_countries')) {
            Schema::create('v_countries', function (Blueprint $table) {
                $table->uuid('country_uuid')->primary();
                $table->text('country')->nullable();
                $table->text('iso_a2')->nullable();
                $table->text('iso_a3')->nullable();
                $table->rawColumn('num', 'numeric')->nullable();
                $table->text('country_code')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureUsersSchema(): void
    {
        if (!Schema::hasTable('v_users')) {
            Schema::create('v_users', function (Blueprint $table) {
                $table->uuid('user_uuid')->primary();
                $table->uuid('domain_uuid')->nullable();
                $table->uuid('contact_uuid')->nullable();
                $table->text('username')->nullable();
                $table->text('password')->nullable();
                $table->text('salt')->nullable();
                $table->text('user_email')->nullable();
                $table->text('user_status')->nullable();
                $table->text('api_key')->nullable();
                $table->text('user_totp_secret')->nullable();
                $table->text('user_type')->nullable();
                $table->text('user_enabled')->nullable();
                $table->text('add_user')->nullable();
                $table->text('add_date')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_user_groups')) {
            Schema::create('v_user_groups', function (Blueprint $table) {
                $table->uuid('user_group_uuid')->primary();
                $table->uuid('domain_uuid')->nullable();
                $table->text('group_name')->nullable();
                $table->uuid('group_uuid')->nullable();
                $table->uuid('user_uuid')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_user_settings')) {
            Schema::create('v_user_settings', function (Blueprint $table) {
                $table->uuid('user_setting_uuid')->primary();
                $table->uuid('user_uuid')->nullable();
                $table->uuid('domain_uuid')->nullable();
                $table->text('user_setting_category')->nullable();
                $table->text('user_setting_subcategory')->nullable();
                $table->text('user_setting_name')->nullable();
                $table->text('user_setting_value')->nullable();
                $table->rawColumn('user_setting_order', 'numeric')->nullable();
                $table->boolean('user_setting_enabled')->nullable();
                $table->text('user_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_user_logs')) {
            Schema::create('v_user_logs', function (Blueprint $table) {
                $table->uuid('user_log_uuid')->primary();
                $table->uuid('domain_uuid')->nullable();
                $table->timestampTz('timestamp')->nullable();
                $table->uuid('user_uuid')->nullable();
                $table->text('username')->nullable();
                $table->string('email')->nullable();
                $table->text('type')->nullable();
                $table->text('result')->nullable();
                $table->text('remote_address')->nullable();
                $table->text('user_agent')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureGroupsSchema(): void
    {
        if (!Schema::hasTable('v_permissions')) {
            Schema::create('v_permissions', function (Blueprint $table) {
                $table->uuid('permission_uuid')->primary();
                $table->uuid('application_uuid')->nullable();
                $table->text('application_name')->nullable();
                $table->text('permission_name')->nullable();
                $table->text('permission_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_groups')) {
            Schema::create('v_groups', function (Blueprint $table) {
                $table->uuid('group_uuid')->primary();
                $table->uuid('domain_uuid')->nullable();
                $table->text('group_name')->nullable();
                $table->text('group_protected')->nullable();
                $table->rawColumn('group_level', 'numeric')->nullable();
                $table->text('group_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_group_permissions')) {
            Schema::create('v_group_permissions', function (Blueprint $table) {
                $table->uuid('group_permission_uuid')->primary();
                $table->uuid('domain_uuid')->nullable();
                $table->text('permission_name')->nullable();
                $table->text('permission_protected')->nullable();
                $table->text('permission_assigned')->nullable();
                $table->text('group_name')->nullable();
                $table->uuid('group_uuid')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureDialplansSchema(): void
    {
        if (!Schema::hasTable('v_dialplans')) {
            Schema::create('v_dialplans', function (Blueprint $table) {
                $table->uuid('domain_uuid')->nullable();
                $table->uuid('dialplan_uuid')->primary();
                $table->uuid('app_uuid')->nullable();
                $table->text('hostname')->nullable();
                $table->text('dialplan_context')->nullable();
                $table->text('dialplan_name')->nullable();
                $table->text('dialplan_number')->nullable();
                $table->text('dialplan_destination')->nullable();
                $table->text('dialplan_continue')->nullable();
                $table->text('dialplan_xml')->nullable();
                $table->rawColumn('dialplan_order', 'numeric')->nullable();
                $table->text('dialplan_enabled')->nullable();
                $table->text('dialplan_description')->nullable();
                $table->char('template_signature', 64)->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_dialplan_details')) {
            Schema::create('v_dialplan_details', function (Blueprint $table) {
                $table->uuid('domain_uuid')->nullable();
                $table->uuid('dialplan_uuid')->nullable();
                $table->uuid('dialplan_detail_uuid')->primary();
                $table->text('dialplan_detail_tag')->nullable();
                $table->text('dialplan_detail_type')->nullable();
                $table->text('dialplan_detail_data')->nullable();
                $table->text('dialplan_detail_break')->nullable();
                $table->text('dialplan_detail_inline')->nullable();
                $table->rawColumn('dialplan_detail_group', 'numeric')->nullable();
                $table->rawColumn('dialplan_detail_order', 'numeric')->nullable();
                $table->boolean('dialplan_detail_enabled')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensurePhoneNumbersSchema(): void
    {
        if (Schema::hasTable('v_destinations')) {
            return;
        }

        Schema::create('v_destinations', function (Blueprint $table) {
            $table->uuid('domain_uuid')->nullable();
            $table->uuid('destination_uuid')->primary();
            $table->uuid('dialplan_uuid')->nullable();
            $table->uuid('fax_uuid')->nullable();
            $table->uuid('user_uuid')->nullable();
            $table->uuid('group_uuid')->nullable();
            $table->text('destination_type')->nullable();
            $table->text('destination_number')->nullable();
            $table->text('destination_trunk_prefix')->nullable();
            $table->text('destination_area_code')->nullable();
            $table->text('destination_prefix')->nullable();
            $table->text('destination_condition_field')->nullable();
            $table->text('destination_number_regex')->nullable();
            $table->text('destination_caller_id_name')->nullable();
            $table->text('destination_caller_id_number')->nullable();
            $table->text('destination_cid_name_prefix')->nullable();
            $table->text('destination_context')->nullable();
            $table->text('destination_record')->nullable();
            $table->text('destination_hold_music')->nullable();
            $table->text('destination_distinctive_ring')->nullable();
            $table->text('destination_accountcode')->nullable();
            $table->rawColumn('destination_type_voice', 'numeric')->nullable();
            $table->rawColumn('destination_type_fax', 'numeric')->nullable();
            $table->rawColumn('destination_type_emergency', 'numeric')->nullable();
            $table->rawColumn('destination_type_text', 'numeric')->nullable();
            $table->json('destination_conditions')->nullable();
            $table->json('destination_actions')->nullable();
            $table->text('destination_app')->nullable();
            $table->text('destination_data')->nullable();
            $table->text('destination_alternate_app')->nullable();
            $table->text('destination_alternate_data')->nullable();
            $table->rawColumn('destination_order', 'numeric')->nullable();
            $table->text('destination_enabled')->nullable();
            $table->text('destination_description')->nullable();
            $table->timestampTz('insert_date', null)->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date', null)->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureAccessControlsSchema(): void
    {
        if (! Schema::hasTable('v_access_controls')) {
            Schema::create('v_access_controls', function (Blueprint $table) {
                $table->uuid('access_control_uuid')->primary();
                $table->text('access_control_name')->nullable()->index();
                $table->text('access_control_default')->nullable()->index();
                $table->text('access_control_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_access_control_nodes')) {
            Schema::create('v_access_control_nodes', function (Blueprint $table) {
                $table->uuid('access_control_node_uuid')->primary();
                $table->uuid('access_control_uuid')->nullable()->index();
                $table->text('node_type')->nullable();
                $table->text('node_cidr')->nullable();
                $table->text('node_description')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureEventGuardLogsSchema(): void
    {
        if (Schema::hasTable('v_event_guard_logs')) {
            return;
        }

        Schema::create('v_event_guard_logs', function (Blueprint $table) {
            $table->uuid('event_guard_log_uuid')->primary();
            $table->text('hostname')->nullable();
            $table->timestampTz('log_date', null)->nullable();
            $table->text('filter')->nullable();
            $table->text('ip_address')->nullable();
            $table->text('extension')->nullable();
            $table->text('user_agent')->nullable();
            $table->text('log_status')->nullable();
            $table->timestampTz('insert_date', null)->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date', null)->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureBasicQueuesSchema(): void
    {
        if (! Schema::hasTable('v_call_center_agents')) {
            Schema::create('v_call_center_agents', function (Blueprint $table) {
                $table->uuid('call_center_agent_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('user_uuid')->nullable()->index();
                $table->text('agent_name')->nullable()->index();
                $table->text('agent_type')->nullable();
                $table->decimal('agent_call_timeout', 20, 0)->nullable();
                $table->text('agent_id')->nullable()->index();
                $table->text('agent_password')->nullable();
                $table->text('agent_contact')->nullable();
                $table->text('agent_status')->nullable();
                $table->text('agent_logout')->nullable();
                $table->decimal('agent_max_no_answer', 20, 0)->nullable();
                $table->decimal('agent_wrap_up_time', 20, 0)->nullable();
                $table->decimal('agent_reject_delay_time', 20, 0)->nullable();
                $table->decimal('agent_busy_delay_time', 20, 0)->nullable();
                $table->text('agent_no_answer_delay_time')->nullable();
                $table->text('agent_record')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_call_center_queues')) {
            Schema::create('v_call_center_queues', function (Blueprint $table) {
                $table->uuid('call_center_queue_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('dialplan_uuid')->nullable()->index();
                $table->text('queue_name')->nullable()->index();
                $table->text('queue_extension')->nullable()->index();
                $table->text('queue_greeting')->nullable();
                $table->text('queue_strategy')->nullable();
                $table->text('queue_moh_sound')->nullable();
                $table->text('queue_record_template')->nullable();
                $table->text('queue_time_base_score')->nullable();
                $table->decimal('queue_time_base_score_sec', 20, 0)->nullable();
                $table->decimal('queue_max_wait_time', 20, 0)->nullable();
                $table->decimal('queue_max_wait_time_with_no_agent', 20, 0)->nullable();
                $table->decimal('queue_max_wait_time_with_no_agent_time_reached', 20, 0)->nullable();
                $table->text('queue_tier_rules_apply')->nullable();
                $table->decimal('queue_tier_rule_wait_second', 20, 0)->nullable();
                $table->text('queue_tier_rule_no_agent_no_wait')->nullable();
                $table->text('queue_timeout_action')->nullable();
                $table->decimal('queue_discard_abandoned_after', 20, 0)->nullable();
                $table->text('queue_abandoned_resume_allowed')->nullable();
                $table->text('queue_tier_rule_wait_multiply_level')->nullable();
                $table->text('queue_cid_prefix')->nullable();
                $table->text('queue_outbound_caller_id_name')->nullable();
                $table->text('queue_outbound_caller_id_number')->nullable();
                $table->text('queue_announce_position')->nullable();
                $table->text('queue_announce_sound')->nullable();
                $table->decimal('queue_announce_frequency', 20, 0)->nullable();
                $table->text('queue_cc_exit_keys')->nullable();
                $table->text('queue_email_address')->nullable()->index();
                $table->text('queue_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_call_center_tiers')) {
            Schema::create('v_call_center_tiers', function (Blueprint $table) {
                $table->uuid('call_center_tier_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('call_center_queue_uuid')->nullable()->index();
                $table->uuid('call_center_agent_uuid')->nullable()->index();
                $table->text('agent_name')->nullable()->index();
                $table->text('queue_name')->nullable();
                $table->decimal('tier_level', 20, 0)->nullable();
                $table->decimal('tier_position', 20, 0)->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureConferenceCentersSchema(): void
    {
        if (! Schema::hasTable('v_conference_centers')) {
            Schema::create('v_conference_centers', function (Blueprint $table) {
                $table->uuid('conference_center_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('dialplan_uuid')->nullable()->index();
                $table->text('conference_center_name')->nullable()->index();
                $table->text('conference_center_extension')->nullable()->index();
                $table->decimal('conference_center_pin_length', 20, 0)->nullable();
                $table->text('conference_center_greeting')->nullable()->index();
                $table->text('conference_center_description')->nullable()->index();
                $table->text('conference_center_enabled')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_rooms')) {
            Schema::create('v_conference_rooms', function (Blueprint $table) {
                $table->uuid('conference_room_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('conference_center_uuid')->nullable()->index();
                $table->text('conference_room_name')->nullable();
                $table->text('profile')->nullable();
                $table->text('record')->nullable();
                $table->text('moderator_pin')->nullable();
                $table->text('participant_pin')->nullable();
                $table->decimal('max_members', 20, 0)->nullable();
                $table->text('start_datetime')->nullable();
                $table->text('stop_datetime')->nullable();
                $table->text('wait_mod')->nullable();
                $table->text('moderator_endconf')->nullable();
                $table->text('announce_name')->nullable();
                $table->text('announce_count')->nullable();
                $table->text('announce_recording')->nullable();
                $table->text('sounds')->nullable();
                $table->text('mute')->nullable();
                $table->text('created')->nullable();
                $table->text('created_by')->nullable();
                $table->text('email_address')->nullable()->index();
                $table->text('account_code')->nullable()->index();
                $table->text('enabled')->nullable();
                $table->text('description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_room_users')) {
            Schema::create('v_conference_room_users', function (Blueprint $table) {
                $table->uuid('conference_room_user_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('conference_room_uuid')->nullable()->index();
                $table->uuid('user_uuid')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_sessions')) {
            Schema::create('v_conference_sessions', function (Blueprint $table) {
                $table->uuid('conference_session_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('meeting_uuid')->nullable()->index();
                $table->text('profile')->nullable();
                $table->text('recording')->nullable();
                $table->decimal('start_epoch', 20, 0)->nullable();
                $table->decimal('end_epoch', 20, 0)->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_session_details')) {
            Schema::create('v_conference_session_details', function (Blueprint $table) {
                $table->uuid('conference_session_detail_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('conference_session_uuid')->nullable()->index();
                $table->uuid('meeting_uuid')->nullable()->index();
                $table->text('username')->nullable();
                $table->text('caller_id_name')->nullable();
                $table->text('caller_id_number')->nullable();
                $table->uuid('uuid')->nullable();
                $table->text('moderator')->nullable();
                $table->text('network_addr')->nullable();
                $table->decimal('start_epoch', 20, 0)->nullable();
                $table->decimal('end_epoch', 20, 0)->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureConferencesSchema(): void
    {
        if (! Schema::hasTable('v_conference_controls')) {
            Schema::create('v_conference_controls', function (Blueprint $table) {
                $table->uuid('conference_control_uuid')->primary();
                $table->text('control_name')->nullable()->index();
                $table->text('control_enabled')->nullable();
                $table->text('control_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_control_details')) {
            Schema::create('v_conference_control_details', function (Blueprint $table) {
                $table->uuid('conference_control_detail_uuid')->primary();
                $table->uuid('conference_control_uuid')->nullable()->index();
                $table->text('control_digits')->nullable()->index();
                $table->text('control_action')->nullable()->index();
                $table->text('control_data')->nullable()->index();
                $table->text('control_enabled')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_profiles')) {
            Schema::create('v_conference_profiles', function (Blueprint $table) {
                $table->uuid('conference_profile_uuid')->primary();
                $table->text('profile_name')->nullable()->index();
                $table->text('profile_enabled')->nullable();
                $table->text('profile_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_profile_params')) {
            Schema::create('v_conference_profile_params', function (Blueprint $table) {
                $table->uuid('conference_profile_param_uuid')->primary();
                $table->uuid('conference_profile_uuid')->nullable()->index();
                $table->text('profile_param_name')->nullable();
                $table->text('profile_param_value')->nullable();
                $table->text('profile_param_enabled')->nullable();
                $table->text('profile_param_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conferences')) {
            Schema::create('v_conferences', function (Blueprint $table) {
                $table->uuid('conference_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('dialplan_uuid')->nullable()->index();
                $table->text('conference_name')->nullable()->index();
                $table->text('conference_extension')->nullable()->index();
                $table->text('conference_pin_number')->nullable()->index();
                $table->text('conference_profile')->nullable();
                $table->text('conference_email_address')->nullable()->index();
                $table->text('conference_account_code')->nullable();
                $table->text('conference_flags')->nullable();
                $table->decimal('conference_order', 20, 0)->nullable();
                $table->text('conference_description')->nullable()->index();
                $table->text('conference_enabled')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_conference_users')) {
            Schema::create('v_conference_users', function (Blueprint $table) {
                $table->uuid('conference_user_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('conference_uuid')->nullable()->index();
                $table->uuid('user_uuid')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureNumberTranslationsSchema(): void
    {
        if (! Schema::hasTable('v_number_translations')) {
            Schema::create('v_number_translations', function (Blueprint $table) {
                $table->uuid('number_translation_uuid')->primary();
                $table->text('number_translation_name')->nullable()->index();
                $table->text('number_translation_enabled')->nullable();
                $table->text('number_translation_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_number_translation_details')) {
            Schema::create('v_number_translation_details', function (Blueprint $table) {
                $table->uuid('number_translation_detail_uuid')->primary();
                $table->uuid('number_translation_uuid')->nullable()->index();
                $table->text('number_translation_detail_regex')->nullable();
                $table->text('number_translation_detail_replace')->nullable();
                $table->text('number_translation_detail_order')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensurePinNumbersSchema(): void
    {
        if (! Schema::hasTable('v_pin_numbers')) {
            Schema::create('v_pin_numbers', function (Blueprint $table) {
                $table->uuid('pin_number_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('pin_number')->nullable()->index();
                $table->text('accountcode')->nullable()->index();
                $table->text('enabled')->nullable();
                $table->text('description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureDevicesSchema(): void
    {
        if (! Schema::hasTable('v_devices')) {
            Schema::create('v_devices', function (Blueprint $table) {
                $table->uuid('device_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('device_profile_uuid')->nullable()->index();
                $table->text('device_address')->nullable()->index();
                $table->text('device_label')->nullable()->index();
                $table->text('device_vendor')->nullable()->index();
                $table->text('device_location')->nullable()->index();
                $table->text('device_model')->nullable();
                $table->text('device_firmware_version')->nullable();
                $table->text('device_enabled')->nullable();
                $table->timestampTz('device_enabled_date')->nullable();
                $table->text('device_template')->nullable()->index();
                $table->uuid('device_user_uuid')->nullable()->index();
                $table->text('device_username')->nullable();
                $table->text('device_password')->nullable();
                $table->uuid('device_uuid_alternate')->nullable()->index();
                $table->text('device_description')->nullable()->index();
                $table->timestampTz('device_provisioned_date')->nullable();
                $table->text('device_provisioned_method')->nullable()->index();
                $table->text('device_provisioned_ip')->nullable()->index();
                $table->text('device_provisioned_agent')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_lines')) {
            Schema::create('v_device_lines', function (Blueprint $table) {
                $table->uuid('device_line_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('device_uuid')->nullable()->index();
                $table->text('line_number')->nullable();
                $table->text('server_address')->nullable();
                $table->text('server_address_primary')->nullable();
                $table->text('server_address_secondary')->nullable();
                $table->text('outbound_proxy_primary')->nullable();
                $table->text('outbound_proxy_secondary')->nullable();
                $table->text('label')->nullable();
                $table->text('display_name')->nullable();
                $table->text('user_id')->nullable();
                $table->text('auth_id')->nullable();
                $table->text('password')->nullable();
                $table->decimal('sip_port', 20, 0)->nullable();
                $table->text('sip_transport')->nullable();
                $table->decimal('register_expires', 20, 0)->nullable();
                $table->text('shared_line')->nullable();
                $table->text('enabled')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_settings')) {
            Schema::create('v_device_settings', function (Blueprint $table) {
                $table->uuid('device_setting_uuid')->primary();
                $table->uuid('device_uuid')->nullable()->index();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('device_setting_category')->nullable();
                $table->text('device_setting_subcategory')->nullable();
                $table->text('device_setting_name')->nullable();
                $table->text('device_setting_value')->nullable();
                $table->text('device_setting_enabled')->nullable();
                $table->text('device_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_keys')) {
            Schema::create('v_device_keys', function (Blueprint $table) {
                $table->uuid('device_key_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('device_uuid')->nullable()->index();
                $table->decimal('device_key_id', 20, 0)->nullable();
                $table->text('device_key_category')->nullable();
                $table->text('device_key_vendor')->nullable();
                $table->text('device_key_type')->nullable();
                $table->text('device_key_subtype')->nullable();
                $table->decimal('device_key_line', 20, 0)->nullable();
                $table->text('device_key_value')->nullable();
                $table->text('device_key_extension')->nullable();
                $table->text('device_key_protected')->nullable();
                $table->text('device_key_label')->nullable();
                $table->text('device_key_icon')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_profiles')) {
            Schema::create('v_device_profiles', function (Blueprint $table) {
                $table->uuid('device_profile_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('device_profile_name')->nullable()->index();
                $table->text('device_profile_enabled')->nullable();
                $table->text('device_profile_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_profile_keys')) {
            Schema::create('v_device_profile_keys', function (Blueprint $table) {
                $table->uuid('device_profile_key_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('device_profile_uuid')->nullable()->index();
                $table->decimal('profile_key_id', 20, 0)->nullable();
                $table->text('profile_key_category')->nullable();
                $table->text('profile_key_vendor')->nullable();
                $table->text('profile_key_type')->nullable();
                $table->text('profile_key_subtype')->nullable();
                $table->decimal('profile_key_line', 20, 0)->nullable();
                $table->text('profile_key_value')->nullable();
                $table->text('profile_key_extension')->nullable();
                $table->text('profile_key_protected')->nullable();
                $table->text('profile_key_label')->nullable();
                $table->text('profile_key_icon')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_profile_settings')) {
            Schema::create('v_device_profile_settings', function (Blueprint $table) {
                $table->uuid('device_profile_setting_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('device_profile_uuid')->nullable()->index();
                $table->text('profile_setting_name')->nullable();
                $table->text('profile_setting_value')->nullable();
                $table->text('profile_setting_enabled')->nullable();
                $table->text('profile_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_vendors')) {
            Schema::create('v_device_vendors', function (Blueprint $table) {
                $table->uuid('device_vendor_uuid')->primary();
                $table->text('name')->nullable();
                $table->text('enabled')->nullable();
                $table->text('description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_vendor_functions')) {
            Schema::create('v_device_vendor_functions', function (Blueprint $table) {
                $table->uuid('device_vendor_function_uuid')->primary();
                $table->uuid('device_vendor_uuid')->nullable()->index();
                $table->text('type')->nullable()->index();
                $table->text('subtype')->nullable();
                $table->text('value')->nullable()->index();
                $table->text('enabled')->nullable()->index();
                $table->text('description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_device_vendor_function_groups')) {
            Schema::create('v_device_vendor_function_groups', function (Blueprint $table) {
                $table->uuid('device_vendor_function_group_uuid')->primary();
                $table->uuid('device_vendor_function_uuid')->nullable()->index();
                $table->uuid('device_vendor_uuid')->nullable()->index();
                $table->text('group_name')->nullable();
                $table->uuid('group_uuid')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }
    }

    // Shared by Speed Dial, legacy user and provisioning pages, and FreeSWITCH lookups.
    public function ensureContactDirectorySchema(): void
    {
        if (! Schema::hasTable('v_contacts')) {
            Schema::create('v_contacts', function (Blueprint $table) {
                $table->uuid('contact_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('contact_parent_uuid')->nullable()->index();
                $table->text('contact_type')->nullable()->index();
                $table->text('contact_organization')->nullable()->index();
                $table->text('contact_name_prefix')->nullable();
                $table->text('contact_name_given')->nullable()->index();
                $table->text('contact_name_middle')->nullable();
                $table->text('contact_name_family')->nullable()->index();
                $table->text('contact_name_suffix')->nullable();
                $table->text('contact_nickname')->nullable()->index();
                $table->text('contact_title')->nullable()->index();
                $table->text('contact_role')->nullable()->index();
                $table->text('contact_category')->nullable()->index();
                $table->text('contact_url')->nullable()->index();
                $table->text('contact_time_zone')->nullable()->index();
                $table->text('contact_note')->nullable()->index();
                $table->text('last_mod_date')->nullable();
                $table->text('last_mod_user')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_contact_phones')) {
            Schema::create('v_contact_phones', function (Blueprint $table) {
                $table->uuid('contact_phone_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('contact_uuid')->nullable()->index();
                $table->text('phone_label')->nullable();
                $table->rawColumn('phone_type_voice', 'numeric')->nullable();
                $table->rawColumn('phone_type_fax', 'numeric')->nullable();
                $table->rawColumn('phone_type_video', 'numeric')->nullable();
                $table->rawColumn('phone_type_text', 'numeric')->nullable();
                $table->text('phone_speed_dial')->nullable();
                $table->rawColumn('phone_country_code', 'numeric')->nullable();
                $table->text('phone_number')->nullable();
                $table->text('phone_extension')->nullable();
                $table->rawColumn('phone_primary', 'numeric')->nullable();
                $table->text('phone_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_contact_users')) {
            Schema::create('v_contact_users', function (Blueprint $table) {
                $table->uuid('contact_user_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('contact_uuid')->nullable()->index();
                $table->uuid('user_uuid')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_contact_groups')) {
            Schema::create('v_contact_groups', function (Blueprint $table) {
                $table->uuid('contact_group_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('contact_uuid')->nullable()->index();
                $table->uuid('group_uuid')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_contact_emails')) {
            Schema::create('v_contact_emails', function (Blueprint $table) {
                $table->uuid('contact_email_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('contact_uuid')->nullable()->index();
                $table->text('email_label')->nullable();
                $table->rawColumn('email_primary', 'numeric')->nullable();
                $table->text('email_address')->nullable();
                $table->text('email_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_contact_settings')) {
            Schema::create('v_contact_settings', function (Blueprint $table) {
                $table->uuid('contact_setting_uuid')->primary();
                $table->uuid('contact_uuid')->nullable()->index();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('contact_setting_category')->nullable();
                $table->text('contact_setting_subcategory')->nullable();
                $table->text('contact_setting_name')->nullable();
                $table->text('contact_setting_value')->nullable();
                $table->rawColumn('contact_setting_order', 'numeric')->nullable();
                $table->text('contact_setting_enabled')->nullable();
                $table->text('contact_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureGatewaysSchema(): void
    {
        if (! Schema::hasTable('v_gateways')) {
            Schema::create('v_gateways', function (Blueprint $table) {
                $table->uuid('gateway_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('gateway')->nullable()->index();
                $table->text('username')->nullable()->index();
                $table->text('password')->nullable();
                $table->text('distinct_to')->nullable();
                $table->text('auth_username')->nullable()->index();
                $table->text('realm')->nullable();
                $table->text('from_user')->nullable()->index();
                $table->text('from_domain')->nullable()->index();
                $table->text('proxy')->nullable()->index();
                $table->text('register_proxy')->nullable()->index();
                $table->text('outbound_proxy')->nullable()->index();
                $table->rawColumn('expire_seconds', 'numeric')->nullable();
                $table->text('register')->nullable();
                $table->text('register_transport')->nullable();
                $table->text('contact_params')->nullable();
                $table->rawColumn('retry_seconds', 'numeric')->nullable();
                $table->text('extension')->nullable();
                $table->text('ping')->nullable();
                $table->text('ping_min')->nullable();
                $table->text('ping_max')->nullable();
                $table->text('contact_in_ping')->nullable();
                $table->text('caller_id_in_from')->nullable();
                $table->text('supress_cng')->nullable();
                $table->text('sip_cid_type')->nullable();
                $table->text('codec_prefs')->nullable();
                $table->rawColumn('channels', 'numeric')->nullable();
                $table->text('extension_in_contact')->nullable();
                $table->text('context')->nullable();
                $table->text('profile')->nullable();
                $table->text('hostname')->nullable();
                $table->text('enabled')->nullable();
                $table->text('description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureSipProfilesSchema(): void
    {
        if (! Schema::hasTable('v_sofia_global_settings')) {
            Schema::create('v_sofia_global_settings', function (Blueprint $table) {
                $table->uuid('sofia_global_setting_uuid')->primary();
                $table->text('global_setting_name')->nullable();
                $table->text('global_setting_value')->nullable();
                $table->boolean('global_setting_enabled')->nullable();
                $table->text('global_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_sip_profiles')) {
            Schema::create('v_sip_profiles', function (Blueprint $table) {
                $table->uuid('sip_profile_uuid')->primary();
                $table->text('sip_profile_name')->nullable()->index();
                $table->text('sip_profile_hostname')->nullable()->index();
                $table->text('sip_profile_enabled')->nullable();
                $table->text('sip_profile_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_sip_profile_domains')) {
            Schema::create('v_sip_profile_domains', function (Blueprint $table) {
                $table->uuid('sip_profile_domain_uuid')->primary();
                $table->uuid('sip_profile_uuid')->nullable()->index();
                $table->text('sip_profile_domain_name')->nullable();
                $table->text('sip_profile_domain_alias')->nullable();
                $table->text('sip_profile_domain_parse')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_sip_profile_settings')) {
            Schema::create('v_sip_profile_settings', function (Blueprint $table) {
                $table->uuid('sip_profile_setting_uuid')->primary();
                $table->uuid('sip_profile_uuid')->nullable()->index();
                $table->text('sip_profile_setting_name')->nullable();
                $table->text('sip_profile_setting_value')->nullable();
                $table->text('sip_profile_setting_enabled')->nullable();
                $table->text('sip_profile_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureSwitchVariablesSchema(): void
    {
        if (Schema::hasTable('v_vars')) {
            return;
        }

        Schema::create('v_vars', function (Blueprint $table) {
            $table->uuid('var_uuid')->primary();
            $table->text('var_category')->nullable()->index();
            $table->text('var_name')->nullable()->index();
            $table->text('var_value')->nullable()->index();
            $table->text('var_command')->nullable();
            $table->text('var_hostname')->nullable()->index();
            $table->text('var_enabled')->nullable();
            $table->rawColumn('var_order', 'numeric')->nullable();
            $table->text('var_description')->nullable()->index();
            $this->addAuditColumns($table);
        });
    }

    public function ensureCallDetailRecordsSchema(): void
    {
        if (Schema::hasTable('v_xml_cdr')) {
            return;
        }

        Schema::create('v_xml_cdr', function (Blueprint $table) {
            $table->uuid('xml_cdr_uuid')->primary();
            $table->uuid('domain_uuid')->nullable()->index();
            $table->uuid('extension_uuid')->nullable();
            $table->text('sip_call_id')->nullable();
            $table->text('domain_name')->nullable();
            $table->text('accountcode')->nullable();
            $table->text('direction')->nullable()->index();
            $table->text('default_language')->nullable();
            $table->text('context')->nullable()->index();
            $table->text('caller_id_name')->nullable()->index();
            $table->text('caller_id_number')->nullable()->index();
            $table->text('caller_destination')->nullable()->index();
            $table->text('source_number')->nullable()->index();
            $table->text('destination_number')->nullable()->index();
            $table->rawColumn('start_epoch', 'numeric')->nullable();
            $table->timestampTz('start_stamp')->nullable();
            $table->timestampTz('answer_stamp')->nullable();
            $table->rawColumn('answer_epoch', 'numeric')->nullable();
            $table->rawColumn('end_epoch', 'numeric')->nullable();
            $table->timestampTz('end_stamp')->nullable();
            $table->rawColumn('duration', 'numeric')->nullable();
            $table->rawColumn('mduration', 'numeric')->nullable();
            $table->rawColumn('billsec', 'numeric')->nullable();
            $table->rawColumn('billmsec', 'numeric')->nullable();
            $table->text('bridge_uuid')->nullable();
            $table->text('read_codec')->nullable();
            $table->text('read_rate')->nullable();
            $table->text('write_codec')->nullable();
            $table->text('write_rate')->nullable();
            $table->text('remote_media_ip')->nullable();
            $table->text('network_addr')->nullable()->index();
            $table->text('record_path')->nullable();
            $table->text('record_name')->nullable();
            $table->rawColumn('record_length', 'numeric')->nullable();
            $table->char('leg', 1)->nullable();
            $table->uuid('originating_leg_uuid')->nullable();
            $table->rawColumn('pdd_ms', 'numeric')->nullable();
            $table->rawColumn('rtp_audio_in_mos', 'numeric')->nullable();
            $table->text('last_app')->nullable();
            $table->text('last_arg')->nullable();
            $table->boolean('voicemail_message')->nullable();
            $table->boolean('missed_call')->nullable();
            $table->uuid('call_center_queue_uuid')->nullable();
            $table->text('cc_side')->nullable();
            $table->uuid('cc_member_uuid')->nullable();
            $table->rawColumn('cc_queue_joined_epoch', 'numeric')->nullable();
            $table->text('cc_queue')->nullable();
            $table->uuid('cc_member_session_uuid')->nullable();
            $table->uuid('cc_agent_uuid')->nullable();
            $table->text('cc_agent')->nullable();
            $table->text('cc_agent_type')->nullable();
            $table->text('cc_agent_bridged')->nullable();
            $table->rawColumn('cc_queue_answered_epoch', 'numeric')->nullable();
            $table->rawColumn('cc_queue_terminated_epoch', 'numeric')->nullable();
            $table->rawColumn('cc_queue_canceled_epoch', 'numeric')->nullable();
            $table->text('cc_cancel_reason')->nullable();
            $table->text('cc_cause')->nullable();
            $table->rawColumn('waitsec', 'numeric')->nullable();
            $table->text('conference_name')->nullable();
            $table->uuid('conference_uuid')->nullable();
            $table->text('conference_member_id')->nullable();
            $table->text('digits_dialed')->nullable();
            $table->text('pin_number')->nullable();
            $table->text('status')->nullable();
            $table->text('hangup_cause')->nullable();
            $table->rawColumn('hangup_cause_q850', 'numeric')->nullable();
            $table->text('sip_hangup_disposition')->nullable();
            $table->jsonb('call_flow')->nullable();
            $table->json('cdr_diagnostics')->nullable();
            $table->text('xml')->nullable();
            $table->jsonb('json')->nullable();
            $this->addAuditColumns($table);
        });
    }

    public function ensureRecordingsSchema(): void
    {
        if (! Schema::hasTable('v_recordings')) {
            Schema::create('v_recordings', function (Blueprint $table) {
                $table->uuid('recording_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('recording_filename')->nullable()->index();
                $table->text('recording_name')->nullable()->index();
                $table->text('recording_description')->nullable()->index();
                $table->text('recording_base64')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureStreamsSchema(): void
    {
        if (! Schema::hasTable('v_streams')) {
            Schema::create('v_streams', function (Blueprint $table) {
                $table->uuid('stream_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('stream_name')->nullable()->index();
                $table->text('stream_location')->nullable()->index();
                $table->text('stream_enabled')->nullable();
                $table->text('stream_description')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureVoicemailsSchema(): void
    {
        if (! Schema::hasTable('v_voicemails')) {
            Schema::create('v_voicemails', function (Blueprint $table) {
                $table->uuid('voicemail_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('voicemail_id')->nullable()->index();
                $table->text('voicemail_password')->nullable();
                $table->decimal('greeting_id', 20, 0)->nullable();
                $table->decimal('voicemail_alternate_greet_id', 20, 0)->nullable();
                $table->text('voicemail_recording_instructions')->nullable();
                $table->text('voicemail_recording_options')->nullable();
                $table->text('voicemail_mail_to')->nullable()->index();
                $table->text('voicemail_sms_to')->nullable();
                $table->text('voicemail_transcription_enabled')->nullable();
                $table->text('voicemail_attach_file')->nullable();
                $table->text('voicemail_file')->nullable();
                $table->text('voicemail_local_after_email')->nullable()->index();
                $table->text('voicemail_enabled')->nullable();
                $table->text('voicemail_description')->nullable()->index();
                $table->text('voicemail_name_base64')->nullable();
                $table->text('voicemail_tutorial')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_voicemail_messages')) {
            Schema::create('v_voicemail_messages', function (Blueprint $table) {
                $table->uuid('voicemail_message_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('voicemail_uuid')->nullable()->index();
                $table->decimal('created_epoch', 20, 0)->nullable();
                $table->decimal('read_epoch', 20, 0)->nullable();
                $table->text('caller_id_name')->nullable();
                $table->text('caller_id_number')->nullable();
                $table->decimal('message_length', 20, 0)->nullable();
                $table->text('message_status')->nullable();
                $table->text('message_priority')->nullable();
                $table->text('message_intro_base64')->nullable();
                $table->text('message_base64')->nullable();
                $table->text('message_transcription')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_voicemail_destinations')) {
            Schema::create('v_voicemail_destinations', function (Blueprint $table) {
                $table->uuid('voicemail_destination_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('voicemail_uuid')->nullable()->index();
                $table->uuid('voicemail_uuid_copy')->nullable()->index();
                $this->addAuditColumns($table);
            });
        }

        if (! Schema::hasTable('v_voicemail_options')) {
            Schema::create('v_voicemail_options', function (Blueprint $table) {
                $table->uuid('voicemail_option_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('voicemail_uuid')->nullable()->index();
                $table->text('voicemail_option_digits')->nullable();
                $table->text('voicemail_option_action')->nullable();
                $table->text('voicemail_option_param')->nullable();
                $table->decimal('voicemail_option_order', 20, 0)->nullable();
                $table->text('voicemail_option_description')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    public function ensureVoicemailGreetingsSchema(): void
    {
        if (! Schema::hasTable('v_voicemail_greetings')) {
            Schema::create('v_voicemail_greetings', function (Blueprint $table) {
                $table->uuid('voicemail_greeting_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('voicemail_id')->nullable();
                $table->decimal('greeting_id', 20, 0)->nullable();
                $table->text('greeting_name')->nullable();
                $table->text('greeting_filename')->nullable();
                $table->text('greeting_description')->nullable();
                $table->text('greeting_base64')->nullable();
                $this->addAuditColumns($table);
            });
        }
    }

    private function addAuditColumns(Blueprint $table): void
    {
        $table->timestampTz('insert_date')->nullable();
        $table->uuid('insert_user')->nullable();
        $table->timestampTz('update_date')->nullable();
        $table->uuid('update_user')->nullable();
    }

    public function ensureBridgesSchema(): void
    {
        if (Schema::hasTable('v_bridges')) {
            return;
        }

        Schema::create('v_bridges', function (Blueprint $table) {
            $table->uuid('bridge_uuid')->primary();
            $table->uuid('domain_uuid')->nullable()->index();
            $table->text('bridge_name')->nullable()->index();
            $table->text('bridge_destination')->nullable();
            $table->text('bridge_enabled')->nullable();
            $table->text('bridge_description')->nullable();
            $table->timestampTz('insert_date')->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date')->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureCallBlockSchema(): void
    {
        if (Schema::hasTable('v_call_block')) {
            return;
        }

        Schema::create('v_call_block', function (Blueprint $table) {
            $table->uuid('call_block_uuid')->primary();
            $table->uuid('domain_uuid')->nullable()->index();
            $table->text('call_block_direction')->nullable();
            $table->uuid('extension_uuid')->nullable()->index();
            $table->text('call_block_name')->nullable()->index();
            $table->decimal('call_block_country_code', 20, 0)->nullable();
            $table->text('call_block_number')->nullable()->index();
            $table->decimal('call_block_count', 20, 0)->nullable();
            $table->text('call_block_action')->nullable();
            $table->text('call_block_app')->nullable();
            $table->text('call_block_data')->nullable();
            $table->text('date_added')->nullable();
            $table->text('call_block_enabled')->nullable();
            $table->text('call_block_description')->nullable();
            $table->timestampTz('insert_date')->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date')->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureCallFlowsSchema(): void
    {
        if (Schema::hasTable('v_call_flows')) {
            return;
        }

        Schema::create('v_call_flows', function (Blueprint $table) {
            $table->uuid('call_flow_uuid')->primary();
            $table->uuid('domain_uuid')->nullable()->index();
            $table->uuid('dialplan_uuid')->nullable()->index();
            $table->text('call_flow_name')->nullable()->index();
            $table->text('call_flow_extension')->nullable()->index();
            $table->text('call_flow_feature_code')->nullable()->index();
            $table->text('call_flow_context')->nullable()->index();
            $table->text('call_flow_status')->nullable();
            $table->text('call_flow_pin_number')->nullable()->index();
            $table->text('call_flow_label')->nullable()->index();
            $table->text('call_flow_sound')->nullable();
            $table->text('call_flow_app')->nullable();
            $table->text('call_flow_data')->nullable();
            $table->text('call_flow_alternate_label')->nullable()->index();
            $table->text('call_flow_alternate_sound')->nullable();
            $table->text('call_flow_alternate_app')->nullable();
            $table->text('call_flow_alternate_data')->nullable();
            $table->text('call_flow_enabled')->nullable()->index();
            $table->text('call_flow_description')->nullable()->index();
            $table->timestampTz('insert_date')->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date')->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureCnamSchema(): void
    {
        if (Schema::hasTable('v_cnam')) {
            return;
        }

        Schema::create('v_cnam', function (Blueprint $table) {
            $table->uuid('cnam_uuid')->primary();
            $table->text('phone_number')->nullable();
            $table->text('cnam')->nullable();
            $table->timestampTz('date')->nullable();
        });
    }

    public function ensureFaxSchema(): void
    {
        if (! Schema::hasTable('v_fax')) {
            Schema::create('v_fax', function (Blueprint $table) {
                $table->uuid('fax_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('dialplan_uuid')->nullable()->index();
                $table->text('v_id')->nullable();
                $table->text('fax_extension')->nullable()->index();
                $table->text('fax_destination_number')->nullable()->index();
                $table->text('fax_prefix')->nullable();
                $table->text('fax_name')->nullable()->index();
                $table->text('fax_email')->nullable()->index();
                $table->text('fax_email_connection_type')->nullable();
                $table->text('fax_email_connection_host')->nullable();
                $table->text('fax_email_connection_port')->nullable();
                $table->text('fax_email_connection_security')->nullable();
                $table->text('fax_email_connection_validate')->nullable();
                $table->text('fax_email_connection_username')->nullable();
                $table->text('fax_email_connection_password')->nullable();
                $table->text('fax_email_connection_mailbox')->nullable();
                $table->text('fax_email_inbound_subject_tag')->nullable();
                $table->text('fax_email_outbound_subject_tag')->nullable();
                $table->text('fax_email_outbound_authorized_senders')->nullable();
                $table->text('fax_pin_number')->nullable();
                $table->text('fax_caller_id_name')->nullable()->index();
                $table->text('fax_caller_id_number')->nullable()->index();
                $table->text('fax_toll_allow')->nullable();
                $table->text('fax_user_list')->nullable();
                $table->text('fax_forward_number')->nullable()->index();
                $table->decimal('fax_send_channels', 20, 0)->nullable();
                $table->text('fax_description')->nullable()->index();
                $table->text('accountcode')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }

        if (! Schema::hasTable('v_fax_files')) {
            Schema::create('v_fax_files', function (Blueprint $table) {
                $table->uuid('fax_file_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('fax_uuid')->nullable();
                $table->text('fax_mode')->nullable();
                $table->text('fax_destination')->nullable();
                $table->text('fax_file_type')->nullable();
                $table->text('fax_file_path')->nullable();
                $table->text('fax_caller_id_name')->nullable();
                $table->text('fax_caller_id_number')->nullable();
                $table->timestampTz('fax_date')->nullable();
                $table->decimal('fax_epoch', 20, 0)->nullable();
                $table->text('fax_base64')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }

        if (! Schema::hasTable('v_fax_logs')) {
            Schema::create('v_fax_logs', function (Blueprint $table) {
                $table->uuid('fax_log_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('fax_uuid')->nullable()->index();
                $table->text('fax_success')->nullable();
                $table->decimal('fax_result_code', 20, 0)->nullable();
                $table->text('fax_result_text')->nullable();
                $table->text('fax_file')->nullable();
                $table->text('fax_ecm_used')->nullable();
                $table->text('fax_local_station_id')->nullable();
                $table->decimal('fax_document_transferred_pages', 20, 0)->nullable();
                $table->decimal('fax_document_total_pages', 20, 0)->nullable();
                $table->text('fax_image_resolution')->nullable();
                $table->decimal('fax_image_size', 20, 0)->nullable();
                $table->decimal('fax_bad_rows', 20, 0)->nullable();
                $table->decimal('fax_transfer_rate', 20, 0)->nullable();
                $table->decimal('fax_retry_attempts', 20, 0)->nullable();
                $table->decimal('fax_retry_limit', 20, 0)->nullable();
                $table->decimal('fax_retry_sleep', 20, 0)->nullable();
                $table->text('fax_uri')->nullable();
                $table->decimal('fax_duration', 20, 0)->nullable();
                $table->timestampTz('fax_date')->nullable();
                $table->decimal('fax_epoch', 20, 0)->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }
    }

    public function ensureModulesSchema(): void
    {
        if (Schema::hasTable('v_modules')) {
            return;
        }

        Schema::create('v_modules', function (Blueprint $table) {
            $table->uuid('module_uuid')->primary();
            $table->text('module_label')->nullable();
            $table->text('module_name')->nullable();
            $table->text('module_category')->nullable();
            $table->decimal('module_order', 20, 0)->nullable();
            $table->text('module_enabled')->nullable();
            $table->text('module_default_enabled')->nullable();
            $table->text('module_description')->nullable();
            $table->timestampTz('insert_date')->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date')->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureMusicOnHoldSchema(): void
    {
        if (Schema::hasTable('v_music_on_hold')) {
            return;
        }

        Schema::create('v_music_on_hold', function (Blueprint $table) {
            $table->uuid('music_on_hold_uuid')->primary();
            $table->uuid('domain_uuid')->nullable()->index();
            $table->text('music_on_hold_name')->nullable();
            $table->text('music_on_hold_path')->nullable();
            $table->decimal('music_on_hold_rate', 20, 0)->nullable();
            $table->text('music_on_hold_shuffle')->nullable();
            $table->decimal('music_on_hold_channels', 20, 0)->nullable();
            $table->decimal('music_on_hold_interval', 20, 0)->nullable();
            $table->text('music_on_hold_timer_name')->nullable();
            $table->text('music_on_hold_chime_list')->nullable();
            $table->decimal('music_on_hold_chime_freq', 20, 0)->nullable();
            $table->decimal('music_on_hold_chime_max', 20, 0)->nullable();
            $table->timestampTz('insert_date')->nullable();
            $table->uuid('insert_user')->nullable();
            $table->timestampTz('update_date')->nullable();
            $table->uuid('update_user')->nullable();
        });
    }

    public function ensureEmailTemplatesSchema(): void
    {
        if (Schema::hasTable('email_templates')) {
            if (! Schema::hasColumn('email_templates', 'template_layout')) {
                Schema::table('email_templates', function (Blueprint $table) {
                    $table->string('template_layout', 20)->default('standard');
                });
            }

            return;
        }

        Schema::create('email_templates', function (Blueprint $table) {
            $table->uuid('email_template_uuid')
                ->primary()
                ->default(DB::raw('uuid_generate_v4()'));
            $table->uuid('domain_uuid')->nullable()->index();
            $table->uuid('base_template_uuid')->nullable()->index();
            $table->string('base_version', 50)->nullable();
            $table->string('template_key');
            $table->string('template_type', 20)->default('custom');
            $table->string('template_language', 20)->default('en-us');
            $table->string('template_category');
            $table->string('template_subcategory');
            $table->string('template_layout', 20)->default('standard');
            $table->string('version', 50)->nullable();
            $table->text('template_subject');
            $table->text('template_html');
            $table->text('template_text')->nullable();
            $table->boolean('template_enabled')->default(true);
            $table->text('template_description')->nullable();
            $table->string('checksum', 64)->nullable()->index();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestampsTz();

            $table->index(
                ['template_key', 'template_language', 'template_type'],
                'email_templates_lookup_index'
            );
            $table->unique(
                ['template_type', 'domain_uuid', 'template_key', 'template_language'],
                'email_templates_scope_unique'
            );
        });
    }

    private function ensureMenuSchema(): void
    {
        if (! Schema::hasTable('v_menus')) {
            Schema::create('v_menus', function (Blueprint $table) {
                $table->uuid('menu_uuid')->primary();
                $table->text('menu_name')->nullable()->index();
                $table->text('menu_language')->nullable();
                $table->text('menu_description')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }

        if (! Schema::hasTable('v_menu_items')) {
            Schema::create('v_menu_items', function (Blueprint $table) {
                $table->uuid('menu_item_uuid')->primary();
                $table->uuid('menu_uuid')->nullable()->index();
                $table->uuid('menu_item_parent_uuid')->nullable()->index();
                $table->uuid('uuid')->nullable()->index();
                $table->text('menu_item_title')->nullable()->index();
                $table->text('menu_item_link')->nullable();
                $table->text('menu_item_icon')->nullable();
                $table->text('menu_item_category')->nullable();
                $table->text('menu_item_protected')->nullable();
                $table->decimal('menu_item_order', 20, 0)->nullable();
                $table->text('menu_item_description')->nullable();
                $table->text('menu_item_add_user')->nullable();
                $table->text('menu_item_add_date')->nullable();
                $table->text('menu_item_mod_user')->nullable();
                $table->text('menu_item_mod_date')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();

                $table->index(['menu_uuid', 'menu_item_parent_uuid']);
            });
        }

        if (! Schema::hasTable('v_menu_item_groups')) {
            Schema::create('v_menu_item_groups', function (Blueprint $table) {
                $table->uuid('menu_item_group_uuid')->primary();
                $table->uuid('menu_uuid')->nullable()->index();
                $table->uuid('menu_item_uuid')->nullable()->index();
                $table->text('group_name')->nullable();
                $table->uuid('group_uuid')->nullable()->index();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();

                $table->index(['menu_item_uuid', 'group_uuid']);
            });
        }

        if (! Schema::hasTable('v_menu_languages')) {
            Schema::create('v_menu_languages', function (Blueprint $table) {
                $table->uuid('menu_language_uuid')->primary();
                $table->uuid('menu_uuid')->nullable()->index();
                $table->uuid('menu_item_uuid')->nullable()->index();
                $table->text('menu_language')->nullable()->index();
                $table->text('menu_item_title')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();

                $table->index(
                    ['menu_uuid', 'menu_language', 'menu_item_uuid'],
                    'v_menu_languages_lookup_index'
                );
            });
        }
    }

    private function ensureExtensionsSchema(): void
    {
        $this->ensureNaturalSortFunction();

        if (!Schema::hasTable('v_extensions')) {
            Schema::create('v_extensions', function (Blueprint $table) {
                $table->uuid('extension_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('extension')->nullable()->index();
                $table->text('number_alias')->nullable();
                $table->text('password')->nullable();
                $table->text('accountcode')->nullable();
                $table->text('effective_caller_id_name')->nullable();
                $table->text('effective_caller_id_number')->nullable();
                $table->text('outbound_caller_id_name')->nullable();
                $table->text('outbound_caller_id_number')->nullable();
                $table->text('emergency_caller_id_name')->nullable();
                $table->text('emergency_caller_id_number')->nullable();
                $table->text('directory_first_name')->nullable();
                $table->text('directory_last_name')->nullable();
                $table->text('directory_visible')->nullable();
                $table->text('directory_exten_visible')->nullable();
                $table->text('max_registrations')->nullable();
                $table->text('limit_max')->nullable();
                $table->text('limit_destination')->nullable();
                $table->text('missed_call_app')->nullable();
                $table->text('missed_call_data')->nullable();
                $table->text('user_context')->nullable()->index();
                $table->text('toll_allow')->nullable();
                $table->decimal('call_timeout', 20, 0)->nullable();
                $table->text('call_group')->nullable()->index();
                $table->text('call_screen_enabled')->nullable();
                $table->text('user_record')->nullable();
                $table->text('hold_music')->nullable();
                $table->text('auth_acl')->nullable();
                $table->text('cidr')->nullable();
                $table->text('sip_force_contact')->nullable();
                $table->text('nibble_account')->nullable();
                $table->decimal('sip_force_expires', 20, 0)->nullable();
                $table->text('mwi_account')->nullable();
                $table->text('sip_bypass_media')->nullable();
                $table->decimal('unique_id', 20, 0)->nullable();
                $table->text('dial_string')->nullable();
                $table->text('dial_user')->nullable();
                $table->text('dial_domain')->nullable();
                $table->text('do_not_disturb')->nullable();
                $table->text('forward_all_destination')->nullable();
                $table->text('forward_all_enabled')->nullable();
                $table->text('forward_busy_destination')->nullable();
                $table->text('forward_busy_enabled')->nullable();
                $table->text('forward_no_answer_destination')->nullable();
                $table->text('forward_no_answer_enabled')->nullable();
                $table->text('forward_user_not_registered_destination')->nullable();
                $table->text('forward_user_not_registered_enabled')->nullable();
                $table->uuid('follow_me_uuid')->nullable();
                $table->text('follow_me_enabled')->nullable();
                $table->text('follow_me_destinations')->nullable();
                $table->text('extension_type')->nullable();
                $table->text('enabled')->nullable();
                $table->text('description')->nullable()->index();
                $table->text('absolute_codec_string')->nullable();
                $table->text('force_ping')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();

                $table->index(['domain_uuid', 'extension']);
            });
        }

        if (!Schema::hasTable('v_extension_settings')) {
            Schema::create('v_extension_settings', function (Blueprint $table) {
                $table->uuid('extension_setting_uuid')->primary();
                $table->uuid('domain_uuid')->nullable();
                $table->uuid('extension_uuid')->nullable();
                $table->text('extension_setting_type')->nullable();
                $table->text('extension_setting_name')->nullable();
                $table->text('extension_setting_value')->nullable();
                $table->boolean('extension_setting_enabled')->nullable();
                $table->text('extension_setting_description')->nullable();
                $this->addAuditColumns($table);
            });
        }

        if (!Schema::hasTable('v_extension_users')) {
            Schema::create('v_extension_users', function (Blueprint $table) {
                $table->uuid('extension_user_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('extension_uuid')->nullable()->index();
                $table->uuid('user_uuid')->nullable()->index();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }
    }

    private function ensureRingGroupsSchema(): void
    {
        $this->ensureNaturalSortFunction();

        if (!Schema::hasTable('v_ring_groups')) {
            Schema::create('v_ring_groups', function (Blueprint $table) {
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('ring_group_uuid')->primary();
                $table->text('ring_group_name')->nullable()->index();
                $table->text('ring_group_extension')->nullable()->index();
                $table->text('ring_group_greeting')->nullable();
                $table->text('ring_group_context')->nullable()->index();
                $table->decimal('ring_group_call_timeout', 20, 0)->nullable();
                $table->text('ring_group_forward_destination')->nullable();
                $table->text('ring_group_forward_enabled')->nullable();
                $table->text('ring_group_caller_id_name')->nullable();
                $table->text('ring_group_caller_id_number')->nullable();
                $table->text('ring_group_cid_name_prefix')->nullable();
                $table->text('ring_group_cid_number_prefix')->nullable();
                $table->text('ring_group_strategy')->nullable()->index();
                $table->text('ring_group_timeout_app')->nullable();
                $table->text('ring_group_timeout_data')->nullable();
                $table->text('ring_group_distinctive_ring')->nullable();
                $table->text('ring_group_ringback')->nullable();
                $table->text('ring_group_call_forward_enabled')->nullable();
                $table->text('ring_group_follow_me_enabled')->nullable();
                $table->text('ring_group_missed_call_app')->nullable();
                $table->text('ring_group_missed_call_data')->nullable();
                $table->text('ring_group_enabled')->nullable();
                $table->text('ring_group_description')->nullable()->index();
                $table->uuid('dialplan_uuid')->nullable()->index();
                $table->text('ring_group_forward_toll_allow')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();

                $table->index(['domain_uuid', 'ring_group_extension']);
            });
        }

        if (!Schema::hasTable('v_ring_group_destinations')) {
            Schema::create('v_ring_group_destinations', function (Blueprint $table) {
                $table->uuid('ring_group_destination_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('ring_group_uuid')->nullable()->index();
                $table->text('destination_number')->nullable()->index();
                $table->decimal('destination_delay', 20, 0)->nullable();
                $table->decimal('destination_timeout', 20, 0)->nullable();
                $table->boolean('destination_enabled')->nullable();
                $table->decimal('destination_prompt', 20, 0)->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }

        if (!Schema::hasTable('v_ring_group_users')) {
            Schema::create('v_ring_group_users', function (Blueprint $table) {
                $table->uuid('ring_group_user_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('ring_group_uuid')->nullable()->index();
                $table->uuid('user_uuid')->nullable()->index();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }
    }

    private function ensureIvrMenusSchema(): void
    {
        $this->ensureNaturalSortFunction();

        if (!Schema::hasTable('v_ivr_menus')) {
            Schema::create('v_ivr_menus', function (Blueprint $table) {
                $table->uuid('ivr_menu_uuid')->primary();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('dialplan_uuid')->nullable()->index();
                $table->text('ivr_menu_name')->nullable()->index();
                $table->text('ivr_menu_extension')->nullable()->index();
                $table->uuid('ivr_menu_parent_uuid')->nullable()->index();
                $table->text('ivr_menu_language')->nullable();
                $table->text('ivr_menu_dialect')->nullable();
                $table->text('ivr_menu_voice')->nullable();
                $table->text('ivr_menu_greet_long')->nullable();
                $table->text('ivr_menu_greet_short')->nullable();
                $table->text('ivr_menu_invalid_sound')->nullable();
                $table->text('ivr_menu_exit_sound')->nullable();
                $table->text('ivr_menu_pin_number')->nullable();
                $table->text('ivr_menu_confirm_macro')->nullable();
                $table->text('ivr_menu_confirm_key')->nullable();
                $table->text('ivr_menu_tts_engine')->nullable();
                $table->text('ivr_menu_tts_voice')->nullable();
                $table->decimal('ivr_menu_confirm_attempts', 20, 0)->nullable();
                $table->decimal('ivr_menu_timeout', 20, 0)->nullable();
                $table->text('ivr_menu_exit_app')->nullable();
                $table->text('ivr_menu_exit_data')->nullable();
                $table->decimal('ivr_menu_inter_digit_timeout', 20, 0)->nullable();
                $table->decimal('ivr_menu_max_failures', 20, 0)->nullable();
                $table->decimal('ivr_menu_max_timeouts', 20, 0)->nullable();
                $table->decimal('ivr_menu_digit_len', 20, 0)->nullable();
                $table->text('ivr_menu_direct_dial')->nullable();
                $table->text('ivr_menu_ringback')->nullable();
                $table->text('ivr_menu_cid_prefix')->nullable();
                $table->text('ivr_menu_context')->nullable()->index();
                $table->text('ivr_menu_enabled')->nullable();
                $table->text('ivr_menu_description')->nullable()->index();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();

                $table->index(['domain_uuid', 'ivr_menu_extension']);
            });
        }

        if (!Schema::hasTable('v_ivr_menu_options')) {
            Schema::create('v_ivr_menu_options', function (Blueprint $table) {
                $table->uuid('ivr_menu_option_uuid')->primary();
                $table->uuid('ivr_menu_uuid')->nullable()->index();
                $table->uuid('domain_uuid')->nullable()->index();
                $table->text('ivr_menu_option_digits')->nullable()->index();
                $table->text('ivr_menu_option_action')->nullable();
                $table->text('ivr_menu_option_param')->nullable();
                $table->decimal('ivr_menu_option_order', 20, 0)->nullable();
                $table->text('ivr_menu_option_description')->nullable();
                $table->boolean('ivr_menu_option_enabled')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }
    }

    private function ensureFollowMeSchema(): void
    {
        if (!Schema::hasTable('v_follow_me')) {
            Schema::create('v_follow_me', function (Blueprint $table) {
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('follow_me_uuid')->primary();
                $table->text('cid_name_prefix')->nullable();
                $table->text('cid_number_prefix')->nullable();
                $table->text('dial_string')->nullable();
                $table->text('follow_me_enabled')->nullable();
                $table->text('follow_me_ignore_busy')->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }

        if (!Schema::hasTable('v_follow_me_destinations')) {
            Schema::create('v_follow_me_destinations', function (Blueprint $table) {
                $table->uuid('domain_uuid')->nullable()->index();
                $table->uuid('follow_me_uuid')->nullable()->index();
                $table->uuid('follow_me_destination_uuid')->primary();
                $table->text('follow_me_destination')->nullable()->index();
                $table->decimal('follow_me_delay', 20, 0)->nullable();
                $table->decimal('follow_me_timeout', 20, 0)->nullable();
                $table->text('follow_me_prompt')->nullable();
                $table->decimal('follow_me_order', 20, 0)->nullable();
                $table->timestampTz('insert_date')->nullable();
                $table->uuid('insert_user')->nullable();
                $table->timestampTz('update_date')->nullable();
                $table->uuid('update_user')->nullable();
            });
        }
    }

    private function ensureNaturalSortFunction(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $function = DB::selectOne("select to_regprocedure('public.natural_sort(text)') as function_name");

        if (!empty($function?->function_name)) {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE FUNCTION public.natural_sort(text)
RETURNS bytea LANGUAGE sql IMMUTABLE STRICT AS $f$
SELECT string_agg(convert_to(coalesce(r[2], length(length(r[1])::text) || length(r[1])::text || r[1]), 'UTF8'), '\x00')
FROM regexp_matches($1, '0*([0-9]+)|([^0-9]+)', 'g') r;
$f$;
SQL);
    }

    private function seedExtensionPermissions(): void
    {
        $this->seedPermissions($this->extensionPermissions(), 'Extensions', self::EXTENSIONS_APP_UUID);
    }

    private function seedExtensionDefaultSettings(): void
    {
        $this->seedDefaultSettings($this->extensionDefaultSettings(), self::EXTENSIONS_APP_UUID);
    }

    private function seedRingGroupPermissions(): void
    {
        $this->seedPermissions($this->ringGroupPermissions(), 'Ring Groups', self::RING_GROUPS_APP_UUID);
    }

    private function seedRingGroupDefaultSettings(): void
    {
        $this->seedDefaultSettings($this->ringGroupDefaultSettings(), self::RING_GROUPS_APP_UUID);
    }

    private function seedIvrMenuPermissions(): void
    {
        $this->seedPermissions($this->ivrMenuPermissions(), 'IVR Menus', self::IVR_MENUS_APP_UUID);
    }

    private function seedIvrMenuDefaultSettings(): void
    {
        $this->seedDefaultSettings($this->ivrMenuDefaultSettings(), self::IVR_MENUS_APP_UUID);
    }

    private function seedFollowMeDefaultSettings(): void
    {
        $this->seedDefaultSettings($this->followMeDefaultSettings(), self::FOLLOW_ME_APP_UUID);
    }

    private function seedActiveCallPermissions(): void
    {
        $this->seedPermissions($this->activeCallPermissions(), 'Active Calls', self::ACTIVE_CALLS_APP_UUID);
    }

    public function seedPermissions(array $permissions, string $applicationName, string $appUuid): void
    {
        if (!Schema::hasTable('v_permissions')) {
            return;
        }

        $permissionNames = array_keys($permissions);
        $now = now();

        $existingPermissions = DB::table('v_permissions')
            ->whereIn('permission_name', $permissionNames)
            ->pluck('permission_name')
            ->all();

        $hasApplicationUuid = Schema::hasColumn('v_permissions', 'application_uuid');
        $permissionRows = [];
        foreach ($permissionNames as $permissionName) {
            if (in_array($permissionName, $existingPermissions, true)) {
                continue;
            }

            $row = [
                'permission_uuid' => (string) Str::uuid(),
                'permission_name' => $permissionName,
                'application_name' => $applicationName,
                'insert_date' => $now,
            ];

            if ($hasApplicationUuid) {
                $row['application_uuid'] = $appUuid;
            }

            $permissionRows[] = $row;
        }

        if ($permissionRows !== []) {
            DB::table('v_permissions')->insert($permissionRows);
        }

        if (!Schema::hasTable('v_group_permissions') || !Schema::hasTable('v_groups')) {
            return;
        }

        $groups = DB::table('v_groups')
            ->when(Schema::hasColumn('v_groups', 'domain_uuid'), fn ($query) => $query->whereNull('domain_uuid'))
            ->whereIn('group_name', array_unique(array_merge(...array_values($permissions))))
            ->pluck('group_uuid', 'group_name');

        if ($groups->isEmpty()) {
            return;
        }

        $existingGroupPermissions = DB::table('v_group_permissions')
            ->whereIn('group_uuid', $groups->values()->all())
            ->whereIn('permission_name', $permissionNames)
            ->get(['group_uuid', 'permission_name'])
            ->mapWithKeys(fn ($row) => [$row->group_uuid . '|' . $row->permission_name => true]);

        $hasDomainUuid = Schema::hasColumn('v_group_permissions', 'domain_uuid');
        $groupPermissionRows = [];
        foreach ($permissions as $permissionName => $groupNames) {
            foreach ($groupNames as $groupName) {
                $groupUuid = $groups[$groupName] ?? null;
                if (!$groupUuid || $existingGroupPermissions->has($groupUuid . '|' . $permissionName)) {
                    continue;
                }

                $row = [
                    'group_permission_uuid' => (string) Str::uuid(),
                    'group_uuid' => $groupUuid,
                    'group_name' => $groupName,
                    'permission_name' => $permissionName,
                    'permission_protected' => 'false',
                    'permission_assigned' => 'true',
                    'insert_date' => $now,
                ];

                if ($hasDomainUuid) {
                    $row['domain_uuid'] = null;
                }

                $groupPermissionRows[] = $row;
            }
        }

        if ($groupPermissionRows !== []) {
            DB::table('v_group_permissions')->insert($groupPermissionRows);
        }
    }

    private function seedDefaultSettings(array $settings, string $appUuid): void
    {
        if (!Schema::hasTable('v_default_settings')) {
            return;
        }

        foreach ($settings as $setting) {
            $exists = DB::table('v_default_settings')
                ->where('default_setting_category', $setting['default_setting_category'])
                ->where('default_setting_subcategory', $setting['default_setting_subcategory'])
                ->where('default_setting_name', $setting['default_setting_name'])
                ->exists();

            if ($exists) {
                continue;
            }

            $row = array_merge($setting, ['insert_date' => now()]);

            if (Schema::hasColumn('v_default_settings', 'app_uuid')) {
                $row['app_uuid'] = $appUuid;
            }

            DB::table('v_default_settings')->insert($row);
        }
    }

    private function extensionPermissions(): array
    {
        return [
            'extension_view' => ['superadmin', 'admin'],
            'extension_add' => ['superadmin', 'admin'],
            'extension_edit' => ['superadmin', 'admin'],
            'extension_delete' => ['superadmin', 'admin'],
            'extension_extension' => ['superadmin', 'admin'],
            'number_alias' => [],
            'extension_toll' => ['superadmin'],
            'extension_call_screen' => ['superadmin', 'admin'],
            'extension_import' => ['superadmin'],
            'extension_caller_id' => ['superadmin', 'admin', 'user'],
            'outbound_caller_id_select' => [],
            'extension_domain' => ['superadmin'],
            'extension_enabled' => ['superadmin', 'admin'],
            'extension_user_view' => ['superadmin', 'admin'],
            'extension_user_add' => ['superadmin', 'admin'],
            'extension_user_edit' => ['superadmin', 'admin'],
            'extension_user_delete' => ['superadmin', 'admin'],
            'extension_dial_string' => ['superadmin'],
            'extension_password' => ['superadmin', 'admin'],
            'effective_caller_id_name' => ['superadmin', 'admin'],
            'effective_caller_id_number' => ['superadmin', 'admin'],
            'outbound_caller_id_name' => ['superadmin'],
            'outbound_caller_id_number' => ['superadmin'],
            'emergency_caller_id_name' => ['superadmin'],
            'emergency_caller_id_number' => ['superadmin'],
            'emergency_caller_id_select' => [],
            'emergency_caller_id_select_empty' => ['superadmin'],
            'extension_user_record' => ['superadmin'],
            'extension_missed_call' => ['superadmin', 'admin'],
            'extension_accountcode' => ['superadmin', 'admin'],
            'extension_nibble_account' => [],
            'extension_user_context' => ['superadmin'],
            'extension_cidr' => ['superadmin'],
            'extension_absolute_codec_string' => ['superadmin'],
            'extension_registered' => [],
            'extension_force_ping' => ['superadmin', 'admin'],
            'extension_all' => ['superadmin'],
            'extension_copy' => ['superadmin'],
            'extension_export' => ['superadmin'],
            'extension_advanced' => ['superadmin'],
            'extension_destinations' => ['superadmin', 'admin', 'user'],
            'extension_directory' => ['superadmin', 'admin', 'user'],
            'extension_max_registrations' => ['superadmin'],
            'extension_limit' => ['superadmin', 'admin', 'user'],
            'extension_call_group' => ['superadmin', 'admin', 'user'],
            'extension_hold_music' => ['superadmin', 'admin', 'user'],
            'extension_type' => ['superadmin', 'admin', 'user'],
        ];
    }

    private function ringGroupPermissions(): array
    {
        return [
            'ring_group_view' => ['superadmin', 'admin', 'user'],
            'ring_group_add' => ['superadmin', 'admin'],
            'ring_group_edit' => ['superadmin', 'admin'],
            'ring_group_delete' => ['superadmin', 'admin'],
            'ring_group_forward' => ['superadmin', 'admin'],
            'ring_group_prompt' => ['superadmin', 'admin'],
            'ring_group_destination_view' => ['superadmin', 'admin'],
            'ring_group_destination_add' => ['superadmin', 'admin'],
            'ring_group_destination_edit' => ['superadmin', 'admin'],
            'ring_group_destination_delete' => ['superadmin', 'admin'],
            'ring_group_user_view' => ['superadmin', 'admin'],
            'ring_group_user_add' => ['superadmin', 'admin'],
            'ring_group_user_edit' => ['superadmin', 'admin'],
            'ring_group_user_delete' => ['superadmin', 'admin'],
            'ring_group_missed_call' => ['superadmin', 'admin'],
            'ring_group_forward_toll_allow' => ['superadmin', 'admin'],
            'ring_group_caller_id_name' => ['superadmin'],
            'ring_group_caller_id_number' => ['superadmin'],
            'ring_group_cid_name_prefix' => [],
            'ring_group_cid_number_prefix' => [],
            'ring_group_context' => ['superadmin'],
            'ring_group_domain' => ['superadmin', 'admin'],
            'ring_group_all' => ['superadmin'],
            'ring_group_destinations' => ['superadmin', 'admin'],
        ];
    }

    private function ivrMenuPermissions(): array
    {
        return [
            'ivr_menu_view' => ['admin', 'superadmin'],
            'ivr_menu_add' => ['admin', 'superadmin'],
            'ivr_menu_edit' => ['admin', 'superadmin'],
            'ivr_menu_delete' => ['admin', 'superadmin'],
            'ivr_menu_all' => ['superadmin'],
            'ivr_menu_option_view' => ['superadmin', 'admin'],
            'ivr_menu_option_add' => ['superadmin', 'admin'],
            'ivr_menu_option_edit' => ['superadmin', 'admin'],
            'ivr_menu_option_delete' => ['superadmin', 'admin'],
            'ivr_menu_context' => ['superadmin'],
            'ivr_menu_domain' => ['superadmin'],
            'ivr_menu_destinations' => ['superadmin', 'admin'],
            'ivr_menus_sub_destinations' => ['superadmin', 'admin'],
            'ivr_menus_other_destinations' => ['superadmin', 'admin'],
        ];
    }

    private function activeCallPermissions(): array
    {
        return [
            'call_active_view' => ['superadmin', 'admin'],
            'call_active_hangup' => ['superadmin', 'admin'],
            'call_active_all' => ['superadmin'],
        ];
    }

    private function extensionDefaultSettings(): array
    {
        return [
            [
                'default_setting_uuid' => 'db3290e5-d3fb-4bcd-b2a8-a0061aa02532',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'dial_string',
                'default_setting_name' => 'text',
                'default_setting_value' => '{sip_invite_domain=${domain_name},leg_timeout=${call_timeout},presence_id=${dialed_user}@${dialed_domain}}${sofia_contact(*/${dialed_user}@${dialed_domain})}',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '3eeb3757-f7bb-437a-9021-8ccf3f27c98b',
                'default_setting_category' => 'limit',
                'default_setting_subcategory' => 'extensions',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '3',
                'default_setting_enabled' => 'false',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '57d81b35-bc24-4e92-8436-4335ab5e9d0b',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'password_length',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '20',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Set the length for generated passwords for extensions.',
            ],
            [
                'default_setting_uuid' => '0fa21a56-7515-4c65-b5f8-270cc24ea375',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'password_number',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'false',
                'default_setting_description' => 'Set whether to require at least one number in extension passwords.',
            ],
            [
                'default_setting_uuid' => 'd5f9acbd-857c-42eb-9e9a-92a850fcb734',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'password_lowercase',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Set whether to require at least one lowercase letter in extension passwords.',
            ],
            [
                'default_setting_uuid' => '256b0d87-a43e-4618-b96b-541e191879c7',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'password_uppercase',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'false',
                'default_setting_description' => 'Set whether to require at least one uppercase letter in extension passwords.',
            ],
            [
                'default_setting_uuid' => '4209ff1f-6ea8-4b77-81be-bd75e8670785',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'password_special',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'false',
                'default_setting_description' => 'Set whether to require at least one special character in extension passwords.',
            ],
            [
                'default_setting_uuid' => '718b1641-fa3c-4861-b1f3-40635c951888',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'password_strength',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '4',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Set the strength for generated passwords. Valid Options: 1 - Numeric Only, 2 - Include Lower Alpha, 3 - Include Upper Alpha, 4 - Include Special Characters.',
            ],
            [
                'default_setting_uuid' => '33914c55-9081-4b95-b62e-f1a500088d78',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'session_rotate',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Whether to regenerate the session ID.',
            ],
            [
                'default_setting_uuid' => 'b831ac5a-20f6-4e77-af43-a3c697bfe550',
                'default_setting_category' => 'extension',
                'default_setting_subcategory' => 'user_record_default',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Default value to set whether to record inbound, outbound, or all calls.',
            ],
            [
                'default_setting_uuid' => '40aac087-c335-44fa-9302-aaddb4bcca00',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'caller_id_chart_color_undefined',
                'default_setting_name' => 'text',
                'default_setting_value' => '#ea4c46',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '103a5aaa-00f8-4cbe-9988-0469a9b9e65d',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'caller_id_chart_color_defined',
                'default_setting_name' => 'text',
                'default_setting_value' => '#d4d4d4',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '71b2a34c-86df-4ada-b7fc-70e4048dd202',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'caller_id_chart_border_color',
                'default_setting_name' => 'text',
                'default_setting_value' => 'rgba(0,0,0,0)',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '7a96f83b-c408-418b-99b5-077fa11b7cf5',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'caller_id_chart_border_width',
                'default_setting_name' => 'text',
                'default_setting_value' => '0',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
        ];
    }

    private function ringGroupDefaultSettings(): array
    {
        return [
            [
                'default_setting_uuid' => '745d8fdc-57bc-4f43-97d7-508fda8f70a8',
                'default_setting_category' => 'ring_group',
                'default_setting_subcategory' => 'destination_add_rows',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '5',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'ddf306c9-6f58-40f7-910e-2f27dc33fa57',
                'default_setting_category' => 'ring_group',
                'default_setting_subcategory' => 'destination_edit_rows',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '1',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '9917d8e3-1c3c-4771-b2c6-e931c448d6e0',
                'default_setting_category' => 'ring_group',
                'default_setting_subcategory' => 'destination_delay_max',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '999',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'c54fc772-7aa5-40de-8da8-39e0e707658e',
                'default_setting_category' => 'ring_group',
                'default_setting_subcategory' => 'destination_timeout_max',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '999',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'de655030-ae71-4b53-8068-5cf0b14cf635',
                'default_setting_category' => 'limit',
                'default_setting_subcategory' => 'ring_groups',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '3',
                'default_setting_enabled' => 'false',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '79aec8c7-c9ae-48d6-b343-4359f4f867c9',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'ring_group_forward_chart_color_forwarding',
                'default_setting_name' => 'text',
                'default_setting_value' => '#ea4c46',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '3b23cd36-b1c1-45fd-a533-8d9604dcb46a',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'ring_group_forward_chart_color_active',
                'default_setting_name' => 'text',
                'default_setting_value' => '#d4d4d4',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'abc10faf-7277-40cd-a7b3-0df4ea6c6c2b',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'ring_group_forward_chart_border_color',
                'default_setting_name' => 'text',
                'default_setting_value' => 'rgba(0,0,0,0)',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '506d4482-dee8-4047-9e1c-4375c9a521bb',
                'default_setting_category' => 'dashboard',
                'default_setting_subcategory' => 'ring_group_forward_chart_border_width',
                'default_setting_name' => 'text',
                'default_setting_value' => '0',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '88297698-339d-4971-8019-3f7095ec1f33',
                'default_setting_category' => 'ring_group',
                'default_setting_subcategory' => 'destination_range_enabled',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'false',
                'default_setting_description' => 'Enable or disable the feature to add a range of extensions.',
            ],
        ];
    }

    private function ivrMenuDefaultSettings(): array
    {
        return [
            [
                'default_setting_uuid' => 'ce17d7af-650a-49c0-b3e4-3bb8c1dad566',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'option_add_rows',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '5',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '74376817-89de-49e1-bddd-868a8ebb49ec',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'option_edit_rows',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '1',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'ac4ff01d-51a2-433f-9243-be9b6dd8ba9c',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'direct_dial_digits_min',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '2',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '35772199-3dd3-4c8e-9651-a50c885602d9',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'direct_dial_digits_max',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '11',
                'default_setting_enabled' => 'true',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '1012fd92-acf9-4ce9-89da-f02d4cd0e794',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'confirm_attempts',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '1',
                'default_setting_enabled' => 'false',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '028bab4e-60e3-48d0-8892-4f678c8b72af',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'inter_digit_timeout',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '2000',
                'default_setting_enabled' => 'false',
                'default_setting_description' => 'Digit timeout in milliseconds',
            ],
            [
                'default_setting_uuid' => 'f5829fb7-8bd6-4c42-af16-565882fad7ca',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'max_failures',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '1',
                'default_setting_enabled' => 'false',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '46dc3c7b-8a8d-4957-b4bd-27708c933af9',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'max_timeouts',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '1',
                'default_setting_enabled' => 'false',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '26984efd-2445-4ac9-b459-bb7bda4217c6',
                'default_setting_category' => 'limit',
                'default_setting_subcategory' => 'ivr_menus',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '3',
                'default_setting_enabled' => 'false',
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'e04151d4-f055-4cc8-a97c-84dac6add3fa',
                'default_setting_category' => 'ivr_menu',
                'default_setting_subcategory' => 'answer',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Add answer to IVR Menu dialplan.',
            ],
        ];
    }

    private function followMeDefaultSettings(): array
    {
        return [
            [
                'default_setting_uuid' => 'ee68b6d6-a510-48c4-bb71-4e65fae8a5e5',
                'default_setting_category' => 'follow_me',
                'default_setting_subcategory' => 'strategy',
                'default_setting_name' => 'text',
                'default_setting_value' => 'enterprise',
                'default_setting_enabled' => 'true',
                'default_setting_description' => 'Options: simultaneous, enterprise ',
            ],
        ];
    }
}
