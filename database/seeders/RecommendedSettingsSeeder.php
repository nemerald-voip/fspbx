<?php

namespace Database\Seeders;

use App\Models\DefaultSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RecommendedSettingsSeeder extends Seeder
{
    // Run this command in console to apply
    // php artisan db:seed --class=RecommendedSettingsSeeder

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(fn () => $this->createDefaultSettings());
    }

    private function createDefaultSettings()
    {
        $settings = [
            [
                'default_setting_uuid' => '3bcb4912-e34c-45b0-8612-662783ee8d1b',
                'default_setting_category' => 'server',
                'default_setting_subcategory' => 'temp',
                'default_setting_name' => 'dir',
                'default_setting_value' => sys_get_temp_dir(),
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'f1a7c2d4-ba3c-49c8-9146-e40eb8873030',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'template',
                'default_setting_name' => 'name',
                'default_setting_value' => 'default',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '500f7a88-e288-4a80-9f0a-b696f9f33cd6',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'language',
                'default_setting_name' => 'code',
                'default_setting_value' => 'en-us',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'c55b28df-0eba-4e8f-a13b-022d5dfd8d22',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'time_zone',
                'default_setting_name' => 'name',
                'default_setting_value' => 'UTC',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'cee8b1af-8b02-47e4-aa8e-267b18b69b67',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'cidr',
                'default_setting_name' => 'array',
                'default_setting_value' => '',
                'default_setting_enabled' => false,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'cb55e6ac-9bb0-4714-b68f-82b39a3b9ec2',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'country',
                'default_setting_name' => 'code',
                'default_setting_value' => 'us',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '48874632-421d-4829-a6b7-0695c589d85f',
                'default_setting_category' => 'domain',
                'default_setting_subcategory' => 'paging',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '100',
                'default_setting_enabled' => true,
                'default_setting_description' => 'Maximum number of records per page in legacy lists.',
            ],
            [
                'default_setting_uuid' => '97a2410b-cfc8-4194-9172-dd5b0acfa9f3',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_auth',
                'default_setting_name' => 'text',
                'default_setting_value' => 'true',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '8efff742-eea4-493d-abeb-064457586e26',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_port',
                'default_setting_name' => 'numeric',
                'default_setting_value' => '0',
                'default_setting_enabled' => false,
                'default_setting_description' => 'use non-default port if enabled and non-zero',
            ],
            [
                'default_setting_uuid' => '16f40b7b-293d-4308-81f4-772e0ea4c536',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_from',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '2976da3a-d8e5-4e25-9f16-463dfa256f4d',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_from_name',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '82bfc038-5e8d-427e-9773-0eb31bc3a6c3',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_hostname',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => false,
                'default_setting_description' => 'Define the local hostname to be used when sending mail.',
            ],
            [
                'default_setting_uuid' => '0bd788c1-3262-4336-92f4-ef7869062380',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_host',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '49e778a6-22a7-418f-84b9-bfa27e38f2e5',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_username',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => '8a5ae059-9bf3-4d6d-ae92-b6cb39766d0a',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_password',
                'default_setting_name' => 'text',
                'default_setting_value' => '',
                'default_setting_enabled' => true,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'fd7441d5-d348-4660-8c0b-6413220c680d',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_secure',
                'default_setting_name' => 'text',
                'default_setting_value' => 'tls',
                'default_setting_enabled' => true,
                'default_setting_description' => 'Options: tls, none',
            ],
            [
                'default_setting_uuid' => 'aba1680c-ac78-4d20-adfe-17231aef70fe',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_crypto_method',
                'default_setting_name' => 'text',
                'default_setting_value' => 'STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT',
                'default_setting_enabled' => false,
                'default_setting_description' => '',
            ],
            [
                'default_setting_uuid' => 'e1c17089-1e75-4e46-9e59-4748bb6a6cec',
                'default_setting_category' => 'email',
                'default_setting_subcategory' => 'smtp_validate_certificate',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'true',
                'default_setting_enabled' => true,
                'default_setting_description' => 'set to false to ignore SSL certificate warnings e.g. for self-signed certificates',
            ],
            [
                'default_setting_uuid' => '85d79c4e-4689-4d8e-b87d-5edd5b1574b1',
                'default_setting_category' => 'cache',
                'default_setting_subcategory' => 'method',
                'default_setting_name' => 'text',
                'default_setting_value' => 'file',
                'default_setting_enabled' => true,
                'default_setting_description' => 'Cache methods file or memcache.',
            ],
            [
                'default_setting_uuid' => '7b644bfb-124f-4212-9541-1ca564be9d79',
                'default_setting_category' => 'cache',
                'default_setting_subcategory' => 'location',
                'default_setting_name' => 'text',
                'default_setting_value' => '/var/cache/fusionpbx',
                'default_setting_enabled' => true,
                'default_setting_description' => 'Location for the file cache.',
            ],
            [
                'default_setting_uuid' => '31b60c5f-e501-4982-893b-b56ef4ef5b56',
                'default_setting_category' => 'log',
                'default_setting_subcategory' => 'enabled',
                'default_setting_name' => 'boolean',
                'default_setting_value' => 'false',
                'default_setting_enabled' => true,
                'default_setting_description' => 'Enable logging true or false.',
            ],
            [
                'default_setting_uuid' => '81008738-aec1-4535-b451-29c25f213694',
                'default_setting_category' => 'log',
                'default_setting_subcategory' => 'type',
                'default_setting_name' => 'text',
                'default_setting_value' => 'syslog',
                'default_setting_enabled' => true,
                'default_setting_description' => 'Use syslog or error_log for CDR importer messages.',
            ],
            [
                'default_setting_uuid' => 'e2b9406f-37cf-4226-8111-e5d11d0bfd73',
                'default_setting_category' => 'login',
                'default_setting_subcategory' => 'destination',
                'default_setting_name' => 'text',
                'default_setting_value' => '/dashboard',
                'default_setting_enabled' => false,
                'default_setting_description' => 'Destination after login',
            ],
            [
                'default_setting_category'      => 'destinations',
                'default_setting_subcategory'   => 'dialplan_mode',
                'default_setting_name'          => 'text',
                'default_setting_value'         => "single",
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Options: multiple, single",
            ],
            [
                'default_setting_category'      => 'email',
                'default_setting_subcategory'   => 'email_company_address',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '',
                'default_setting_enabled'       => true,
                'default_setting_description'   => '',
            ],
            [
                'default_setting_category'      => 'email',
                'default_setting_subcategory'   => 'email_company_name',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '',
                'default_setting_enabled'       => true,
                'default_setting_description'   => '',
            ],
            [
                'default_setting_category'      => 'email',
                'default_setting_subcategory'   => 'help_url',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '',
                'default_setting_enabled'       => true,
                'default_setting_description'   => '',
            ],
            [
                'default_setting_category'      => 'email',
                'default_setting_subcategory'   => 'support_email',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '',
                'default_setting_enabled'       => true,
                'default_setting_description'   => '',
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'favicon',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '/storage/favicon.ico',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'logo',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '/storage/logo.png',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_brand_image',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '/storage/logo.png',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_main_background_color',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#546ee5',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set a background color (and opacity) of the main menu bar.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_main_background_color_hover',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#546ee5',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set a background hover color (and opacity) of the main menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_main_shadow_color',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#4e73df',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the shadow color (and opacity) of the main menu bar.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_main_text_color',
                'default_setting_name'          => 'text',
                'default_setting_value'         => 'rgba(255,255,255,0.55)',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the text color of the main menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_main_text_size',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '11pt',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the text size of the main menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_sub_background_color',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#ffffff',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the background color (and opacity) of the sub menus.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_sub_background_color_hover',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#eef2f7',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the hover background color (and opacity) of the sub menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_sub_shadow_color',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#eef2f7',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the shadow color (and opacity) of sub menus.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_sub_text_color',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#6c757d',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the text color (and opacity) of sub menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_sub_text_color_hover',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '#000000',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the hover text color (and opacity) of sub menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'menu_sub_text_size',
                'default_setting_name'          => 'text',
                'default_setting_value'         => '11pt',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the text size of the sub menu items.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'title',
                'default_setting_name'          => 'text',
                'default_setting_value'         => 'FS PBX',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Set the hover logo title.",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.csv',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.jpeg',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.jpg',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.docx',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.doc',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.rtf',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.txt',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.xls',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.xlsx',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'allowed_extension',
                'default_setting_name'          => 'array',
                'default_setting_value'         => '.pdf',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'fax_slack_notification',
                'default_setting_name'          => 'text',
                'default_setting_value'         => 'errors',
                'default_setting_enabled'       => false,
                'default_setting_description'   => "all - send all. errors - send errors only",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'variable',
                'default_setting_name'          => 'array',
                'default_setting_value'         => 'fax_enable_t38_request=true',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Send a T38 reinvite when a fax tone is detected.",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'variable',
                'default_setting_name'          => 'array',
                'default_setting_value'         => 'fax_enable_t38=true',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Enable T.38.",
            ],
            [
                'default_setting_category'      => 'fax',
                'default_setting_subcategory'   => 'variable',
                'default_setting_name'          => 'array',
                'default_setting_value'         => 'rtp_secure_media_outbound=forbidden',
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Dissallow strp for outbound calls",
            ],
            [
                'default_setting_category'      => 'provision',
                'default_setting_subcategory'   => 'enabled',
                'default_setting_name'          => 'text',
                'default_setting_value'         => "true",
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Enable device provisioning service",
            ],
            [
                'default_setting_category'      => 'provision',
                'default_setting_subcategory'   => 'http_domain_filter',
                'default_setting_name'          => 'boolean',
                'default_setting_value'         => "false",
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Filter by domain",
            ],
            [
                'default_setting_category'      => 'voicemail',
                'default_setting_subcategory'   => 'transcribe_enabled',
                'default_setting_name'          => 'boolean',
                'default_setting_value'         => "true",
                'default_setting_enabled'       => true,
                'default_setting_description'   => "Enable voicemail transcriptions",
            ],
            [
                'default_setting_category'      => 'voicemail',
                'default_setting_subcategory'   => 'voicemail_queue_strategy',
                'default_setting_name'          => 'text',
                'default_setting_value'         => "modern",
                'default_setting_enabled'       => true,
                'default_setting_description'   => "modern: enables the new, optimized queue handling with improved performance and stability. legacy: uses the original queue behavior for backward compatibility.",
            ],
            [
                'default_setting_category'      => 'theme',
                'default_setting_subcategory'   => 'footer',
                'default_setting_name'          => 'text',
                'default_setting_value'         => "© Copyright 2008 - 2024 FS PBX. All rights reserved.",
                'default_setting_enabled'       => true,
                'default_setting_description'   => "",
            ],

            // Add more settings here...
        ];

        // Settings read by the native Yealink templates, including the ten distinctive-ring slots.
        // Each entry holds the original setting UUID, type, value, enabled flag, and description.
        $yealinkSettings = [
            'yealink_time_zone' => [
                'fc2fa8cd-b14e-48e3-99bd-7c01c9d6208d', 'text', '-5', false,
                'Time zone ranges from -11 to +12',
            ],
            'yealink_time_zone_name' => [
                '9009cb3d-5eb8-41fa-bcbb-ee6b63cdccfa', 'text', 'United States-Eastern Time', false,
                'Time zone name example United States-Mountain Time',
            ],
            'yealink_time_format' => [
                '7f4a1607-4cbe-49f5-8cd2-6d599b89bd9b', 'numeric', '1', false,
                '0-12 Hour, 1-24 Hour',
            ],
            'yealink_date_format' => [
                '166b27d1-1860-4154-88d3-5e15781e7bbb', 'numeric', '3', false,
                '0-WWW MMM DD (default), 1-DD-MMM-YY, 2-YYYY-MM-DD, 3-DD/MM/YYYY, 4-MM/DD/YY, 5-DD MMM YYYY, 6-WWW DD MMM',
            ],
            'yealink_session_timer' => [
                '70894b7b-2edd-41ad-8526-060589df4e11', 'boolean', '0', true,
                'SIP Session Timers',
            ],
            'yealink_subscribe_mwi_to_vm' => [
                'd0fb35a5-b5cb-4d9c-9554-56c5087d74ec', 'boolean', '1', true,
                'Subscribe to the voicemail MWI 0-Disabled (default), 1-Enabled',
            ],
            'yealink_srtp_encryption' => [
                '1374da96-dc40-4f12-8269-0b94278b7c55', 'numeric', '0', true,
                '0=Disabled, 1=Optional, 2=Mandatory',
            ],
            'yealink_call_waiting' => [
                'f0704072-c3d9-48df-b89b-2aea6035b3c4', 'numeric', '1', true,
                'Call Waiting 1=enabled 0=disable',
            ],
            'yealink_call_waiting_tone' => [
                '3401d056-56b1-4038-a03b-4be041b80b0e', 'boolean', '1', true,
                'Call Waiting Tone 0-Disabled, 1-Enabled (default)',
            ],
            'yealink_direct_pickup_enable' => [
                '1f298476-c8e0-4315-9d7f-b70d36166fcc', 'boolean', '1', true,
                'Direct Pickup 0-Disabled, 1-Enabled (default)',
            ],
            'yealink_outbound_proxy_fallback_interval' => [
                '2c3445ff-0339-43d4-8762-3c87ec37be57', 'numeric', '3600', false,
                'Integer from 0 to 65535',
            ],
            'yealink_rfc2543_hold' => [
                '78f05ec5-d59c-4033-aeb5-62c9f46999cb', 'numeric', '0', false,
                'Default 0',
            ],
            'yealink_blf_led_mode' => [
                'be02b916-3419-4bc7-881e-46711134577c', 'numeric', '0', false,
                'The value is 0 (default) or 1.',
            ],
            'yealink_trust_ctrl' => [
                '2f5e8429-6890-4da7-84ae-65c9c29b5091', 'numeric', '1', true,
                '(0-Disabled;1-Enabled)',
            ],
            'yealink_direct_ip_call_enable' => [
                '561035ed-e388-4d5e-888d-367455faa05c', 'numeric', '0', true,
                '0-Disabled, 1-Enabled',
            ],
            'yealink_hide_feature_access_codes_enable' => [
                'c45264b7-6e85-42e4-b245-f22caff091d4', 'numeric', '0', false,
                '0-Disabled, 1-Enabled',
            ],
            'yealink_missed_call_power_led_flash_enable' => [
                'ada36bd5-51ab-4bf8-a2ad-bc39671b2a3a', 'numeric', '0', true,
                '0-Disabled:power indicator LED is off, 1-Enabled:power indicator LED is solid red',
            ],
            'yealink_voice_mail_popup_enable' => [
                'fb13e647-ca3f-4da6-901c-584b8cde4055', 'numeric', '0', false,
                'Display Voice Mail Popup',
            ],
            'yealink_missed_call_popup_enable' => [
                'dc4a391f-25b7-44bb-accb-efb23f20662c', 'numeric', '0', false,
                'Display Missed Call Popup',
            ],
            'yealink_cid_source' => [
                '85c7d304-2c91-447d-b139-c05d2499ea7d', 'numeric', '2', true,
                'The type of SIP header(s) to carry the caller ID; 0-FROM, 1-PAI 2-PAI-FROM (default), 3-PRID-PAI-FROM, 4-PAI-RPID-FROM, 5-RPID-FROM, 6-Preference',
            ],
            'yealink_cp_source' => [
                '0767daa9-9a7d-4949-86e4-63a779f750e0', 'numeric', '0', true,
                'Configure the type of SIP header(s) to display on the caller\'s LCD screen; 0-RPID-FROM, 1-Dialed Digits(default), 2-RFC4916',
            ],
            'yealink_dtmf_hide' => [
                '6fd955ef-2f65-41f0-84cf-5b3ad917cc20', 'numeric', '0', true,
                'Enables or disables suppressing the display of DTMF digits during an active call. Enabled, the DTMF digits are displayed as asterisks. 0-Disabled (default), 1-Enabled.',
            ],
            'yealink_sip_listen_port' => [
                '968c9f53-305c-4fbd-a7dd-4dd6099e829e', 'numeric', '5060', false,
                '5060 default',
            ],
            'yealink_network_vpn_enable' => [
                '68eba481-aeb1-4c7e-a4e4-630946abc0e7', 'boolean', '1', false,
                '(0-Disabled;1-Enabled)',
            ],
            'yealink_openvpn_url' => [
                '85675560-82cf-48a5-8056-227c01a44f37', 'text', 'hxxps://replace-this.url/openvpn.tar', false,
                '(URL within 511 characters)',
            ],
            'yealink_ip_address_mode' => [
                'b75ef82b-a225-43a5-a208-78d545cca8aa', 'numeric', '0', true,
                'IP Address mode 0-ipv4, 1-ipv6, 2-ipv4&ipv6',
            ],
            'yealink_lldp_enable' => [
                'e731d65f-132b-49a1-9f20-39ecd1e70b54', 'boolean', '0', false,
                'LLDP 0-Disabled, 1-Enabled',
            ],
            'yealink_cdp_enable' => [
                '2d380c07-aba5-46a9-8ef5-7e6b713868fd', 'boolean', '0', false,
                'CDP 0-Disabled, 1-Enabled',
            ],
            'yealink_dsskey_length' => [
                '709945c3-7fc4-4903-b6b2-7c0d695fea43', 'numeric', '0', true,
                'DSS Key Label Length 0-Default, 1-Extended, 2-Mid Range',
            ],
            'yealink_feature_key_sync' => [
                '3dee932a-6987-4693-b289-825d192e8f85', 'boolean', '0', true,
                'Enable or disable the feature key synchronization; 0-Disabled (default), 1-Enabled',
            ],
            'yealink_predial_autodial' => [
                'c7227e2b-870f-4c11-aab8-dfff8d626ded', 'boolean', '0', true,
                'Auto dial after digit timeout 0-Disabled (default), 1-Enabled',
            ],
            'yealink_ring_type' => [
                '627ef79d-1a49-4bae-b215-56182e308351', 'text', 'custom.wav', false,
                'Custom ring tone (Busy.wav);',
            ],
            'yealink_ringtone_url' => [
                '7af991ec-ddb9-4942-a05d-d1acc529fef5', 'text', 'custom.wav', false,
                'Before using this parameter, you should store the desired ring tone (custom.wav) to the provisioning server',
            ],
            'yealink_ringtone_delete' => [
                '368d8f25-9faf-417b-a1ac-942ecf8b9793', 'text', 'http://localhost/all,delete', false,
                'http://localhost/all,delete all the customized ring tones',
            ],
            'yealink_ring_text_1' => [
                '765e18d9-9440-42be-a858-2c0ef90ee50f', 'text', '1', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_2' => [
                '78dee88b-6b6e-42e2-98ad-99ab9c521bd5', 'text', '2', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_3' => [
                '16150946-b283-4227-90ce-865ad2c3bb1d', 'text', '3', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_4' => [
                'af56de21-f82e-496b-aa2f-c36c89aad136', 'text', '4', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_5' => [
                'f2985575-04ed-47d0-b301-059caff3bba1', 'text', '5', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_6' => [
                '0b02df63-256c-46ed-a6e4-8099addf2af0', 'text', '6', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_7' => [
                '32c7a515-afdf-4198-b185-83176c4a6e65', 'text', '7', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_8' => [
                'a6a3b3f6-486e-4e69-a864-42964db271b7', 'text', '8', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_9' => [
                '0c4aec7f-0f39-4984-be6a-0401a8d5e02b', 'text', '9', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_text_10' => [
                'eff410eb-1256-4ea7-9a60-ff9fe380ff08', 'text', '10', true,
                'Text to map the keywords contained in the Alert-info header.',
            ],
            'yealink_ring_file_1' => [
                'ddc70c4e-69be-43e7-8ad0-1e934ac47d0e', 'text', 'Ring1.wav', true,
                'Ring tone for each text ranges from 1 to 8. The default value 1 stands for Ring1.wav.',
            ],
            'yealink_ring_file_2' => [
                '5958dab7-d8de-49f5-a412-49567701a4b0', 'text', 'Ring2.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 2 stands for Ring2.wav.',
            ],
            'yealink_ring_file_3' => [
                '392b549d-35ec-48cd-943d-fe3799bfa508', 'text', 'Ring3.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 3 stands for Ring3.wav.',
            ],
            'yealink_ring_file_4' => [
                '24e46bf0-edfd-4d82-a617-c1aa3656b046', 'text', 'Ring4.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 4 stands for Ring4.wav.',
            ],
            'yealink_ring_file_5' => [
                '4d38a1ff-b391-48b4-8552-a200f299d838', 'text', 'Ring5.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 5 stands for Ring5.wav.',
            ],
            'yealink_ring_file_6' => [
                'b46a4a0e-6e58-484d-a1a6-20af1c97295d', 'text', 'Ring6.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 6 stands for Ring6.wav.',
            ],
            'yealink_ring_file_7' => [
                '205fe7ac-a259-4902-ac41-75479b03614e', 'text', 'Ring7.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 7 stands for Ring7.wav.',
            ],
            'yealink_ring_file_8' => [
                '7db19fce-f2f7-4be1-bab4-7678fd90e2a2', 'text', 'Ring8.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 8 stands for Ring8.wav.',
            ],
            'yealink_ring_file_9' => [
                '3a9c4b27-8fac-4a64-acae-ff8e5b94f70e', 'text', 'Ring9.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 8 stands for Ring8.wav.',
            ],
            'yealink_ring_file_10' => [
                'a55346e4-0562-4455-b003-1950e33151d7', 'text', 'Ring10.wav', true,
                'Ring tone for each text ranges from 1 to 8. The value 8 stands for Ring8.wav.',
            ],
            'yealink_dsskey_transfer_mode' => [
                '35f217f6-8551-4cdd-80f9-9c98ae702e30', 'numeric', '2', true,
                'DSS key transfer mode: 0-Display Number, 1 Attended Transfer, 2 Blind Transfer (default).',
            ],
            'yealink_language_gui' => [
                'df933bbc-9d69-405f-80b1-99871c4d39e4', 'text', '', true,
                'The language used in phone interface.',
            ],
            'yealink_transfer_semi_attended' => [
                'f20eea5d-402c-4d40-bfee-a5b8abe7217a', 'numeric', '1', true,
                '0-Disabled, 1-Enabled (default). Enable or disable the transferee to display the missed call prompt when receiving a semi_attended transfer call.',
            ],
            'yealink_voice_tone_country' => [
                'ecff53ed-89aa-4ee6-9f75-60fcdf3f7629', 'text', 'United States', false,
                'For example, United States, France, Germany etc.',
            ],
            'yealink_trust_certificates' => [
                'fabea2c0-3585-4cfc-8819-f45ef61002ab', 'text', '0', true,
                'Only Accept Trusted Certificates 0-Disabled (default), 1-Enabled.',
            ],
            'yealink_codec_opus_enable' => [
                'e1d03aea-1563-4c57-86de-4d4d274b8352', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g723_63_enable' => [
                '22683fe3-d2c0-4f84-a99d-3a4b8a821570', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g722_enable' => [
                '21f7bdbe-97cd-456f-911a-8dd4101a4dd9', 'boolean', 'true', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g723_53_enable' => [
                'ea57f5d1-a52f-4973-9073-d5f8ef3f5b26', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g729_enable' => [
                '2f7e7465-31f4-4fb1-87ba-54d283f9b96b', 'boolean', 'true', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_pcma_enable' => [
                '6483045a-931d-4d8d-ba21-75bc2c9aa9ce', 'boolean', 'true', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_pcmu_enable' => [
                '226b612f-ed90-4c1c-965d-030bd0c0f5c0', 'boolean', 'true', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_32_enable' => [
                'b49dc66e-0ff9-4a41-ac0d-1cc0743cc3be', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_40_enable' => [
                'eb9261fc-d2b2-4bb5-aebf-3357b5d41f49', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_24_enable' => [
                '314b14aa-7d5e-4bbf-92c8-7801b19ad078', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_16_enable' => [
                'bb18c828-7e10-4f75-948f-8cd7804a0bb4', 'boolean', 'true', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_opus_priority' => [
                'a018c028-0f99-4ef8-869d-f5322636ae36', 'numeric', '13', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g723_53_priority' => [
                '3b6685b3-0ca7-49f5-8863-f1b358b1c0e4', 'numeric', '5', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g729_priority' => [
                '4cab3f85-da3d-47b0-b3e6-15129583bc86', 'numeric', '3', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_pcmu_priority' => [
                '0d96067e-5cfd-4618-b779-00a37ae80bc2', 'numeric', '1', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_pcma_priority' => [
                'f1396ecd-3a56-4573-995e-446ddd2cb2c2', 'numeric', '2', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g723_63_priority' => [
                '57d98ac9-9df0-41bd-b494-2d46ce9a10e9', 'numeric', '6', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g722_priority' => [
                '314425f8-2fe8-4a1c-8ae5-c540cfc3072d', 'numeric', '4', true,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_16_priority' => [
                'c8dd14e4-b8be-4b91-ad71-2d83b97d1bb3', 'numeric', '8', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_24_priority' => [
                'ed2914e6-4af5-49aa-9310-590b6492798d', 'numeric', '9', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_32_priority' => [
                '2e13034b-14b6-4dc9-b390-921eacdbc536', 'numeric', '10', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_codec_g726_40_priority' => [
                '3bee322f-7de7-48ed-91be-ee5dfa14c55c', 'numeric', '11', false,
                'Set to enable or disable the selected Yealink codec.',
            ],
            'yealink_usb_record_enable' => [
                '20ae69b7-c2c5-4781-b968-2e57c1c85b32', 'numeric', '0', true,
                'Set 1 = ON 0 = OFF.',
            ],
            'yealink_auto_dst_url' => [
                '3f6beec0-01d0-4015-b7f2-26a2b94a0b5d', 'text', '', false,
                'URL to AutoDST.xml file. The time zone and corresponding DST pre-configurations exist in the AutoDST file. If the DST is set to Automatic, the IP phone obtains the DST configuration from the AutoDST file.',
            ],
            'yealink_inter_digit_time' => [
                '4351b29e-d12e-4887-bd60-3b4ae0c33784', 'numeric', '4', true,
                '#Configure the time (in seconds) the phone automatically dials out the dialed digits. It ranges from 1 to 14, the default value is 4.',
            ],
            'yealink_fwd_allow' => [
                'a53de282-d291-4a4c-9308-9cbbd4a4629b', 'numeric', '1', true,
                'Set 1 = On, 0 = Off',
            ],
            'yealink_dnd_allow' => [
                'c02d516f-c5db-4dd6-a756-083fa690a204', 'numeric', '1', true,
                'Set 1 = On, 0 = off',
            ],
            'yealink_security_default_ssl_method' => [
                '768c0f46-c9cf-44e2-87fc-4279f956d368', 'numeric', '3', true,
                'Configures the TLS version to use. 0-TLS 1.0 only, 3-SSL V23 automatic negotiation with the server, 4-TLS 1.1 only, 5-TLS 1.2 only, Default 3',
            ],
            'yealink_vlan_pc_cos' => [
                '2ba2754d-19ff-4e66-a765-7d7c263ab21d', 'numeric', '', false,
                'Configure the VLAN PC port priority, it ranges from 0 (default) to 7.',
            ],
            'yealink_vlan_pc_id' => [
                '9e548866-cf99-410e-a568-4c0a4519bd73', 'numeric', '', false,
                'Configure the PC VLAN ID, it ranges from 0 to 4094, the default value is 1.',
            ],
            'yealink_vlan_pc_enable' => [
                '1ef6e253-b80b-45f1-83d6-c301ee6a78a3', 'boolean', '', false,
                'PC port VLAN enable Set 1 = ON 0 = OFF.',
            ],
            'yealink_lock_enable' => [
                'fe946865-b2a4-47a0-92f7-9b2b879be8ef', 'boolean', '0', false,
                'Configure the keypad lock type; 0-Disabled (default), 1-Enable. If needing remove pin lock, set value=0 and enabled=true, reprovision. Then you can set enabled=false and reprovision again for full removal and disablement.',
            ],
            'yealink_lock_key_type' => [
                'c9020c9e-ffb8-4755-9bf8-e3c9344cd129', 'numeric', '0', false,
                'Configure the keypad lock type;0-All Keys(default), 1-Function Key, 2-Menu Key',
            ],
            'yealink_lock_pin' => [
                'd3ebfed3-13a8-44b6-bed9-6eaeb6ba7bf6', 'numeric', '123', false,
                'Configure the unlock password for the phone. The default value is 123.',
            ],
            'yealink_emergency_number' => [
                'b4e7451c-ff42-4269-8404-5434a6303013', 'text', '911,110,112', false,
                'Configure the emergency number, each separated by a comma. The default value is 911,110,112.',
            ],
            'yealink_lock_timeout' => [
                '76efe175-8701-4222-b022-552c43e647cf', 'numeric', '0', false,
                'Configures the interval (in seconds) to automatically lock the IP phone. It ranges from 0 to 3600, the default value is 0.',
            ],
            'yealink_summer_time' => [
                '1549a926-fcb5-4384-a237-83aa77170e5a', 'numeric', '2', false,
                'It configures Daylight Saving Time (DST) feature. 0-Disabled, 1-Enabled, 2-Automatic (default)',
            ],
            'yealink_dst_type' => [
                '2bcfc683-8731-4eb1-b79e-a4fb94ede2c9', 'numeric', '0', false,
                'It configures the Daylight Saving Time (DST) type. (It works only if “local_time.summer_time” is set to 1 (Enabled)). 0-DST by Date, 1-DST by Week',
            ],
            'yealink_enhanced_dss_keys' => [
                '0a86ac21-de2f-4a52-b6ee-3e9e63720214', 'boolean', '1', false,
                'enables customizing the functions of the DSS keys(line keys, programmable keys, and ext keys)and assign functions to custom soft keys.',
            ],
            'yealink_screensaver_wait' => [
                'e803d3d4-d58f-413b-be33-37b91d6b64b8', 'text', '6h', false,
                'Options: 1h, 2h, 3h or 6h, the default is 6h',
            ],
            'yealink_forward_always_on_code' => [
                '06f33638-df48-11eb-a35d-536492a496c1', 'text', '*72', false,
                '',
            ],
            'yealink_forward_always_off_code' => [
                '8250e104-df48-11eb-a35e-536492a496c1', 'text', '*73', false,
                '',
            ],
            'yealink_dnd_on_code' => [
                'fc337406-a3db-46ae-9d56-440bb514bb9f', 'text', '*78', false,
                '',
            ],
            'yealink_dnd_off_code' => [
                '21569457-b9b3-4c24-b631-4cc33fbe1bce', 'text', '*79', false,
                '',
            ],
            'yealink_udp_update_enable' => [
                '9e7091a9-6a1c-478c-9a4b-39dd93f19f94', 'numeric', '1', true,
                'Enable or disable the NAT keep-alive; 0-Disabled, 1-Default (default), 2-Option, 3-Notify',
            ],
        ];

        // Settings used by the D8xx, C520, C620, and PA1plus templates.
        $snomSettings = [
            'snom_time_zone' => [
                '13d07ee4-e887-4993-94ba-e0f9ce044eaf', 'text', 'USA-7', false,
                'https://service.snom.com/display/wiki/timezone',
            ],
            'snom_firmware_url' => [
                '9945982a-f366-11e9-a713-2a2ae2dbcce4', 'text', '', false,
                'Base URL for Snom Firmware. Download from https://service.snom.com/display/wiki/Deskphones+Firmware',
            ],
            'snom_firmware_c520' => [
                'ad583d79-3965-4c59-9e6d-6dea8ce28bbd', 'text', 'c520/C520-WiMi-1.2.0.6-0.img', false,
                'Filename of the C520 firmware',
            ],
            'snom_firmware_c620_base' => [
                '6d5e14af-3c69-4bfa-96b0-e39fc9d2ffa4', 'text', 'C620-base-0.4.1.3-0.img', false,
                'Filename of the C620 firmware',
            ],
            'snom_firmware_c620_speakerphone' => [
                'e4d65427-be29-40f9-9dd5-773a0fa17b43', 'text', 'C620-wlconf-0.4.1.5-0.img', false,
                'Filename of the C620 speakerphone firmware',
            ],
            'snom_firmware_uxm' => [
                '9b64afb4-f367-11e9-81b4-2a2ae2dbcce4', 'text', 'snomUXM-2.1.1.bin', false,
                'Filename of the Expansion Module firmware. Download from https://service.snom.com/display/wiki/How+to+update+firmware+on+a+D3%2C+D7+Expansion+Module+-+UXM',
            ],
            'snom_update_policy' => [
                'd9ea738d-33a7-4bad-9768-fb4b1d1e7e8c', 'text', 'auto_update', false,
                'valid options are: auto_update, ask_for_update, settings_only, never_update. default is auto_update.',
            ],
            'snom_provision_url' => [
                'dd68783e-fbdb-423c-bf5f-7c32939e7979', 'text', '', false,
                'Use if provisioning url is different than the subdomain name url.',
            ],
            'snom_amp_gain' => [
                'be18017c-0d34-46b5-bf9c-5cb49c71e583', 'numeric', '1', true,
                'Enable or disable the amplifier gain. valid values: 0,1',
            ],
            'snom_speaker_volume' => [
                '4f5598a9-ee23-44da-a85b-ae2a51f25426', 'numeric', '8', true,
                'Speaker volume valid values: 0-15.',
            ],
            'snom_auto_answer_indication' => [
                'be0f9603-d99c-4829-9502-32bbdf975ff6', 'text', 'on', false,
                'If you want to become informed with an audible indication when an incoming call (intercom call too) is automatically answered by your phone, select “on”. valid values: on,off',
            ],
            'snom_multicast_listen' => [
                '880e655b-3c1b-497a-876b-365a94543e02', 'text', 'on', false,
                'If enabled, the phone receives RTP G.711 u-law (20 ms) packets sent to the given multicast addresses and plays them out. It can be used for listening, in handsfree mode, for streaming audio broadcasts or public announcements etc. valid values: on,off',
            ],
            'snom_require_prack' => [
                'c566132c-d63f-453f-97ad-f7140353ffde', 'text', 'off', true,
                'On - Required:100Rel and Prack will be send (if offered by opposite). Off - Required:100Rel and Prack wont be send (even if offered by opposite) valid values: on,off',
            ],
            'snom_send_prack' => [
                '70f81d3c-d480-4602-a73f-66fa0707d6f6', 'text', 'off', true,
                'Enables/Disables sending Supported:100Rel and by this whether early-dialogs by PRACK will be offered. valid values: on,off',
            ],
            'snom_language' => [
                'c85c9b44-c56e-4aac-aa88-98663771645a', 'text', 'English', true,
                'Sets the default display-language on snom-phones. See https://service.snom.com/display/wiki/language',
            ],
            'snom_ntp_server' => [
                '974bad52-b793-4901-ae7d-8bfb561970f5', 'text', '0.pool.ntp.org', false,
                'Sets the ntp server on snom-phones.',
            ],
            'snom_tone_scheme' => [
                'ad42166c-af84-46bb-b4f4-8d18eceaf65d', 'text', 'USA', false,
                'Sets the tone scheme on snom-phones. See https://service.snom.com/display/wiki/tone_scheme',
            ],
            'snom_dialtone_on_hold' => [
                '4c02c034-bd50-45a8-9205-15c9fcb0704d', 'text', 'false', true,
                'New dialtone when the hold is pressed.',
            ],
            'snom_provision_timer_seconds' => [
                '10d7e528-d3ca-495c-bfdc-7969d3235601', 'numeric', '0', false,
                'If a value greater than 0 is set (=number of seconds) the phone configuration will be requested from the setting server after the time has elapsed.',
            ],
            'snom_dhcp' => [
                '32324f5e-e476-48e3-b658-b5d6e08337cb', 'text', 'on', false,
                'Force enabling or disabling DHCP. (on=Enabled or off=Disabled)',
            ],
        ];

        // Defaults consumed by the bundled Flyingvoice provisioning templates.
        $flyingvoiceSettings = [
            'flyingvoice_provision_url' => [
                'd4dc5b68-fb6d-4d31-9e9b-490db1b66147', 'text', '', false,
                'Provisioning URL for Flyingvoice',
            ],
            'flyingvoice_time_zone' => [
                '890057f0-d68c-42d2-b0b0-3ebe9874b12f', 'text', '-5', false,
                'Time zone ranges from -11 to +12',
            ],
            'flyingvoice_time_format' => [
                '5466c69f-457c-493e-8a11-d9ba86caf1c7', 'numeric', '1', false,
                '0-12 Hour, 1-24 Hour',
            ],
            'flyingvoice_date_format' => [
                '4c7f4041-ab1e-4c5c-8e23-080e9a066241', 'numeric', '3', false,
                '0-WWW MMM DD (default), 1-DD-MMM-YY, 2-YYYY-MM-DD, 3-DD/MM/YYYY, 4-MM/DD/YY, 5-DD MMM YYYY, 6-WWW DD MMM',
            ],
            'flyingvoice_rport' => [
                '39c1b559-18d5-4b23-b0e1-477fdc137507', 'boolean', '1', true,
                'Enable or disable the NAT Rport. 0-Disabled (default), 1-Enabled.',
            ],
            'flyingvoice_session_timer' => [
                'e0e76447-4efe-43bc-b7ba-29911629748e', 'boolean', '0', true,
                'SIP Session Timers',
            ],
            'flyingvoice_retransmission' => [
                '71184546-0f2f-44b6-8d43-06e632e09363', 'boolean', '0', true,
                'Retransmission',
            ],
            'flyingvoice_srtp_encryption' => [
                'ffc10cd2-295a-40eb-8b66-b0228dbdfd13', 'numeric', '0', true,
                '0=Disabled, 1=Optional, 2=Compulsory',
            ],
            'flyingvoice_call_waiting' => [
                'ce610423-994b-4fe2-81a5-cdcff46b5a69', 'numeric', '1', true,
                'Call Waiting 1=enabled 0=disable',
            ],
            'flyingvoice_direct_pickup_enable' => [
                '6fe9f03d-8300-4a1a-91c0-8a44f6a24296', 'boolean', '1', true,
                'Direct Pickup 0-Disabled, 1-Enabled (default)',
            ],
            'flyingvoice_outbound_proxy_fallback_interval' => [
                '31e87d85-7c25-45ed-8012-29e082c4088f', 'numeric', '3600', false,
                'Integer from 0 to 65535',
            ],
            'flyingvoice_rfc2543_hold' => [
                'f1591ec2-9586-4861-902b-3a12d380be19', 'numeric', '0', false,
                'Default 0',
            ],
            'flyingvoice_trust_ctrl' => [
                '2a00b1d6-9389-4810-8731-5728ccf628e0', 'numeric', '1', true,
                '(0-Disabled;1-Enabled)',
            ],
            'flyingvoice_direct_ip_call_enable' => [
                'f730b0c2-6903-455c-81fe-99d2be78c8ba', 'numeric', '0', true,
                '0-Disabled, 1-Enabled',
            ],
            'flyingvoice_missed_call_power_led_flash_enable' => [
                'fc33f376-3d95-4ccc-86d8-38d271924859', 'numeric', '0', false,
                '0-Disabled:power indicator LED is off, 1-Enabled:power indicator LED is solid red',
            ],
            'flyingvoice_voice_mail_popup_enable' => [
                '6de28537-8f9e-4415-bf1d-5823fc5215b3', 'numeric', '0', false,
                'Display Voice Mail Popup',
            ],
            'flyingvoice_missed_call_popup_enable' => [
                'bf8dc43e-364f-4f1f-b403-a66f68f4ab5a', 'numeric', '0', false,
                'Display Missed Call Popup',
            ],
            'flyingvoice_cid_source' => [
                '6d87fbc2-b6eb-466c-b0f3-301ec0ec3e3d', 'numeric', '2', true,
                'The type of SIP header(s) to carry the caller ID; 0-FROM, 1-PAI 2-PAI-FROM (default), 3-PRID-PAI-FROM, 4-PAI-RPID-FROM, 5-RPID-FROM, 6-Preference',
            ],
            'flyingvoice_dtmf_type' => [
                '21f2b13e-218b-4464-b1c4-38ac2560a0cd', 'numeric', '1', true,
                '0-INBAND, 1-RFC 2833 (default), 2-SIP INFO, 3-RFC2833 + SIP INFO',
            ],
            'flyingvoice_sip_listen_port' => [
                '85fd4e1a-5147-4b17-9293-06e5eaa1fc09', 'numeric', '5060', false,
                '5060 default',
            ],
            'flyingvoice_firmware_url' => [
                'c555d265-38b0-4045-9940-e0e6d8831353', 'text', '', false,
                'Base URL of the server hosting Flyingvoice firmware.',
            ],
            'flyingvoice_network_vpn_enable' => [
                'db870a88-0f26-483a-aa81-bc462d29fc26', 'boolean', '1', false,
                '(0-Disabled;1-Enabled)',
            ],
            'flyingvoice_openvpn_url' => [
                '3d32be82-873b-4d7d-92c2-ddb2eb6bd8bd', 'text', 'https://replace-this.url/openvpn.tar', false,
                '(URL within 511 characters)',
            ],
            'flyingvoice_ip_address_mode' => [
                '73321c8f-1c7d-4569-9c7d-aabea50d3fc6', 'numeric', '0', true,
                'IP Address mode 0-ipv4, 1-ipv6, 2-ipv4&ipv6',
            ],
            'flyingvoice_lldp_enable' => [
                'e60da254-993d-45f7-aa30-a83f74160684', 'boolean', '0', false,
                'LLDP 0-Disabled, 1-Enabled',
            ],
            'flyingvoice_cdp_enable' => [
                'bac5f772-ce1f-4e61-85a9-a409250ffe3c', 'boolean', '0', false,
                'CDP 0-Disabled, 1-Enabled',
            ],
            'flyingvoice_feature_key_sync' => [
                '22f735ac-9d5b-4b01-b881-d92fb8b7b6fb', 'boolean', '0', true,
                'Enable or disable the feature key synchronization; 0-Disabled (default), 1-Enabled',
            ],
            'flyingvoice_remote_phonebook_1_name' => [
                '5ed9a8b4-e42f-458a-8678-ea3b1fcdf594', 'text', 'Personal', true,
                'Remote Phonebook Users on Flyingvoice',
            ],
            'flyingvoice_remote_phonebook_2_name' => [
                '83b5e672-ebf9-4637-8e15-a3c54f09df78', 'text', 'Global', true,
                'Remote Phonebook Groups on Flyingvoice',
            ],
            'flyingvoice_remote_phonebook_3_name' => [
                'c6c6ed5b-7e5d-4951-84b0-2e0d7ae95503', 'text', 'Local', true,
                'Remote Phonebook Extensions on Flyingvoice',
            ],
            'flyingvoice_dsskey_transfer_mode' => [
                '7160edf8-0f88-4679-80fa-1900323df269', 'numeric', '2', true,
                'DSS key transfer mode: 0-Display Number, 1 Attended Transfer, 2 Blind Transfer (default).',
            ],
            'flyingvoice_transfer_semi_attended' => [
                '2960fdcb-4f31-4ca9-94b8-5982bac6214b', 'numeric', '1', true,
                '0-Disabled, 1-Enabled (default). Enable or disable the transferee to display the missed call prompt when receiving a semi_attended transfer call.',
            ],
            'flyingvoice_trust_certificates' => [
                '88736c5c-df21-4172-90b0-9b9a3555ec21', 'text', 'false', true,
                'Required trusted certificate for provisioning.',
            ],
            'flyingvoice_codec_opus_enable' => [
                'baf1a63a-01d3-44f6-b332-e793af0232f7', 'boolean', 'true', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g723_63_enable' => [
                '9ef9aabb-e356-4723-830b-dac779a1be1e', 'boolean', 'true', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g722_enable' => [
                'cc79e9de-4f89-486e-935e-9d02a574e36c', 'boolean', 'true', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g723_53_enable' => [
                'c87b1e11-8825-46b4-8baf-d658e127c695', 'boolean', 'true', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g729_enable' => [
                '2abb8b58-c00c-4d14-ab42-1dd14b76ffa4', 'boolean', 'true', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_pcma_enable' => [
                '3858b9cc-d006-4860-8b31-5a827c183cda', 'boolean', 'true', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_pcmu_enable' => [
                '546a5f92-3887-45ba-ba3a-9cfab55542d8', 'boolean', 'true', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_iLBC_enable' => [
                'fa12f54a-7df4-4d00-9dd2-78ad7d3ae2b5', 'boolean', 'true', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g726_32_enable' => [
                '1824fce2-be0b-4299-8293-24a2f2bf0d15', 'boolean', 'true', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_opus_priority' => [
                '07256172-8d66-4e7d-9f29-6b13cb33b60d', 'numeric', '13', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g723_53_priority' => [
                '5a4d9569-86b8-4dd7-9c9e-e216f547ad08', 'numeric', '5', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g729_priority' => [
                'df6b8419-aa13-43c5-b83a-0018d94e0faf', 'numeric', '3', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_pcmu_priority' => [
                'baab7270-a564-428b-a0bd-15316868ff9c', 'numeric', '1', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_pcma_priority' => [
                '90dd21a4-01a5-40c1-9a4e-6ecfc0f484ec', 'numeric', '2', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g723_63_priority' => [
                'c408e8b2-7120-4484-a595-2071fbc26b42', 'numeric', '6', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g722_priority' => [
                'e7e5e650-ef8a-466d-b8dd-47438aeaaeda', 'numeric', '4', true,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_iLBC_priority' => [
                '8fdabbb2-883b-45b0-94e2-c3f18a1e0d2f', 'numeric', '7', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_codec_g726_32_priority' => [
                '1f910548-8d68-4d9e-83e5-93904c805228', 'numeric', '10', false,
                'Set to enable or disable the selected Flyingvoice codec.',
            ],
            'flyingvoice_usb_record_enable' => [
                'b757b5e0-04e5-45c2-a59c-049bb1df5255', 'numeric', '0', true,
                'Set 1 = ON 0 = OFF.',
            ],
            'flyingvoice_inter_digit_time' => [
                '804608c3-55b5-432a-a558-20884d7b8d91', 'numeric', '4', true,
                '#Configure the time (in seconds) the phone automatically dials out the dialed digits. It ranges from 1 to 14, the default value is 4.',
            ],
            'flyingvoice_security_default_ssl_method' => [
                '947c6f97-b4ea-42f1-96d3-9038443f0f83', 'numeric', '3', true,
                'Configures the TLS version to use. 0-TLS 1.0 only, 3-SSL V23 automatic negotiation with the server, 4-TLS 1.1 only, 5-TLS 1.2 only, Default 3',
            ],
            'flyingvoice_vlan_cos' => [
                '1923c1f3-862b-437b-b808-8ad6aa84f970', 'numeric', '', false,
                'Configure the Internet VLAN priority, it ranges from 0 (default) to 7.',
            ],
            'flyingvoice_vlan_id' => [
                '64b8a209-dc1f-40ce-9f1a-0cabb8b8a030', 'numeric', '', false,
                'Configure the Internet port VLAN ID, it ranges from 0 to 4094, the default value is 0.',
            ],
            'flyingvoice_vlan_enable' => [
                '696e4acc-510f-4b56-850d-f1be10da4980', 'boolean', '', false,
                'Internet port VLAN enable Set 1 = ON 0 = OFF.',
            ],
            'flyingvoice_vlan_pc_cos' => [
                '80d0885a-4488-4145-968c-ee98bd83e8e3', 'numeric', '', false,
                'Configure the VLAN PC port priority, it ranges from 0 (default) to 7.',
            ],
            'flyingvoice_vlan_pc_id' => [
                '4aec3d25-9cce-4c78-9bc8-d5a0d0517ace', 'numeric', '', false,
                'Configure the PC VLAN ID, it ranges from 0 to 4094, the default value is 1.',
            ],
            'flyingvoice_forward_always_on_code' => [
                '34c38d01-e419-4640-acf7-c36e3cab091d', 'text', '*72', false,
                '',
            ],
            'flyingvoice_forward_always_off_code' => [
                '98d9de3d-2efe-4c43-88a4-16683f9820c0', 'text', '*73', false,
                '',
            ],
        ];

        foreach ([
            'fip10' => ['db7c983e-5a66-4b92-84e2-8699160d340f', 'FIP10-FVUI_V0.5.32.3_202105111814_RC.bin', 'FIP10/FIP10P'],
            'fip11c' => ['95918ea8-763b-4f6c-b756-03e6dff55e2a', 'FIP11C-FVUI_V0.5.32.3_202105111814_RC.bin', 'FIP11C/FIP11CP'],
            'fip12wp' => ['8c1db35d-0c82-4ab5-af83-3faf22c51778', 'FIP12WP-FVUI12_V0.5.7_202012041402_RC.bin', 'FIP12WP'],
            'fip13g' => ['1696ac12-8d83-4cde-8d42-3720a7eea665', 'FIP13G-FVUI_V0.5.32.3_202105111814_RC.bin', 'FIP13G'],
            'fip14g' => ['69fe61ff-d21c-4fa9-a6a9-f4ab1cdb4485', 'FIP14G-FVUI_V0.5.32.3_202105111814_RC.bin', 'FIP14G'],
            'fip15g' => ['641db839-f61a-4f09-a5b3-57e907baacb0', 'FIP15G-FVUI_V0.5.32.3_202105111814_RC.bin', 'FIP15G'],
            'fip16' => ['b53faa9b-62db-407e-8f04-2e38bec9de18', 'FIP16-FVUI16_V0.5.15.4_202102231619_RC.bin', 'FIP16'],
            'fip16plus' => ['aca8973f-2825-4c14-85c2-1360664012b1', '', 'FIP16Plus'],
            'p10' => ['0b6da5ab-8b0c-4598-822a-23b0d7906d75', '', 'P10/P/G'],
            'p10w' => ['e28c8ffc-82b9-4c90-8432-cdac3e86904b', '', 'P10W'],
            'p10lte' => ['8fc01356-71e5-11ed-a39b-000c29a55d69', '', 'P10lte'],
            'p11' => ['a02032a8-71e5-11ed-b7ea-000c29a55d69', '', 'P11/P/G'],
            'p11w' => ['3938d3c6-a1da-4214-86d5-d0520b904e60', '', 'P11W'],
            'p11lte' => ['40a6eb43-f15c-4ba4-80c0-71816b493b0c', '', 'P11LTE'],
            'p20' => ['a640adc9-83c6-4072-b20a-7bd6b0d5d81d', '', 'P20/P/G'],
            'p20w' => ['505eb94c-8a74-4f6c-b680-30f0514d286a', '', 'P20W'],
            'p21' => ['63a4118b-175c-499a-a775-02762396b385', '', 'P21/P'],
            'p21w' => ['bcce7a02-401f-4c8a-b787-e31f3c45bc58', '', 'P21W'],
            'p22' => ['35d73d76-4dc3-4053-9d75-a0ba5512f346', '', 'P22P/G'],
            'p23g' => ['b37e20f8-9317-40d3-b3df-834d42cb3465', '', 'P23G'],
            'p23gw' => ['8ba69e8e-e816-4171-bb8d-f99abe9d9a4f', '', 'P23GW'],
            'p24gw' => ['6d77d684-c652-43b1-a85b-33fea8379e20', '', 'P24GW'],
            'p33' => ['5a57281e-a285-440d-be27-145b3cebe53b', '', 'P33/P/G'],
            'p53' => ['727518ee-d00b-4140-a12f-67a5068335f8', '', 'P53'],
            'p54' => ['7e0870f7-0a92-4aa5-b191-f0ae1f7f1de4', '', 'P54'],
            'p55' => ['eb451f04-539b-451b-b7a6-c14f36f1c7ca', '', 'P55'],
            'p57' => ['47ed8de1-cc14-427c-a2be-6022f1099901', '', 'P57'],
            'p58' => ['57726aa3-118b-4e53-bade-4cfee9b2cb8e', '', 'P58'],
            'p510' => ['3e3e9229-3c3c-40c8-86aa-4b2b9d31ae57', '', 'P510'],
            'i86box' => ['00759459-942e-4885-8d0d-bfdbdf1df98a', '', 'i86Box Series'],
            'imetalbox' => ['77b75510-ec76-4370-b617-3b8652695691', '', 'iMetalBox Series'],
            'audiokit' => ['dda30a6f-7698-4bda-bb52-4610736adddc', '', 'audioKit Series'],
        ] as $model => [$uuid, $filename, $label]) {
            $flyingvoiceSettings["flyingvoice_firmware_$model"] = [
                $uuid, 'text', $filename, true, "Filename of the $label firmware ROM",
            ];
        }

        foreach ([
            1 => ['612d8c27-8926-4023-b9f5-813d08ad3a21', 'b7955a2f-c760-4b62-84ef-a4f7acdca47b'],
            2 => ['56a2ef9a-170f-434c-99f1-0757ee16cd1a', '86382dce-b946-47b5-ad45-78afc02cd656'],
            3 => ['139bd035-ef07-41c1-844b-12516c3ba5e3', '955a2151-d7df-46fa-8fb4-bdc4f2b9ced3'],
            4 => ['8382a914-d26c-4b02-9c74-dc88c95df4ea', '22e2477b-4f86-4147-8c58-164ebd124b83'],
            5 => ['a0362d6d-17ec-419f-95c8-ffad1b0b8612', '7f1752b1-fd64-4ddb-b792-ebda08591a6c'],
            6 => ['6f722052-674f-407d-a075-7a0600d96bde', 'e1132c81-deea-4879-93bf-a1c72c5a68a9'],
            7 => ['b64db5e7-1393-4fb9-8aeb-10c527ee201c', 'ac013695-d637-4b0a-9287-e2d5779d1d4a'],
            8 => ['418ed154-2c12-4f74-9d6a-b8ef03630d6e', 'e9a81a58-4667-4d90-8c76-53cc826bc543'],
            9 => ['1f649fb8-5e63-44e7-87ab-11bfd50eb49b', 'cb72561b-3fdf-41ba-a30e-17b2bd7fd9b5'],
            10 => ['a08e69f9-b1e1-40f1-84a9-1a046f83d283', '814c50cc-1da5-41f4-8a9d-5805e0f060f3'],
        ] as $slot => [$textUuid, $fileUuid]) {
            $flyingvoiceSettings["flyingvoice_ring_text_$slot"] = [
                $textUuid, 'text', (string) $slot, true, 'Text to match in the Alert-Info header.',
            ];
            $flyingvoiceSettings["flyingvoice_ring_file_$slot"] = [
                $fileUuid, 'text', "Ring{$slot}.wav", true, "Ringtone for Alert-Info slot $slot.",
            ];
        }

        // Grandstream settings used by the native and legacy provisioning paths.
        $grandstreamSettings = [
            'grandstream_call_waiting' => [
                'bf083e2c-ad73-48ba-a981-9e1c92b2554e', 'text', '0', true,
                'Call Waiting 0-default, 1-enabled, 2-disable.',
            ],
            'grandstream_gxp_time_zone' => [
                '3a8841f3-e1c0-4eb1-abd3-068a3e3701a5', 'text', 'auto', true,
                'See provision profile for codes.',
            ],
            'grandstream_check_sip_user_id' => [
                'bce5c360-ec90-468b-9bed-aa5ceabfe87d', 'text', '1', true,
                'GXV Android phones - fix auto-ring bug.',
            ],
            'grandstream_config_server_path' => [
                '4965e699-65a2-4309-b30c-6c6aae9c5e60', 'text', 'https://server.yourdomain.com/app/provision', false,
                'Location to use for Grandstream provisioning configuration.',
            ],
            'grandstream_dns_mode' => [
                '87895c98-10a1-44db-a6cc-db7ae0eb70d1', 'numeric', '1', false,
                'DNS Mode 0=A; 1=SRV; 2=NAPTR/SRV;',
            ],
            'grandstream_firmware_path' => [
                '1d1d4b7c-2cd2-474b-8cdf-8f5b8842a9e5', 'text', '', false,
                'Base URL for the server hosting Grandstream firmware.',
            ],
            'grandstream_lan_port_vlan' => [
                'daeec650-12ab-47b7-a079-d274beee66f5', 'numeric', '0', true,
                'Default VLAN for phone LAN port. Default 0 is disabled.',
            ],
            'grandstream_pc_port_vlan' => [
                '5200174e-b644-438f-a2f8-b721ee052cea', 'numeric', '0', true,
                'Default VLAN for phone PC port.',
            ],
            'grandstream_ldap_base_dn' => [
                'a3adbb11-4e9f-4a56-86f8-0fefa5fb8c1d', 'text', 'dc=mydomain,dc=com', false,
                'Base DN',
            ],
            'grandstream_ldap_display_name' => [
                '2d820643-b2ad-4824-946e-540d800ebd82', 'text', 'givenName sn title', false,
                'Which named attributes to display on device.  Must be pulled in through grandstream_ldap_name_attr.',
            ],
            'grandstream_ldap_mail_attr' => [
                '108f9c23-d44b-41f0-b332-ef9d586ecb8d', 'text', 'mail', false,
                'Mail attribute returned to phone',
            ],
            'grandstream_ldap_mail_filter' => [
                'a8acdbb0-98de-48d6-9d6d-1f7961a50a6b', 'text', '(mail=%)', false,
                'Search filter for mail lookups',
            ],
            'grandstream_ldap_name_attr' => [
                '3f1fa270-7a73-41b0-8210-8a9e9295f658', 'text', 'givenName sn title mail', false,
                'The NAME attributes returned in the LDAP search result available to device',
            ],
            'grandstream_ldap_name_filter' => [
                '72b87ed4-588c-4706-a221-e15d5fcaa79d', 'text', '(cn=%)', false,
                'Search filter for name lookups',
            ],
            'grandstream_ldap_number_attr' => [
                '902d7bd7-4040-4082-a6ab-737f5f6e76a0', 'text', 'telephoneNumber mobile homePhone', false,
                'Number attributes returned to the phone.',
            ],
            'grandstream_ldap_number_filter' => [
                '7f123561-b35f-475b-b3c7-202df5be63b6', 'text', '(|(telephoneNumber=%)(homePhone=%)(moblie=%))', false,
                'Search filter for number lookups.',
            ],
            'grandstream_ldap_password' => [
                '33728232-dd89-4e30-8bc9-379891f2696b', 'text', 'super-secret', false,
                'Ldap bind user password.',
            ],
            'grandstream_ldap_server' => [
                '614745a2-2441-48f7-a62d-e0dc098c7db0', 'text', 'mydomain.com', false,
                'Ldap server host name',
            ],
            'grandstream_ldap_user_base' => [
                'c5d91dcd-cc74-4bc9-a3a8-e3b8ee5bd1a6', 'text', 'ou=users,dc=mydomain,dc=com', false,
                'Ldap base for users.',
            ],
            'grandstream_ldap_username' => [
                '35dfa15a-1bfb-43e1-ba91-79c78dc89f04', 'text', 'cn=pbxadmin,dc=mydomain,dc=com', false,
                'Ldap server bind username',
            ],
            'grandstream_nat_traversal' => [
                'c1411d05-8f55-4bbf-96e8-6ab8cbb77bb5', 'numeric', '0', true,
                'NAT Traversal. 0 - No, 1 - STUN, 2 - keep alive, 3 - UPnP, 4 - Auto, 5 - VPN',
            ],
            'grandstream_phonebook_download' => [
                '8f4cea83-f4fd-4f21-948a-9f434b46b286', 'numeric', '0', true,
                '0 - Disabled, 1 - Enabled, use HTTP, 2 - Enabled, use TFTP, 3 - Enabled, use HTTPS. Default is 0',
            ],
            'grandstream_phonebook_download_interval' => [
                'f7bf7fb8-5d2a-46a8-b218-32826c29fd53', 'numeric', '720', true,
                '0=disabled, 5-720 minutes',
            ],
            'grandstream_phonebook_xml_server_path' => [
                '66c37aae-8381-460d-bac3-d08fea5d3217', 'text', 'mydomain.com/app/provision/', true,
                'Grandstream Phonebook Server Path - NOTE template adds MAC on the end of this if contact_grandstream is enabled.  This also requires nginx rewrite rules for phonebook.xml',
            ],
            'grandstream_qos_rtp' => [
                '00f51316-4405-4450-b619-12e0b2594e1a', 'text', '5', false,
                'Layer 2 QoS 802.1p Priority Value for RTP media',
            ],
            'grandstream_qos_sip' => [
                '4e1e89b8-f114-4580-944a-2537eebb0915', 'text', '3', false,
                'Layer 2 QoS 802.1p Priority Value for SIP signaling',
            ],
            'grandstream_sip_only_known_servers' => [
                'be807a0d-d939-484a-b34a-5605c28b7e11', 'text', '1', true,
                'GXV Android phones - fix auto-ring bug.',
            ],
            'grandstream_stun_server' => [
                '40435232-cdc7-412a-8927-892f2bd44bda', 'text', 'nat-a.gdms.cloud', false,
                'STUN server for NAT traversal.  Default is nat-a.gdms.cloud',
            ],
            'grandstream_validate_incoming_sip' => [
                '6dbe4a02-33a3-4c1d-9145-0b8d6a5b8c81', 'text', '1', true,
                'GXV Android phones - fix auto-ring bug.',
            ],
            'grandstream_wallpaper_url' => [
                '0971caf6-679a-4442-a16f-e729f2f402d7', 'text', 'https://mydomain.com/files/wallpaper.jpg', false,
                'Wallpaper Image JPEG 480x272 16-bit depth dithered',
            ],
            'grandstream_dial_plan' => [
                'f7f352d2-a3f0-4ea3-b013-8856404b66a4', 'text', '{\\+x+|x+|*x+|*++|\\p\\a\\r\\k\\+*x+|\\p\\a\\r\\k\\+x+|\\f\\l\\o\\w\\+*x+|**x+}', true,
                'Define the digits that are allowed to be called.',
            ],
            'grandstream_headset_type' => [
                '5bc527d0-6f83-403b-a6c0-574540cfa9a6', 'numeric', '1', false,
                'Headset Type. 0 - Normal, 1 - Plantronics EHS. Default is 0',
            ],
            'grandstream_headset_key_mode' => [
                '522ee640-5e24-4058-95ed-605bd982ec33', 'numeric', '1', false,
                'HEADSET Key Mode. 0 - Default Mode, 1 - Toggle Headset/Speaker. Default is 0',
            ],
            'grandstream_headset_ring' => [
                'c245a640-9caa-472a-9e5a-f2f0392c40ff', 'numeric', '0', true,
                'Always Ring Speaker. 0 - No, 1 - Yes both, 2 - Yes Speaker Only. Default is 0',
            ],
            'grandstream_fxs_enabled' => [
                '5d68ccaa-34c3-46f4-8ba5-d105e135a073', 'numeric', '0', true,
                'Enable FXS (TR-069) (0 - No, 1 - Yes, default is Yes',
            ],
            'grandstream_syslog_server' => [
                '0f1062d5-d262-4444-a8cb-a48faa4ce580', 'text', '', false,
                'Syslog Server (name of the server, max length is 64 characters)',
            ],
            'grandstream_syslog_level' => [
                '4f234e60-5653-4d4a-bac5-07135ea0549c', 'numeric', '0', false,
                'Syslog Level. 0 - NONE, 1 - DEBUG, 2 - INFO, 3 - WARNING, 4 - ERROR. Default is 0',
            ],
            'grandstream_send_sip_log' => [
                '8e42975d-fe62-4e5a-8115-5a8bdb6ae2bd', 'numeric', '0', false,
                'Send SIP Log. 0 - Do not send SIP log in Syslog, 1 - Send SIP log in Syslog if configured and set to DEBUG level. Default is 0',
            ],
            'grandstream_srtp' => [
                'af73fb5c-8ded-4ee0-bd11-97f14f06f3c3', 'numeric', '0', true,
                'SRTP Mode. 0 - Disabled, 1 - Enabled but not forced, 2 - Enabled and forced, 3 - Optional. Default is 0',
            ],
            'grandstream_account_ring_tone_1' => [
                '37bb9332-5261-4826-b675-0fd4b836bb98', 'numeric', '0', false,
                'Account Ring Tone. 0 - system ring tone, 1 - custom ring tone 1, 2 - custom ring tone 2, 3 - custom ring tone, 4 - silent. Default is 0',
            ],
            'grandstream_fax_mode' => [
                '513f981f-3954-4bbd-a311-8ea134fe0818', 'numeric', '1', true,
                'FAX Mode. 0 - T.38 (Auto Detect), 1 - Pass Through.',
            ],
            'grandstream_ring_timeout' => [
                'e19a93ab-4b14-4167-8619-5ffedbf34868', 'numeric', '60', true,
                'Ring Timeout (in seconds). Default is 60 (30-3600)',
            ],
            'grandstream_ip_address_mode' => [
                '82b7076b-e596-49e8-b535-af86e21e0453', 'numeric', '0', true,
                'IP Address Mode. 0 - DHCP, 1 - Static IP, 2 - PPPoE. Default is 0',
            ],
            'grandstream_speaker_ring_volume' => [
                '6ab26457-fcc8-414e-8ac5-ae681f114974', 'numeric', '5', true,
                'Number: 0-7. Default is 5.',
            ],
            'grandstream_feature_key_sync' => [
                '6f3f3390-2b69-4898-a4d9-e62249d58d58', 'numeric', '0', true,
                'Enabled: 1, Disabled: 0  Defaults to 0. Valid for firmware higher than 1.0.9.202 for the GXP series and all firmwares GRP phones.',
            ],
            'grandstream_wifi_enable' => [
                'a6c84c0b-a7f1-4457-8afb-b64af601597d', 'boolean', '', false,
                'Configure the WiFi radio on supported phones. If disabled allow the device to manage itself',
            ],
            'grandstream_wifi_essid' => [
                'f7fdbe09-0d4a-4d06-b70b-e25cdf1b3376', 'text', '', true,
                'Configure the WiFi ESSID on supported phones',
            ],
            'grandstream_wifi_password' => [
                '2edaa516-d87e-410f-8ddc-1cc468dabd2e', 'text', '', true,
                'Configure the WiFi password on supported phones',
            ],
            'grandstream_wifi_hidden_security' => [
                '7b525ca5-96ae-4104-ad6c-c929f85c30dc', 'text', 'None', true,
                'Configure the security to use when connecting to a hidden SSID. Valid values: None, WEP, WPA/WPA2_PSK, 802.1X_EAP',
            ],
            'grandstream_dhcp_option_override' => [
                '032e7e44-2f61-4d62-ba64-00199a51b4f6', 'numeric', '1', false,
                'Allow DHCP Option 43 and Option 66 to override server. 0 - No, 1 - Yes, 2 - Prefer, fallback when failed. Default is 1. option 2 not on all phones',
            ],
            'grandstream_dhcp_option_additional_override' => [
                'b91d347a-4705-4798-92d4-a3a98916f330', 'numeric', '0', false,
                'Additional Override DHCP Option. 0 - None,  1 - Option 150,  2 - Option 160. Default is 0. option will be effective only when grandstream_dhcp_option_override is enabled',
            ],
            'grandstream_dhcp_option_override_sip_server' => [
                '12d023f4-9fdf-4f4b-830b-f311fcaa2503', 'numeric', '0', false,
                'Allow DHCP Option 120 to Override SIP Server. 0 - No, 1 - Yes. Default is 0',
            ],
            'grandstream_ipv_mode' => [
                '3addc91a-820c-4a97-8c95-d1b404eae8b2', 'numeric', '0', false,
                'Internet Protocol. 0 - Both, prefer IPv4, 1 - Both, prefer IPv6, 2 - IPv4 Only, 3 - IPv6 Only. Default is 0',
            ],
            'grandstream_dnssrv_transport' => [
                '643bd502-9052-45a8-9811-5d42669a4a89', 'numeric', '0', true,
                'SIP transport if dns/srv is selected.  Value options - udp, tcp, tls.  ',
            ],
            'grandstream_disable_active_mpk_page' => [
                '2aebb9db-ade3-4983-bffc-a53be0ad30d2', 'numeric', '0', true,
                'Disable Active MPK Page. 0 - No, 1 - Yes. Default is 0',
            ],
            'grandstream_dhcp_time_zone' => [
                '06e28a20-25ed-484f-b385-a64361c9aed1', 'numeric', '0', true,
                'Allow DHCP server to set Time Zone. 0 - No, 1 - Yes',
            ],
            'grandstream_idle_mute_function' => [
                'db6bf37d-b240-4cd9-91d3-bf326a4d8462', 'numeric', '0', true,
                'Mute Key Functions While Idle. 0 - DND, 1 - Idle Mute, 2 - Disabled. Default is 0',
            ],
            'grandstream_idle_mute_function_old' => [
                'bba15ab9-fb7b-4551-b83c-101b968bef02', 'numeric', '0', true,
                'Enable Idle Mute. 0 - No, 1 - Yes. Default is 0',
            ],
            'grandstream_tr069_enable' => [
                'deef7015-8460-4e02-b986-3f2f2d804c76', 'numeric', '0', true,
                'Enable tr-069 provisioning for grandstream devices 0-disable, 1-enable',
            ],
            'grandstream_tr069_periodic_inform_enable' => [
                'bad2bcef-4117-4aa3-ad29-ffd2b6b832aa', 'numeric', '0', true,
                'enables the periodic enform enable interval 0-disable, 1-enable',
            ],
            'grandstream_missed_call_notification' => [
                'f6c06df3-1d62-4c1d-a10c-11ddd42e0dff', 'numeric', '0', true,
                'Enable Missed Call Notification. 0 - No, 1 - Yes. Default is 0',
            ],
            'grandstream_firmware_upgrade_protocol' => [
                'bc8725c3-29c7-4d99-ba4d-177070e6e398', 'numeric', '1', true,
                'Firmware Upgrade Via. 0 - TFTP,  1 - HTTP, 2 - HTTPS, 3 - FTP, 4 - FTPS. Default is 1.',
            ],
            'grandstream_onhook_dial_barging' => [
                '54222376-2427-4260-9553-c7c379fc9721', 'numeric', '1', true,
                'Onhook Dial Barging. 0 - Disabled, 1 - Enabled. Default is 1',
            ],
            'grandstream_enable_call_features' => [
                '00d3dc88-1f66-4cbb-81d1-5463e9c3dfa8', 'numeric', '0', true,
                'Enable Call Features.  0 - no, 1 - yes',
            ],
            'grandstream_dp750_use_standard_firmware_path' => [
                'e7dd2fb0-e4f0-4678-b886-d53bcd8cf6e1', 'boolean', '0', true,
                'look for Grandstream DP750 firmware in the same location as other grandstream firmwares (if false /dp750 will be suffixed to the path)',
            ],
            'grandstream_automatic_provisioning' => [
                '3fa4345b-f04d-475e-a85a-b341440dd677', 'numeric', '0', true,
                'if grandstream devices should automatically upgrade and reprovision themselves. 0 - no, 1 - every interval specified in minutes 2 - every day 3 - every week',
            ],
            'grandstream_system_ring' => [
                '71ea0f47-be10-4db3-ac25-d225369d9a12', 'text', 'f1=440,f2=480,c=200/400;', false,
                'System ring tone frequencies and cadence (P345). Grandstream default: f1=440,f2=480,c=200/400;. This is a tone pattern, not a ringtone number.',
            ],
        ];

        foreach ([
            1 => ['c175caec-fd16-426f-a135-4b254a983fa0', '0304ea35-7cab-4755-a654-80cca0359bd9'],
            2 => ['8c41ae46-c58a-498f-a863-9048f879ff91', '3efcac65-6aac-438d-af15-996c6ed82d60'],
            3 => ['cfe1b2b8-414c-426d-8046-accdfe916d46', 'ff646a6f-bde7-4804-831e-392dfab22c4c'],
            4 => ['546a23b2-f996-4163-935e-889136c54650', 'b961bd6d-76b0-496d-ab0c-06028d84d387'],
            5 => ['9daa6692-efb2-442e-8af6-7419575aa771', '4d840eb3-345b-4c9a-b07b-106031d5daad'],
            6 => ['06982cf9-e683-4bb8-a3c8-990063152bfd', 'bfd94422-15b1-40f7-ba21-2ec0a28091df'],
            7 => ['cfed0d3f-7ae9-4061-a09f-d10770953e03', '48ee1ad5-5b0d-4c60-8e1a-d18cf0a9dee7'],
            8 => ['73da25a6-096c-4674-a261-b5e188420a36', 'b7429f03-ecd7-4f4d-bee0-71bbb16b42e6'],
            9 => ['c87150d9-cb89-400e-a93f-a4d6f22d2f4b', '2ed68c05-b196-4c4f-8a78-74625ab87c28'],
            10 => ['41d69797-9028-4869-9936-eab8921db874', '4e6a634a-8cbc-4b6d-8e05-1e2901138bb9'],
        ] as $slot => [$nameUuid, $ringtoneUuid]) {
            $enabled = $slot <= 3;
            $grandstreamSettings["grandstream_distinctive_ringtone_name_$slot"] = [
                $nameUuid, 'text', $enabled ? "ring$slot" : '', $enabled,
                "Matching Incoming Caller ID. Matching Rule $slot. Also use grandstream_distinctive_ringtone_$slot",
            ];
            $grandstreamSettings["grandstream_distinctive_ringtone_$slot"] = [
                $ringtoneUuid, 'numeric', '5', $enabled,
                "Also use grandstream_distinctive_ringtone_name_$slot -1 - No Ringtone, 0 - system ring tone, 1 - custom ring tone 1, 2 - custom ring tone 2, 3 - custom ring tone 3, 4 - silent, 5 - Default Ringtone.",
            ];
        }

        // Settings for VVX, Trio 8800, Poly Edge E templates, and the cloud enrollment URL.
        $polycomSettings = [
            'polycom_provision_url' => [
                'b327130c-3e82-465a-9db2-f8f5cf801861', 'text', '', false,
                'Provision URL',
            ],
            'polycom_gmt_offset' => [
                '1752b247-873b-4d41-9846-b9df93efe8df', 'text', '', false,
                '3600 * GMT offset',
            ],
            'polycom_digitmap' => [
                '098b2abd-3af3-4104-8fba-fabf9573f925', 'text', '[*]xxxx|[2-9]11|0T|011xxx.T|[0-1][2-9]xxxxxxxxx|[2-9]xxxxxxxxx|[1-9]xxT|**x.T', false,
                'Digit Timeouts',
            ],
            'polycom_digitmap_timeout' => [
                'a6f7cd49-23a6-42c5-8e77-d1ebbd274884', 'text', '3|3|3|3|3|3|3|3', false,
                '',
            ],
            'polycom_call_waiting' => [
                '096ef50c-3ff4-4a1f-bc37-79876a7eb832', 'text', '1', true,
                'Call Waiting 1=enabled 0=disable',
            ],
            'polycom_calls_per_line_key' => [
                'ef6b4223-0361-4c69-ae02-98c1b6fb3ad6', 'text', '4', true,
                'Limit number of calls per line key.',
            ],
            'polycom_feature_key_sync' => [
                '6f3d254d-8dde-438d-b2a5-eac75d1a7db5', 'numeric', '0', true,
                'Feature Key Sync 1=enabled 0=disable',
            ],
            'polycom_softkey_do_not_disturb' => [
                'f65a2b0c-dbae-4ca0-aadc-93d9646b568f', 'numeric', '0', false,
                'DND Softkey 1=enabled 0=disable',
            ],
            'polycom_bluetooth_radio_on' => [
                'c927e677-61c8-45c6-b827-8d3811584090', 'numeric', '0', false,
                'Bluetooth Radio 1=enabled 0=disable (VVX 600)',
            ],
            'polycom_default_transfer_method' => [
                'deca02ea-2a9a-4741-90bd-ad4c1aa1bcbe', 'text', 'Consultative', true,
                ' Transfer method: Blind, Consultative',
            ],
            'polycom_provision_polling_enabled' => [
                '48ce4fef-e6bd-4be6-9c76-1590e8498408', 'numeric', '0', true,
                'Re-provision phone on a regular interval 0=disabled, 1=enabled',
            ],
            'polycom_power_saving_enable' => [
                '86510e7b-5db4-4048-9260-137aa31bc728', 'numeric', '1', true,
                'Power saving 1=enabled 0=disable',
            ],
            'polycom_provision_polling_time' => [
                'cb6e9966-a365-498d-929f-234f69cd7e2d', 'text', '03:00', true,
                'Adjust the time for reprovisioning a Polycom on a regular interval. Default is 03:00',
            ],
            'polycom_request_validation_request' => [
                'fc67522f-dd0b-499c-a18c-4fdd1513fc09', 'text', 'INVITE', true,
                'Request Validation Request - INVITE, ACK , BYE, REGISTER, CANCEL, OPTIONS, INFO, MESSAGE, SUBSCRIBE, NOTIFY, REFER, PRACK, UPDATE',
            ],
            'polycom_request_validation_method' => [
                '60ab694c-5335-44c4-aec1-499be63f0318', 'text', 'source', true,
                'Request Validation Method source, digest',
            ],
            'polycom_offhook_line_view_enabled' => [
                '09084b0b-40e5-4983-a760-7e7d191ea134', 'numeric', '1', true,
                'Line keys are visible when you try to transfer. 1=enabled 0=disabled',
            ],
            'polycom_log_upload_enabled' => [
                'db41288d-c75a-4005-b103-76e795885375', 'numeric', '0', true,
                'Polycom log upload. 0=Disabled - 1=Enabled.',
            ],
            'polycom_headset_mode' => [
                '09dad6aa-69b0-46d4-9b5f-5930d0af631b', 'numeric', '1', true,
                'Polycom headset memory mode 0=Disabled - 1=Enabled',
            ],
            'polycom_analog_headset_option' => [
                '2e8fdb67-a4e5-42ed-9ec9-440836b0c44e', 'numeric', '0', true,
                'Polycom EHS. 0=No EHS compatible headset, 1=Jabra,2=Plantronics,3=Sennheiser',
            ],
            'polycom_one_touch_voicemail' => [
                '947aa9ea-5769-4ef6-8c55-4144962359c5', 'numeric', '1', true,
                'One touch voicemail 0=Disabled - 1=Enabled ',
            ],
            'polycom_intercom_enable' => [
                '9009c13d-0bc4-4f58-b6c1-871ef0be0765', 'numeric', '1', true,
                'Intercom  0=Disabled - 1=Enabled ',
            ],
            'polycom_page_enable' => [
                '2981531f-85bb-482b-9522-d9ea94565576', 'numeric', '0', true,
                'Paging  0=Disabled - 1=Enabled ',
            ],
            'polycom_syslog_server' => [
                'afca201c-4a6b-4a1b-841e-7916c73da5d7', 'text', '', false,
                'Polycom syslog server',
            ],
            'polycom_syslog_transport' => [
                'ba2805bd-3c76-4ce2-b57a-30e5419f584d', 'numeric', '1', false,
                'None=0, UDP=1, TCP=2, TLS=3',
            ],
            'polycom_syslog_facility' => [
                '11b539c4-609f-4a22-8599-002ff24885d7', 'numeric', '16', false,
                'Syslog Facility 0 to 23',
            ],
            'polycom_syslog_renderlevel' => [
                '4549c711-c2dd-455a-8ecd-0742b5903d2d', 'numeric', '4', false,
                'Render Level 0 to 6',
            ],
            'polycom_syslog_prependmac' => [
                'f7291e23-cd85-4815-9d7a-9d7bcd7ab7da', 'numeric', '0', false,
                'Prepend mac to each line 0=Disabled - 1=Enabled ',
            ],
            'polycom_srtp_enable' => [
                '32810fb3-035a-4e45-9b68-126e7661199d', 'numeric', '0', true,
                'Enable SRTP 0=Disabled - 1=Enabled ',
            ],
            'polycom_softkey_forward' => [
                '5a832c3e-ac9e-4390-a41a-a30da68a4791', 'numeric', '1', true,
                'Forward key 1=enabled 0=disable',
            ],
            'polycom_srtp_offer' => [
                '4a9376ca-ab6b-4bf9-86a9-de8a9b95f477', 'numeric', '0', true,
                'Offer SRTP line 0=Disabled - 1=Enabled ',
            ],
            'polycom_srtp_require' => [
                '817fd6ce-fdf4-461c-9f77-5636440022c0', 'numeric', '0', true,
                'Require SRTP line 0=Disabled - 1=Enabled ',
            ],
            'polycom_cert_validation' => [
                '3b067a2a-20d0-4186-ba55-3dfb3c5f7409', 'numeric', '0', false,
                'Require SIP/TLS Cert Validation 0=Disabled - 1=Enabled ',
            ],
            'polycom_provision_cert_validate' => [
                '4f91f125-fb21-47ab-ba1a-ce12935681ef', 'numeric', '0', false,
                'Require Provisioning Cert Validation 0=Disabled - 1=Enabled ',
            ],
            'polycom_display_language' => [
                '5f80d126-eae1-41af-8c47-5d118ef7be50', 'text', '', true,
                'French_Canada, Portuguese_Portugal, DTGerman_Germany, Null (default) to US English.',
            ],
            'polycom_platform_profile_cipher_suite' => [
                '3de149e1-f61a-4d07-9bfe-177299dd625b', 'text', 'ALL:!aNULL:!eNULL:!IDEA:!MEDIUM:!LOW:!ADH:!LOW:!EXP:!DH:!AECDH:!PSK:!SRP:!MD5:!RC4:@STRENGTH', false,
                'Enter the cipher suites to use for TLS Platform Profile 1',
            ],
            'polycom_dns_server' => [
                'd8e53e24-fbb4-4cbd-bce1-dd793d92e789', 'text', '', false,
                'Set the primary server to which the phone directs DNS queries.',
            ],
            'polycom_dns_alt_server' => [
                '094f626b-5891-4a0c-a390-49c221fcb197', 'text', '', false,
                'Set the secondary server to which the phone directs DNS queries.',
            ],
            'polycom_diversion_header' => [
                'ba9ad978-5c38-467b-9630-f417690b1303', 'numeric', '0', true,
                '0 (default) - If set to 0, the diversion header is not displayed. 1 - If set to 1, the diversion header is displayed if received.',
            ],
            'polycom_keep_alive' => [
                '3351d37d-e9b8-4c5c-96e7-0f232893895c', 'numeric', '0', false,
                'The keep-alive interval in seconds.',
            ],
            'polycom_boot_server_option' => [
                '808a4cb8-054a-416a-b473-804b84822385', 'text', 'Default', false,
                'Default, Custom or Static',
            ],
            'polycom_lldp_enabled' => [
                '355b778a-1c6c-4ed4-ae7b-6db37b6f139a', 'numeric', '1', false,
                'Phone attempts to determine its VLAN ID and negotiate power through LLDP. 0 - disabled. 1 - enabled',
            ],
            'polycom_cdp_enabled' => [
                'b19aea7a-5f3e-455c-94fe-b6b4f895a7ca', 'numeric', '1', false,
                'phone attempts to determine its VLAN ID and negotiate power through CDP. 0 - disabled. 1 - enabled',
            ],
            'polycom_dhcp_vlan_discovery' => [
                '95a35bbe-3410-432a-b318-fbd6a490a56c', 'text', 'Fixed', true,
                'Disabled, Fixed or Custom',
            ],
            'polycom_softkey_newcall' => [
                'fc0c17d4-bd64-4523-ac16-4f3b3da181e9', 'numeric', '0', false,
                'Newcall Softkey 1=enabled 0=disable',
            ],
            'polycom_softkey_directories' => [
                '97eae52e-0a66-4a97-83d0-922eaa919f86', 'numeric', '0', false,
                'Directories Softkey 1=enabled 0=disable',
            ],
            'polycom_homescreen_forward' => [
                '9b854a6b-10dc-4de6-a268-dc17a6f0750a', 'numeric', '0', false,
                'Home Screen Forward option 1=enabled 0=disable',
            ],
            'polycom_homescreen_directories' => [
                '8cc668ef-9c94-4f43-b287-b6dcdfaebcd3', 'numeric', '0', false,
                'Home Screen Directories option 1=enabled 0=disable',
            ],
            'polycom_homescreen_do_not_disturb' => [
                '5bd3bf50-6d8f-42eb-85ca-c463c9c1d63d', 'numeric', '0', false,
                'Home Screen Do Not Disturb option 1=enabled 0=disable',
            ],
            'polycom_basic_call_management_redundant' => [
                'a16eda84-d585-41f5-921e-bd8d3382458d', 'numeric', '0', false,
                'Enable to display redundant call management functions for the soft keys. 1 (default) - Enabled. 0 - Disabled',
            ],
            'polycom_pickup_enable' => [
                '5f7e8466-2c82-4092-aa19-bc8af99d05b5', 'numeric', '0', false,
                'Pickup softkey  0=Disabled - 1=Enabled ',
            ],
            'polycom_voicemail_softkey_enable' => [
                '093d14d4-50f7-4180-9660-14b9e6ed1b66', 'numeric', '0', false,
                'Voicemail softkey  0=Disabled - 1=Enabled ',
            ],
        ];

        $fanvilSettings = [
            'fanvil_time_zone_name' => [
                '6de1ba1c-605c-457e-bff6-140d5f7fdc5f', 'text', 'UTC-5', true,
                'Time zone name example: UTC-5 for US Eastern time zone',
            ],
            'fanvil_location' => [
                '54280025-2cc0-429a-b2f4-5e8e2426ed33', 'numeric', '4', true,
                'Used with time zone and time zone name',
            ],
            'fanvil_enable_dst' => [
                'a9e4cb6c-4d22-44d8-88a3-e556a5b16c59', 'numeric', '0', true,
                'Enable Daylight Savings Time. 0 - Disabled, 1 - Automatic, 2 - Manual',
            ],
            'fanvil_enable_sntp' => [
                '5820764c-e056-4a31-81b1-a3ca76a4015d', 'numeric', '1', true,
                'Enable Time Synchronized via SNTP. 0 - Disabled, 1 - Enabled. Default =1',
            ],
            'fanvil_dst_fixed_type' => [
                '983a969a-f96f-469f-8af2-ccbd6e3d62f6', 'numeric', '0', false,
                'DST Type: 0 - Disabled, 1 - \'By Date\', 2 - \'By Week\' (Only used when DST = Manual Mode)',
            ],
            'fanvil_dst_minute_offset' => [
                '0c5fe247-0361-4c69-a247-d14b5417e53e', 'numeric', '60', false,
                'DST Offset time in minutes',
            ],
            'fanvil_realm' => [
                'abe840e9-534c-4dc5-8533-464d1cb02557', 'text', 'enter a value', false,
                'enter a value',
            ],
            'fanvil_greeting' => [
                '9d7a9b40-a01c-4687-aa25-74d92350628a', 'text', 'FS PBX', true,
                'Name at top left of screen 0~12 characters',
            ],
            'fanvil_date_display' => [
                '1c160cbf-6e6c-496f-8b3f-b066decc3b1e', 'numeric', '9', true,
                'value 0-13 Date Format. 9=YYYY MM DD (ISO8601)',
            ],
            'fanvil_date_separator' => [
                'a18c9b2a-a53b-4b9a-aa81-2bffa1771d0b', 'numeric', '1', true,
                '0=\'/\', 1=\'-\', 2=\'.\', 3=\' \'(space).',
            ],
            'fanvil_time_display' => [
                'd2eab7fd-0d20-4e71-ab91-7554243c9807', 'numeric', '1', true,
                '1=12hr 0=24hr',
            ],
            'fanvil_wifi_enable' => [
                'd71d655f-0f07-45b7-ae7a-8d0f6673d98d', 'numeric', '0', true,
                '1=on 0=off',
            ],
            'fanvil_menu_password' => [
                'd1d5bb97-33f5-4762-a5c2-5e111715736e', 'numeric', '123', true,
                'Numeric password on phone to access advanced settings.',
            ],
            'fanvil_display_brightness_active' => [
                '3d9497c7-9b03-4a4f-a577-d25d243fef44', 'numeric', '12', false,
                'Display brightness level when phone is active. (1 - 16)',
            ],
            'fanvil_display_brightness_inactive' => [
                '10593dd2-cf96-4ae8-8488-0f8e49a384fb', 'numeric', '4', false,
                'Display brightness level when phone is inactive. (0 - 16)',
            ],
            'fanvil_display_inactivity_time' => [
                '574b8427-e401-4946-8903-9d133b0adc67', 'numeric', '45', false,
                'Backlight inactivity timer in seconds to dim the display. (0 - 120)',
            ],
            'fanvil_default_ringtone' => [
                'a5194459-9f2d-4f3c-bdf1-d59b0989de84', 'text', 'Type 1', true,
                'Default phone ring tone.',
            ],
            'fanvil_ringtone_line1' => [
                'fee344aa-f6d5-4805-91f5-39abf087b097', 'text', 'Type 1', false,
                'Line 1 phone ring tone.',
            ],
            'fanvil_ringtone_line2' => [
                'a93bbdcd-e4c8-441e-b2cf-255db78de36f', 'text', 'Type 1', false,
                'Line 2 phone ring tone.',
            ],
            'fanvil_ringtone_line3' => [
                '8524b964-cd6b-487f-801d-bf92cefb4641', 'text', 'Type 1', false,
                'Line 3 phone ring tone.',
            ],
            'fanvil_ringtone_line4' => [
                'c868029d-ae73-4b0f-84e4-b121ea662dac', 'text', 'Type 1', false,
                'Line 4 phone ring tone.',
            ],
            'fanvil_ringtone_line5' => [
                '9effe745-3b05-45fc-8ceb-6cb197310384', 'text', 'Type 1', false,
                'Line 5 phone ring tone.',
            ],
            'fanvil_ringtone_line6' => [
                '88e1bea1-722d-42e5-a3ce-6af8b3790981', 'text', 'Type 1', false,
                'Line 6 phone ring tone.',
            ],
            'fanvil_stun_server' => [
                '9979b33a-2430-46c0-9b19-ef6ea655df9c', 'text', 'example.domain.tld', false,
                'enter a server name or ip',
            ],
            'fanvil_stun_port' => [
                '8ab03ac3-7e14-4f9b-9532-5cda97f5fa6f', 'numeric', '3478', true,
                'enter a stun port number',
            ],
            'fanvil_softkey_exit' => [
                '1dcd2c0b-f13a-4a9a-8055-069c38a92517', 'numeric', '2', false,
                'Exit key on left or right side of menu. 2 - Left, 1 - Right',
            ],
            'fanvil_softkey_desktopsoftkey' => [
                'f6522bc8-2af9-4811-934a-b4fb38020545', 'text', 'history;contact;dnd;menu;', false,
                'Menu keys to display on desktop. Example \'history;dss1;dss2;dss3;\'',
            ],
            'fanvil_softkey_talkingsoftkey' => [
                'e7d2f9fb-359d-426a-9f6a-4343f1b61802', 'text', 'hold;xfer;conf;end;', false,
                'Menu keys to display while on call. Example \'history;dss1;dss2;dss3;\'',
            ],
            'fanvil_softkey_ringingsoftkey' => [
                '102c3315-af54-4f0d-a462-ac9347ae56a0', 'text', 'accept;none;forward;reject;', false,
                'Menu keys to display while ringing. Example \'history;dss1;dss2;dss3;\'',
            ],
            'fanvil_softkey_desktopclick' => [
                '10d62c3e-f64d-4a7d-93fd-99f1b701609e', 'text', 'history;status;none;none;none;', false,
                'Physical Menu Buttons. Example Map: up;down;left;right;ok',
            ],
            'fanvil_lldp_tx_enable' => [
                '68feb973-be9a-42ac-94a1-54263dfde589', 'numeric', '0', true,
                'LLDP Transmit. 0-Disabled, 1-Enabled',
            ],
            'fanvil_lldp_refresh' => [
                'f0d1dd5b-7130-428c-bddb-a975d85587f5', 'numeric', '60', true,
                'LLDP Refresh Timer. Default 60 seconds',
            ],
            'fanvil_lldp_learn' => [
                '10af1d27-ef61-4c7c-94cf-8db797a84ebc', 'numeric', '0', true,
                'Use LLDP learned information such as voip vlan',
            ],
            'fanvil_enable_vlan' => [
                'b4cc791a-5389-4e1f-9f87-e8394b399d64', 'numeric', '0', true,
                'Enable VLAN Support. 0 - NO, 1 - Yes',
            ],
            'fanvil_lan_port_vlan' => [
                '16d74bd9-7f44-4780-a202-3cfcbaa6ef5a', 'numeric', '256', false,
                'Default VLAN for phone LAN port.',
            ],
            'fanvil_pc_port_vlan' => [
                '530564ac-17aa-4167-b047-bf764250d91a', 'numeric', '1', false,
                'Default VLAN for phone PC port.',
            ],
            'fanvil_enable_diffserv' => [
                '2b72e19b-2437-45c0-9df5-4fef6ac078c6', 'numeric', '1', true,
                'Enable DiffServ(DSCP) Support. 0 - NO, 1 - Yes',
            ],
            'fanvil_qos_rtp_voice' => [
                '86081f7e-af03-41b9-a5af-b5593182c9ff', 'numeric', '0', true,
                'Layer 2 QoS 802.1p Priority Value for RTP Voice media',
            ],
            'fanvil_qos_rtp_video' => [
                '8050cfbd-44d1-46db-b553-2cc0defd5fc2', 'numeric', '0', true,
                'Layer 2 QoS 802.1p Priority Value for RTP Video media',
            ],
            'fanvil_qos_sip' => [
                'ddf89377-7303-435c-917a-bdd32579cf36', 'numeric', '0', true,
                'Layer 2 QoS 802.1p Priority Value for SIP signaling',
            ],
            'fanvil_dscp_rtp_voice' => [
                'b6a89aa6-2e21-489c-8f1f-e819e6ced17b', 'numeric', '46', true,
                'Layer 3 QoS DSCP Value for RTP Voice media',
            ],
            'fanvil_dscp_rtp_video' => [
                '9a22bd5b-c2b0-4c06-bd19-63ef58837011', 'numeric', '46', true,
                'Layer 3 QoS DSCP Value for RTP Video media',
            ],
            'fanvil_dscp_sip' => [
                '94effa7d-8c0f-4cca-b617-9d2d24748aa7', 'text', '-1', true,
                'Layer 3 QoS DSCP Value for SIP signaling (Disabled by default)',
            ],
            'fanvil_video_codec' => [
                '49f2ff3f-0628-44fa-a8d2-82cb38fbaf98', 'text', 'H264', false,
                'Enable video codec on sip lines (Only h264 currently supported)',
            ],
            'fanvil_syslog_enable' => [
                'be8c1341-3cb6-4aa8-bef5-642ff11199e8', 'numeric', '0', true,
                'Enable Syslog server',
            ],
            'fanvil_syslog_server' => [
                '8281507b-80fa-450a-94b7-6f58a7a9e6e1', 'text', '0.0.0.0', true,
                'Syslog Server ip',
            ],
            'fanvil_syslog_server_port' => [
                'db7595a1-318b-49d8-86a6-8ff4b44e30f5', 'numeric', '514', true,
                'Syslog Server Port number',
            ],
            'fanvil_default_answer_mode' => [
                '67a916be-35df-44f1-ab12-81756fd1f911', 'numeric', '2', true,
                'Answer call as audio only or audio with video. 1-Audio, 2-Video',
            ],
            'fanvil_default_dial_mode' => [
                'bbbdf01c-d760-43cf-958d-e47c54dd3997', 'numeric', '1', true,
                'Dial call as audio only or audio with video. 1-Audio, 2-Video Note: If you set this to video, then video is offered in the first invite which can cause your call to hang or not complete if going through a sip trunk provider.',
            ],
            'fanvil_network_failure_reboot' => [
                '9a878f97-31bf-4d1a-93e2-c3b51c962383', 'numeric', '0', true,
                'If network fails, automatically reboot. 0 - NO, 1 - Yes',
            ],
            'fanvil_network_failure_wait_time' => [
                '2b14337d-8c2b-4f17-8d43-cf0341db6b8c', 'numeric', '300', true,
                'Time to wait before automatic reboot in seconds.',
            ],
            'fanvil_sip_failure_reboot' => [
                '71fcfa1c-2921-43ed-aadb-9cd335cba6fb', 'numeric', '0', true,
                'If sip registration fails, automatically reboot. 0 - NO, 1 - Yes',
            ],
            'fanvil_sip_failure_wait_time' => [
                '793c48b1-092b-44db-ac37-14339744a985', 'numeric', '180', true,
                'Time to wait before automatic reboot in seconds.',
            ],
            'fanvil_enable_auto_upgrade' => [
                '37ddabf0-8d7c-494f-b381-5bc4e3048bff', 'numeric', '0', true,
                'Enable firmware auto upgrade. 0 - NO, 1 - Yes',
            ],
            'fanvil_firmware_upgrade_server_1' => [
                '5a2a79c3-befb-4b7a-998d-3f0bfc9fcde4', 'text', '', false,
                'Auto upgrade firmware server 1.',
            ],
            'fanvil_firmware_upgrade_server_2' => [
                'de60a8fb-628a-4ee3-a76a-ff3e0a7f045f', 'text', '', false,
                'Auto upgrade firmware server 2.',
            ],
            'fanvil_firmware_upgrade_interval' => [
                '09134520-647a-4a86-bffd-d927aff2b33b', 'numeric', '24', true,
                'Check for firmware every X hours.',
            ],
            'fanvil_firmware_i30' => [
                '6e0d313d-e44a-446f-9274-99e778d87cf5', 'text', 'i302.1.1.3664T20180809203614.z', false,
                'Filename of the i30 firmware ROM',
            ],
            'fanvil_egs_switch_open_duration' => [
                'c6842526-ca39-47f1-85af-1c4448b2fbd4', 'numeric', '1', false,
                'Time to hold switch in open position in seconds.',
            ],
            'fanvil_egs_switch_mode' => [
                '4b7f56f3-31a9-46dd-b588-35b253024b1f', 'numeric', '0', false,
                '0 - Monostable, 1 - Bistable',
            ],
            'fanvil_egs_enable_card_reader' => [
                '316ce083-69ba-4932-be02-845d3ed8f585', 'numeric', '0', false,
                'Enable RFID Card Reader. 0 - NO, 1 - Yes',
            ],
            'fanvil_egs_enable_digit_pad' => [
                '725a09a9-78a7-40a6-b512-bfdde7e61123', 'numeric', '1', true,
                'Enable numeric digit pad. 0 - NO, 1 - Yes',
            ],
            'fanvil_egs_enable_function_key_answer' => [
                'e8480f45-b359-4ad3-9c6f-8d7f471c3057', 'numeric', '0', true,
                'Allow function key to answer call made to the door. 0 - NO, 1 - Yes',
            ],
            'fanvil_egs_enable_indoor_open' => [
                '7226d18c-7d49-449b-be7b-8cfb46c1ddb3', 'numeric', '0', false,
                'Use indoor switch to unlock the door. 0 - NO, 1 - Yes',
            ],
            'fanvil_egs_enable_access_table' => [
                '83dce10f-6254-490c-af89-a2a004890c47', 'numeric', '1', false,
                'Default: Enabled. 0 - NO, 1 - Yes',
            ],
            'fanvil_egs_opening_door_code_remote' => [
                'd4ffbf45-5abe-4ef3-9cf7-f222257d5633', 'text', '*', false,
                'Default: *',
            ],
            'fanvil_egs_opening_door_code_local' => [
                'c51013fc-765e-4758-99a9-2738cfe9a7dd', 'text', '6789', false,
                'Default: 6789',
            ],
            'fanvil_egs_enable_syslog' => [
                '717573af-0247-41c1-9566-79fe38bef630', 'numeric', '0', false,
                'Enable EGS Syslog. 0 - NO, 1 - Yes',
            ],
            'fanvil_egs_log_server' => [
                '1a74a177-49fc-432e-b10e-39c7d0c7ddc4', 'text', '0.0.0.0', false,
                'EGS Syslog Server. Hostname or IP',
            ],
            'fanvil_egs_log_port' => [
                '3fb2a87b-89b1-4d53-923d-c1478aec4f58', 'numeric', '514', false,
                'EGS Syslog Server Port',
            ],
            'fanvil_provision_url' => [
                '108f26c5-568d-4cc0-af94-097ecb600b8f', 'text', '', false,
                'Provisioning URL for Fanvil',
            ],
            'fanvil_emergency_number' => [
                '8a7e84fb-f625-4ed2-83f4-b9f9d77d2929', 'numeric', '911', false,
                'Set the emergency number.',
            ],
            'fanvil_hotel_name' => [
                '0b8ab3e6-a2cb-4f01-8b63-b9892311b77b', 'text', '', false,
                'Option to display hotel name.',
            ],
            'fanvil_hotel_floor_number' => [
                '63f8249c-646f-4f7c-bf09-f3148a2b8bf1', 'text', '', false,
                'Option to display hotel floor number.',
            ],
            'fanvil_hotel_room_number' => [
                'ecfe752a-36d1-4b6f-a69a-25d0f749cb78', 'text', '', false,
                'Option to display hotel room number.',
            ],
            'fanvil_hotel_address' => [
                '9874128d-8331-4f91-9a33-d163d19aca5d', 'text', '', false,
                'Option to display hotel address',
            ],
            'fanvil_hotel_tel_number' => [
                'c9f1075e-a9bc-45af-a21b-fba5b7ece9dd', 'text', '', false,
                'Option to display hotel phone number.',
            ],
            'fanvil_hotel_first_text' => [
                'f5beb1d3-a3dd-4636-b0e6-8f05bc8c0c90', 'text', '', false,
                'Optional text on the lcd screen.',
            ],
            'fanvil_hotel_second_text' => [
                'a4873d14-c5e0-4623-9027-86f63028a7f6', 'text', '', false,
                'Optional text on the lcd screen.',
            ],
            'fanvil_hotel_third_text' => [
                'e59403c0-fa9d-4b93-b106-478fb9ced5d6', 'text', '', false,
                'Optional text on the lcd screen.',
            ],
            'fanvil_hotel_fourth_text' => [
                '0f8ed3f6-9aba-4296-be31-5ab18d9caa64', 'text', '', false,
                'Optional text on the lcd screen.',
            ],
            'fanvil_hotel_lcd' => [
                'b42dba7d-e7c9-4231-8e4a-edc28b301123', 'numeric', '2', true,
                'Set Fanvil LCD energy saving. 0=Sleep, 1=Normal, 2=Disable',
            ],
            'fanvil_app_icon_display' => [
                'a055ed05-74a2-4f58-9831-6c2676571929', 'numeric', '0,0,0,0', true,
                'Enable or Disable App Icon on the phone display. enabled 1,1,1,1 ( Default), disable 0,0,0,0 (call log, messages, voicemail, DND)',
            ],
            'fanvil_pickup_num' => [
                '3072b712-ad37-46c1-8f69-8c943647f02c', 'text', '**', false,
                'Set Fanvil BLF call pickup code',
            ],

            // Optional Smarty variables had no catalog rows. Disabled defaults preserve each model's fallback.
            'fanvil_country_toneset' => [
                '0bd2a624-da99-59af-903e-7785f6a6780f', 'numeric', '11', false,
                'Country tone plan.',
            ],
            'fanvil_default_ringtone_ext' => [
                '18b099fa-2fff-53a8-bb52-95729cbb83f3', 'text', 'Type 1', false,
                'First external ringtone.',
            ],
            'fanvil_default_ringtone_ext2' => [
                '9370aa40-1ab7-5579-ad52-c71acaf52029', 'text', '', false,
                'Second external ringtone. The default varies by model.',
            ],
            'fanvil_firmware_config' => [
                '62a3fa53-c1ab-582a-9c35-8c49905ac18b', 'text', '', false,
                'Configuration filename on the provisioning server.',
            ],
            'fanvil_time_zone' => [
                '384ac216-7288-5449-9369-698e56cd3759', 'numeric', '', false,
                'Numeric time zone used by the phone.',
            ],
            'fanvil_server_name' => [
                '32f54767-3b6e-5dbc-9372-915f3db85b25', 'text', '', false,
                'SIP server display name.',
            ],
            'fanvil_ringtone_line7' => [
                '252d2389-19a6-5270-82dd-bb1e7aa6a96a', 'text', 'default', false,
                'Line 7 phone ring tone.',
            ],
            'fanvil_ringtone_line8' => [
                'a4106174-65c2-5f5b-ac8d-9e76484284e9', 'text', 'default', false,
                'Line 8 phone ring tone.',
            ],
            'fanvil_ringtone_line9' => [
                '25585a71-6362-53ae-8a10-1bd0ed5b7a49', 'text', 'default', false,
                'Line 9 phone ring tone.',
            ],
            'fanvil_ringtone_line10' => [
                '549e6835-925c-54cf-b939-0d4484708085', 'text', 'default', false,
                'Line 10 phone ring tone.',
            ],
            'fanvil_ringtone_line11' => [
                'd6c3ac5f-2b39-5ddd-83ef-5629e4d91ee8', 'text', 'default', false,
                'Line 11 phone ring tone.',
            ],
            'fanvil_ringtone_line12' => [
                '66ffe5a9-138b-5464-80fd-65a51da12166', 'text', 'default', false,
                'Line 12 phone ring tone.',
            ],
            'fanvil_ringtone_line13' => [
                '6aece069-a8db-5f4c-ba1f-217ceaf9d1e9', 'text', 'default', false,
                'Line 13 phone ring tone.',
            ],
            'fanvil_ringtone_line14' => [
                '022ee419-0f65-5629-9bd4-768f3e91a2e5', 'text', 'default', false,
                'Line 14 phone ring tone.',
            ],
            'fanvil_ringtone_line15' => [
                '0f512687-cccf-5869-b36d-48459231354c', 'text', 'default', false,
                'Line 15 phone ring tone.',
            ],
            'fanvil_ringtone_line16' => [
                '30bf8dce-7be7-5c2b-88f3-c93cc1df12e7', 'text', 'default', false,
                'Line 16 phone ring tone.',
            ],
            'fanvil_ringtone_line17' => [
                'a73dbb5a-9945-5d70-af4e-ea5949490238', 'text', 'default', false,
                'Line 17 phone ring tone.',
            ],
            'fanvil_ringtone_line18' => [
                '3884e542-de3e-535f-a490-321cc86889bf', 'text', 'default', false,
                'Line 18 phone ring tone.',
            ],
            'fanvil_ringtone_line19' => [
                '5b4a197b-6e8a-5fc9-8eb0-f6db981769fa', 'text', 'default', false,
                'Line 19 phone ring tone.',
            ],
            'fanvil_ringtone_line20' => [
                '6d5bcca9-1401-58a4-b00d-b5419fe52eeb', 'text', 'default', false,
                'Line 20 phone ring tone.',
            ],
            'fanvil_admin_password' => [
                'e0d93fbe-e822-5524-9f9c-9d12cb6ea0a2', 'text', '', false,
                'W611W administrator password when the shared administrator password is unset.',
            ],
            'fanvil_config_server_path' => [
                '7b5b8fe2-0281-5182-8b53-96d8ebe0016b', 'text', '', false,
                'W611W provisioning server address.',
            ],
            'fanvil_country_code' => [
                '5baa58cc-327b-58ba-a68f-676f2208aadb', 'text', 'CN', false,
                'W611W Wi-Fi country code.',
            ],
            'fanvil_enable_dhcp' => [
                'c6661586-5d96-5d0b-bede-ddf67842a4b4', 'numeric', '1', false,
                'Enable DHCP on the W611W. 0 = No, 1 = Yes.',
            ],
            'fanvil_remote_phonebook_2_name' => [
                '96232261-b81a-5098-9c93-c7ed43ef547b', 'text', '', false,
                'W611W display name for the Users and Groups remote directories.',
            ],
            'fanvil_remote_phonebook_3_name' => [
                '03f1ab73-ea79-597a-ad49-62311431182d', 'text', 'Extensions', false,
                'W611W display name for the Extensions remote directory.',
            ],
        ];

        $vendorSettings = [
            'c4e85f9c-f7df-47b4-921e-de0ff356eee4' => $fanvilSettings,
            'd4ab90f0-eeeb-454a-af1e-a6e970f31147' => $polycomSettings,
            '24ab69bf-c78b-4ab3-9911-cf30247e3e46' => $grandstreamSettings,
            'aca95e7b-c46a-4df6-b4f2-1481e876ea8c' => $flyingvoiceSettings,
            'acf0be2e-36b7-489e-b327-761c3071d2df' => [
                'htek_time_zone' => [
                    'eebecb32-7c99-4d4c-bf05-6f9ce35da6ea', 'text', '18', true,
                    'Time zone 18=EST 14=CST 6=PST 9,10=MST',
                ],
                'htek_dst' => [
                    '25c97d75-1e20-42ae-bb38-a6eb79e5795d', 'numeric', '1', true,
                    'DST off=0 on=1 auto=2',
                ],
                'htek_date_display_format' => [
                    '6570d02b-5dbe-42c6-8bb3-b0eaf34d555e', 'numeric', '1', true,
                    'Year-Month-Day=0  Month-Day-Year=1  Day-Month-Year=2',
                ],
                'htek_time_format' => [
                    'd46268fc-622d-4ee2-8f7a-00dfb98f90b5', 'numeric', '1', true,
                    '1=12hr 0=24hr',
                ],
                'htek_account1_ring_tone' => [
                    '58cb27b9-558d-42dd-a3c6-1f4c12690ba6', 'numeric', '1', true,
                    'Select ring tone number for account 1',
                ],
                'htek_screentimeout' => [
                    'e79dddf6-86ce-495b-a0f9-b6a8a3cae648', 'numeric', '1', true,
                    'Select timeout for phone screen',
                ],
                'htek_pcport_mode' => [
                    '7b6d11d4-675d-46e2-9dc1-27043478d33a', 'numeric', '1', false,
                    'Mode of the PC network port on back of phone  Bridge=1 Router=0 ExpansionModule=2',
                ],
            ],
            '82626eb7-f2dd-4c25-bd0f-06235222ce76' => $yealinkSettings,
            '91d9c209-1eca-46ca-8441-2a6bba386f53' => $snomSettings,
            '8848902f-2007-4b11-b9f9-58bdef32df64' => [
                'swissvoice_codec_order' => [
                    '307e4444-1a75-4f32-b494-cff6a3f9308e', 'text', 'PCMU,PCMA,G726-32,G729,G723,iLBC,AMR,G722,AMR-WB', false,
                    'Comma-separated list of voice codecs in order of preference.',
                ],
            ],
        ];
        foreach ($vendorSettings as $appUuid => $defaults) {
            foreach ($defaults as $name => [$uuid, $type, $value, $enabled, $description]) {
                $settings[] = [
                    'app_uuid' => $appUuid,
                    'default_setting_uuid' => $uuid,
                    'default_setting_category' => 'provision',
                    'default_setting_subcategory' => $name,
                    'default_setting_name' => $type,
                    'default_setting_value' => $value,
                    'default_setting_enabled' => $enabled,
                    'default_setting_description' => $description,
                ];
            }
        }

        foreach ($settings as $setting) {
            $existing = DefaultSettings::where('default_setting_category', $setting['default_setting_category'])
                ->where('default_setting_subcategory', $setting['default_setting_subcategory']);

            // Fixed UUIDs identify install defaults. Preserve an edited key or a renamed row on retry.
            if (isset($setting['default_setting_uuid'])) {
                if (!$existing->where('default_setting_name', $setting['default_setting_name'])->exists()) {
                    DefaultSettings::query()->insertOrIgnore($setting + ['app_uuid' => DatabaseSeeder::DEFAULT_SETTINGS_APP_UUID]);
                }
                continue;
            }

            (clone $existing)->where('default_setting_name', '!=', 'array')->get()->each->delete();
            if ($setting['default_setting_name'] === 'array' && $existing->where('default_setting_name', 'array')
                ->where('default_setting_value', $setting['default_setting_value'])->exists()) {
                continue;
            }
            DefaultSettings::create($setting + ['insert_date' => now()]);
        }
    }

}
