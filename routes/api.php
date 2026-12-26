<?php

use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\AppsController;
use App\Http\Controllers\MobileAppSettingsController;
use App\Http\Controllers\AccessControlController;
use App\Http\Controllers\AiAgentController;
use App\Http\Controllers\AiProviderIntegrationController;
use App\Http\Controllers\AiToolController;
use App\Http\Controllers\ActiveConferenceController;
use App\Http\Controllers\ActiveCallsController;
use App\Http\Controllers\SansayActiveCallsController;
use App\Http\Controllers\SansayRegistrationsController;
use App\Http\Controllers\Api\EmergencyCallController;
use App\Http\Controllers\Api\HolidayHoursController;
use App\Http\Controllers\Api\LocationsController;
use App\Http\Controllers\Api\ProvisioningTemplateController;
use App\Http\Controllers\BasicQueueController;
use App\Http\Controllers\BusinessHoursController;
use App\Http\Controllers\FlagsController;
use App\Http\Controllers\PagingGroupsController;
use App\Http\Controllers\BridgeController;
use App\Http\Controllers\CallBlockController;
use App\Http\Controllers\CallWebhookController;
use App\Http\Controllers\CallFlowController;
use App\Http\Controllers\CallTranscriptionController;
use App\Http\Controllers\CdrsController;
use App\Http\Controllers\HomerApiController;
use App\Http\Controllers\CharPmsWebhookController;
use App\Http\Controllers\ConferenceCenterController;
use App\Http\Controllers\ConferenceController;
use App\Http\Controllers\ConferenceControlController;
use App\Http\Controllers\ConferenceProfileController;
use App\Http\Controllers\ConferenceRoomController;
use App\Http\Controllers\ConferenceSessionController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerNotesController;
use App\Http\Controllers\DatabaseTransactionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceCloudProvisioningController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceKeyTemplateController;
use App\Http\Controllers\DeviceProfileController;
use App\Http\Controllers\PhonebookManagerController;
use App\Http\Controllers\DialplanController;
use App\Http\Controllers\DialplanTemplateController;
use App\Http\Controllers\DefaultSettingsController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\WhitelistedNumbersController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\DomainGroupsController;
use App\Http\Controllers\ProFeaturesController;
use App\Http\Controllers\DomainSettingsController;
use App\Http\Controllers\DynamicRouteController;
use App\Http\Controllers\EmailLogsController;
use App\Http\Controllers\AiAgentLogsController;
use App\Http\Controllers\LdapDirectoryController;
use App\Http\Controllers\ScheduledJobCoordinationController;
use App\Http\Controllers\ScheduledJobPeerController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\ExtensionsController;
use App\Http\Controllers\CompanyCallerIdController;
use App\Http\Controllers\ExtensionWelcomeEmailController;
use App\Http\Controllers\ExtensionStatisticsController;
use App\Http\Controllers\FaxesController;
use App\Http\Controllers\FaxInboxController;
use App\Http\Controllers\FaxLogController;
use App\Http\Controllers\FaxSentController;
use App\Http\Controllers\FirewallController;
use App\Http\Controllers\FreeswitchLogController;
use App\Http\Controllers\GreetingsController;
use App\Http\Controllers\GatewayController;
use App\Http\Controllers\GroupsController;
use App\Http\Controllers\HotelHousekeepingDefinitionController;
use App\Http\Controllers\HotelRoomController;
use App\Http\Controllers\HotelRoomStatusController;
use App\Http\Controllers\InboundWebhooksController;
use App\Http\Controllers\LaravelLogController;
use App\Http\Controllers\LegacyProvisionTemplateController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MessageSettingsController;
use App\Http\Controllers\MenuManagerController;
use App\Http\Controllers\MusicOnHoldController;
use App\Http\Controllers\BasicDialerController;
use App\Http\Controllers\NginxLogController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PaymentGatewayController;
use App\Http\Controllers\PhoneNumbersController;
use App\Http\Controllers\PinNumberController;
use App\Http\Controllers\ProvisioningController;
use App\Http\Controllers\RegistrationsController;
use App\Http\Controllers\RecordingsManagerController;
use App\Http\Controllers\RingGroupsController;
use App\Http\Controllers\LetsEncryptController;
use App\Http\Controllers\SipStatusController;
use App\Http\Controllers\SpeedDialController;
use App\Http\Controllers\SwitchModuleController;
use App\Http\Controllers\SwitchVariableController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\SystemSettingsController;
use App\Http\Controllers\NumberTranslationController;
use App\Http\Controllers\TestEmailController;
use App\Http\Controllers\TigerTmsLogsController;
use App\Http\Controllers\TigerTmsWebhookController;
use App\Http\Controllers\TokenController;
use App\Http\Controllers\UserLogsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VirtualReceptionistController;
use App\Http\Controllers\VoicemailController;
use App\Http\Controllers\VoicemailMessagesController;
use App\Http\Controllers\WakeupCallsController;
use App\Http\Controllers\ScheduledAnnouncementController;
use App\Http\Controllers\SipProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('/ai-tools/retell/send-email', [AiToolController::class, 'sendEmail'])
    ->middleware('throttle:60,1')
    ->name('ai-tools.retell.send-email');

Route::group(['middleware' => ['auth:sanctum', 'api.cookie.auth']], function () {
    Route::put('/system-settings/homer-api', [HomerApiController::class, 'update'])->name('homer-api.update');
    Route::post('/system-settings/homer-api/test', [HomerApiController::class, 'test'])->middleware('throttle:6,1')->name('homer-api.test');
    Route::post('/cdrs/sip-trace', [HomerApiController::class, 'trace'])->middleware('throttle:10,1')->name('cdrs.sip-trace');
    Route::get('/ai-agents/data', [AiAgentController::class, 'data'])->name('ai-agents.data');
    Route::post('/ai-agents/item-options', [AiAgentController::class, 'itemOptions'])->name('ai-agents.item-options');
    Route::get('/ai-agents/integration', [AiProviderIntegrationController::class, 'show'])->name('ai-agents.integration.show');
    Route::put('/ai-agents/integration', [AiProviderIntegrationController::class, 'update'])->name('ai-agents.integration.update');
    Route::post('/ai-agents/integration/test', [AiProviderIntegrationController::class, 'test'])->name('ai-agents.integration.test');
    Route::get('/ai-agents/provider-agents', [AiProviderIntegrationController::class, 'providerAgents'])->name('ai-agents.provider-agents');
    Route::get('/ai-agents/tool-status', [AiAgentController::class, 'toolStatus'])->name('ai-agents.tool-status');
    Route::post('/ai-agents/sync-tools', [AiAgentController::class, 'syncTools'])->name('ai-agents.sync-tools');
    Route::post('/ai-agents', [AiAgentController::class, 'store'])->name('ai-agents.store');
    Route::put('/ai-agents/{ai_agent}', [AiAgentController::class, 'update'])->name('ai-agents.update');
    Route::post('/ai-agents/{ai_agent}/toggle', [AiAgentController::class, 'toggle'])->name('ai-agents.toggle');
    Route::post('/ai-agents/{ai_agent}/retry', [AiAgentController::class, 'retry'])->name('ai-agents.retry');
    Route::post('/ai-agents/{ai_agent}/refresh', [AiAgentController::class, 'refresh'])->name('ai-agents.refresh');
    Route::delete('/ai-agents/{ai_agent}', [AiAgentController::class, 'destroy'])->name('ai-agents.destroy');

    // Dashboard
    Route::get('/dashboard/data', [DashboardController::class, 'getData'])->name('dashboard.data');
    Route::get('/dashboard/counts', [DashboardController::class, 'getCounts'])->name('dashboard.counts');
    Route::get('/dashboard/my-extension-status', [DashboardController::class, 'getMyExtensionStatus'])->name('dashboard.my-extension-status');
    Route::get('/dashboard/call-stats', [DashboardController::class, 'getCallStats'])->name('dashboard.call-stats');
    Route::get('/dashboard/customer-notes', [CustomerNotesController::class, 'show'])->name('dashboard.customer-notes');
    Route::put('/dashboard/customer-notes', [CustomerNotesController::class, 'update'])->name('dashboard.customer-notes.update');

    // Tokens
    Route::resource('/tokens', TokenController::class);
    Route::post('tokens/bulk-delete', [TokenController::class, 'bulkDelete'])->name('tokens.bulk.delete');

    // Locations
    Route::resource('/locations', LocationsController::class)->whereUuid('location');
    Route::post('locations/bulk-delete', [LocationsController::class, 'bulkDelete'])->name('locations.bulk.delete');

    // Provisioning Templates
    Route::resource('/provisioning-templates', ProvisioningTemplateController::class)->whereUuid('provisioning_template');
    Route::post('provisioning-templates/bulk-delete', [ProvisioningTemplateController::class, 'bulkDelete'])->name('provisioning-templates.bulk.delete');
    Route::post('/provisioning-templates/item-options', [ProvisioningTemplateController::class, 'getItemOptions'])->name('provisioning-templates.item.options');
    Route::post('/provisioning-templates/content', [ProvisioningTemplateController::class, 'getTemplateContent'])->name('provisioning-templates.content');

    // Legacy Provisioning Templates
    Route::get('/legacy-provision-templates/file', [LegacyProvisionTemplateController::class, 'show'])
        ->name('legacy-provision-templates.show');
    Route::put('/legacy-provision-templates/file', [LegacyProvisionTemplateController::class, 'update'])
        ->name('legacy-provision-templates.update');

    // Email logs
    Route::resource('/email-logs', EmailLogsController::class);
    Route::post('/email-logs/retry', [EmailLogsController::class, 'retry'])->name('email-logs.retry');
    Route::get('/email-logs/{uuid}/delivery-details', [EmailLogsController::class, 'deliveryDetails'])->name('email-logs.delivery-details');
    Route::post('/test-email-send', [TestEmailController::class, 'store'])->name('test-email-send.store');

    // AI Agent logs
    Route::get('/ai-agent-logs', [AiAgentLogsController::class, 'index'])->name('ai-agent-logs.index');

    // Dialplan templates
    Route::get('/dialplan-templates/data', [DialplanTemplateController::class, 'data'])->name('dialplan-templates.data');
    Route::post('/dialplan-templates', [DialplanTemplateController::class, 'store'])->name('dialplan-templates.store');
    Route::put('/dialplan-templates/{template}', [DialplanTemplateController::class, 'update'])->whereUuid('template')->name('dialplan-templates.update');
    Route::patch('/dialplan-templates/{template}', [DialplanTemplateController::class, 'updateNewAccountStatus'])->whereUuid('template')->name('dialplan-templates.new-account-status');
    Route::delete('/dialplan-templates/{template}', [DialplanTemplateController::class, 'destroy'])->whereUuid('template')->name('dialplan-templates.destroy');

    // Email templates
    Route::get('/email-templates/data', [EmailTemplateController::class, 'getData'])->name('email-templates.data');
    Route::post('/email-templates', [EmailTemplateController::class, 'store'])->name('email-templates.store');
    Route::put('/email-templates/{email_template}', [EmailTemplateController::class, 'update'])->name('email-templates.update');
    Route::post('/email-templates/item-options', [EmailTemplateController::class, 'getItemOptions'])->name('email-templates.item.options');
    Route::post('/email-templates/preview', [EmailTemplateController::class, 'preview'])->name('email-templates.preview');
    Route::post('/email-templates/select-all', [EmailTemplateController::class, 'selectAll'])->name('email-templates.select.all');
    Route::post('/email-templates/copy', [EmailTemplateController::class, 'copy'])->name('email-templates.copy');
    Route::post('/email-templates/bulk-toggle', [EmailTemplateController::class, 'bulkToggle'])->name('email-templates.bulk.toggle');
    Route::post('/email-templates/bulk-delete', [EmailTemplateController::class, 'bulkDelete'])->name('email-templates.bulk.delete');

    // TigerTMS logs
    Route::get('/tigertms-logs', [TigerTmsLogsController::class, 'index'])->name('tigertms-logs.index');

    // FreeSWITCH logs
    Route::get('/freeswitch-logs', [FreeswitchLogController::class, 'index'])->name('freeswitch-logs.index');
    Route::get('/external-freeswitch-logs', [FreeswitchLogController::class, 'externalIndex'])->name('external-freeswitch-logs.index');
    Route::post('/freeswitch-logs/sip-trace', [FreeswitchLogController::class, 'sipTrace'])->name('freeswitch-logs.sip-trace');

    // Nginx logs
    Route::get('/nginx-logs', [NginxLogController::class, 'index'])->name('nginx-logs.index');

    // Laravel logs
    Route::get('/laravel-logs', [LaravelLogController::class, 'index'])->name('laravel-logs.index');

    // Basic Queue
    Route::get('/basic-queues/queues/data', [BasicQueueController::class, 'getQueueData'])->name('basic-queues.queues.data');
    Route::post('/basic-queues/queues', [BasicQueueController::class, 'storeQueue'])->name('basic-queues.queues.store');
    Route::put('/basic-queues/queues/{queue}', [BasicQueueController::class, 'updateQueue'])->name('basic-queues.queues.update');
    Route::post('/basic-queues/queues/item-options', [BasicQueueController::class, 'getQueueItemOptions'])->name('basic-queues.queues.item.options');
    Route::post('/basic-queues/queues/select-all', [BasicQueueController::class, 'selectAllQueues'])->name('basic-queues.queues.select.all');
    Route::post('/basic-queues/queues/bulk-delete', [BasicQueueController::class, 'bulkDeleteQueues'])->name('basic-queues.queues.bulk.delete');
    Route::get('/basic-queues/agents/data', [BasicQueueController::class, 'getAgentData'])->name('basic-queues.agents.data');
    Route::post('/basic-queues/agents', [BasicQueueController::class, 'storeAgent'])->name('basic-queues.agents.store');
    Route::put('/basic-queues/agents/{agent}', [BasicQueueController::class, 'updateAgent'])->name('basic-queues.agents.update');
    Route::post('/basic-queues/agents/item-options', [BasicQueueController::class, 'getAgentItemOptions'])->name('basic-queues.agents.item.options');
    Route::post('/basic-queues/agents/select-all', [BasicQueueController::class, 'selectAllAgents'])->name('basic-queues.agents.select.all');
    Route::post('/basic-queues/agents/bulk-delete', [BasicQueueController::class, 'bulkDeleteAgents'])->name('basic-queues.agents.bulk.delete');
    Route::get('/basic-queues/agents/status/data', [BasicQueueController::class, 'getAgentStatusData'])->name('basic-queues.agents.status.data');
    Route::post('/basic-queues/agents/status', [BasicQueueController::class, 'updateAgentStatus'])->name('basic-queues.agents.status.update');
    Route::get('/active-basic-queues/data', [BasicQueueController::class, 'getActiveBasicQueueData'])->name('active-basic-queues.data');

    // Basic Dialer
    Route::get('/basic-dialer/overview', [BasicDialerController::class, 'getOverview'])->name('basic-dialer.overview');
    Route::get('/basic-dialer/campaigns/data', [BasicDialerController::class, 'getCampaignData'])->name('basic-dialer.campaigns.data');
    Route::post('/basic-dialer/campaigns', [BasicDialerController::class, 'storeCampaign'])->name('basic-dialer.campaigns.store');
    Route::put('/basic-dialer/campaigns/{campaign}', [BasicDialerController::class, 'updateCampaign'])->name('basic-dialer.campaigns.update');
    Route::post('/basic-dialer/campaigns/{campaign}/start', [BasicDialerController::class, 'startCampaign'])->name('basic-dialer.campaigns.start');
    Route::post('/basic-dialer/campaigns/{campaign}/pause', [BasicDialerController::class, 'pauseCampaign'])->name('basic-dialer.campaigns.pause');
    Route::post('/basic-dialer/campaigns/{campaign}/stop', [BasicDialerController::class, 'stopCampaign'])->name('basic-dialer.campaigns.stop');
    Route::get('/basic-dialer/campaigns/{campaign}/status', [BasicDialerController::class, 'getCampaignStatus'])->name('basic-dialer.campaigns.status');
    Route::post('/basic-dialer/campaigns/item-options', [BasicDialerController::class, 'getCampaignItemOptions'])->name('basic-dialer.campaigns.item.options');
    Route::post('/basic-dialer/campaigns/select-all', [BasicDialerController::class, 'selectAllCampaigns'])->name('basic-dialer.campaigns.select.all');
    Route::post('/basic-dialer/campaigns/bulk-delete', [BasicDialerController::class, 'bulkDeleteCampaigns'])->name('basic-dialer.campaigns.bulk.delete');
    Route::get('/basic-dialer/contact-lists/data', [BasicDialerController::class, 'getContactListData'])->name('basic-dialer.contact-lists.data');
    Route::post('/basic-dialer/contact-lists', [BasicDialerController::class, 'storeContactList'])->name('basic-dialer.contact-lists.store');
    Route::put('/basic-dialer/contact-lists/{contactList}', [BasicDialerController::class, 'updateContactList'])->name('basic-dialer.contact-lists.update');
    Route::post('/basic-dialer/contact-lists/item-options', [BasicDialerController::class, 'getContactListItemOptions'])->name('basic-dialer.contact-lists.item.options');
    Route::post('/basic-dialer/contact-lists/select-all', [BasicDialerController::class, 'selectAllContactLists'])->name('basic-dialer.contact-lists.select.all');
    Route::post('/basic-dialer/contact-lists/bulk-delete', [BasicDialerController::class, 'bulkDeleteContactLists'])->name('basic-dialer.contact-lists.bulk.delete');
    Route::get('/basic-dialer/contact-lists/{contactList}/contacts', [BasicDialerController::class, 'getContactsForList'])->name('basic-dialer.contact-lists.contacts');
    Route::delete('/basic-dialer/contact-lists/{contactList}/contacts/{contact}', [BasicDialerController::class, 'deleteContact'])->name('basic-dialer.contact-lists.contacts.destroy');

    // Inbound Webhooks
    Route::resource('/inbound-webhooks', InboundWebhooksController::class);
    Route::get('/outbound-webhooks', [\App\Http\Controllers\OutboundWebhookLogsController::class, 'index'])->name('outbound-webhooks.index');

    // Hotel rooms
    Route::resource('/hotel-rooms', HotelRoomController::class)->only(['index', 'store', 'update'])->whereUuid('hotel_room');
    Route::post('/hotel-rooms/item-options', [HotelRoomController::class, 'getItemOptions'])->name('hotel-rooms.item.options');
    Route::post('hotel-rooms/bulk-delete', [HotelRoomController::class, 'bulkDelete'])->name('hotel-rooms.bulk.delete');
    Route::post('hotel-rooms/bulk-store', [HotelRoomController::class, 'bulkStore'])->name('hotel-rooms.bulk.store');

    // Hotel room status
    Route::resource('/hotel-room-status', HotelRoomStatusController::class)->only(['index', 'store']);
    Route::post('/hotel-room-status/item-options', [HotelRoomStatusController::class, 'getItemOptions'])->name('hotel-room-status.item.options');
    Route::post('hotel-room-status/bulk-delete', [HotelRoomStatusController::class, 'bulkDelete'])->name('hotel-room-status.bulk.delete');

    // Hotel housekeeping
    Route::resource('/housekeeping', HotelHousekeepingDefinitionController::class)->only(['store']);
    Route::post('/housekeeping/item-options', [HotelHousekeepingDefinitionController::class, 'getItemOptions'])->name('housekeeping.item.options');
    Route::post('/housekeeping/default-codes', [HotelHousekeepingDefinitionController::class, 'defaultCodes'])->name('housekeeping.default-codes');


    // Emergency calls
    Route::resource('/emergency-calls', EmergencyCallController::class);
    Route::post('/emergency-calls/item-options', [EmergencyCallController::class, 'getItemOptions'])->name('emergency-calls.item.options');
    Route::post('/emergency-calls/bulk-delete', [EmergencyCallController::class, 'bulkDelete'])->name('emergency-calls.bulk.delete');
    Route::post('/emergency-calls/check-service-status', [EmergencyCallController::class, 'checkServiceStatus'])->name('emergency-calls.check.service.status');


    // Ring Groups
    Route::post('ring-groups', [RingGroupsController::class, 'store'])->name('ring-groups.store');
    Route::get('ring-groups/data', [RingGroupsController::class, 'getData'])->name('ring-groups.data');
    Route::put('ring-groups/{ring_group}', [RingGroupsController::class, 'update'])->name('ring-groups.update');
    Route::delete('ring-groups/{ring_group}', [RingGroupsController::class, 'destroy'])->name('ring-groups.destroy');
    Route::post('ring-groups/item-options', [RingGroupsController::class, 'getItemOptions'])->name('ring-groups.item.options');
    Route::post('ring-groups/bulk-delete', [RingGroupsController::class, 'bulkDelete'])->name('ring-groups.bulk.delete');
    Route::post('ring-groups/select-all', [RingGroupsController::class, 'selectAll'])->name('ring-groups.select.all');
    Route::post('ring-groups/duplicate', [RingGroupsController::class, 'duplicate'])->name('ring-groups.duplicate');
    Route::post('ring-groups/{ring_group}/get-greeting', [RingGroupsController::class, 'getGreeting'])->name('ring-groups.getGreeting');
    Route::post('ring-groups/{ring_group}/upload-greeting', [RingGroupsController::class, 'uploadGreeting'])->name('ring-groups.uploadGreeting');
    Route::post('ring-groups/{ring_group}/delete-greeting', [RingGroupsController::class, 'deleteGreeting'])->name('ring-groups.deleteGreeting');

    // Recordings Manager
    Route::get('recordings-manager/data', [RecordingsManagerController::class, 'getData'])->name('recordings-manager.data');
    Route::post('recordings-manager/bulk-delete', [RecordingsManagerController::class, 'bulkDelete'])->name('recordings-manager.bulk.delete');
    Route::post('recordings-manager/select-all', [RecordingsManagerController::class, 'selectAll'])->name('recordings-manager.select.all');

    // SIP Status
    Route::get('sip-status/data', [SipStatusController::class, 'data'])->name('sip-status.data');
    Route::post('sip-status/action', [SipStatusController::class, 'action'])->name('sip-status.action');

    // SIP Profiles
    Route::get('sip-profiles/data', [SipProfileController::class, 'getData'])->name('sip-profiles.data');
    Route::post('sip-profiles', [SipProfileController::class, 'store'])->name('sip-profiles.store');
    Route::post('sip-profiles/item-options', [SipProfileController::class, 'getItemOptions'])->name('sip-profiles.item.options');
    Route::post('sip-profiles/select-all', [SipProfileController::class, 'selectAll'])->name('sip-profiles.select.all');
    Route::post('sip-profiles/bulk-delete', [SipProfileController::class, 'bulkDelete'])->name('sip-profiles.bulk.delete');
    Route::post('sip-profiles/bulk-toggle', [SipProfileController::class, 'bulkToggle'])->name('sip-profiles.bulk.toggle');
    Route::post('sip-profiles/{sip_profile}/duplicate', [SipProfileController::class, 'duplicate'])->name('sip-profiles.duplicate');
    Route::put('sip-profiles/{sip_profile}', [SipProfileController::class, 'update'])->name('sip-profiles.update');
    Route::delete('sip-profiles/{sip_profile}', [SipProfileController::class, 'destroy'])->name('sip-profiles.destroy');

    // FreeSWITCH TLS (Let's Encrypt)
    Route::get('sip-status/tls', [LetsEncryptController::class, 'status'])->name('sip-status.tls.status');
    Route::post('sip-status/tls/config', [LetsEncryptController::class, 'saveConfig'])->name('sip-status.tls.config');
    Route::post('sip-status/tls/issue', [LetsEncryptController::class, 'issue'])->name('sip-status.tls.issue');
    Route::post('sip-status/tls/revoke', [LetsEncryptController::class, 'revoke'])->name('sip-status.tls.revoke');
    Route::post('sip-status/tls/generate-secret', [LetsEncryptController::class, 'generateSecret'])->name('sip-status.tls.generate-secret');

    // Ring Group AI Text-to-Speech & File Serving
    Route::post('ring-groups/{ring_group}/text-to-speech', [RingGroupsController::class, 'textToSpeech'])->name('ring-groups.textToSpeech');
    Route::post('ring-groups/apply-greeting', [RingGroupsController::class, 'applyGreetingFile'])->name('ring-groups.applyGreeting');
    // Route::get('ring-groups/serve-greeting/{domain}/{file}', [RingGroupsController::class, 'serveGreetingFile'])->name('ring-groups.serveGreeting');

    // Greetings
    Route::get('greetings', [GreetingsController::class, 'greetings'])->name('greetings.greetings');
    Route::post('/greetings/url', [GreetingsController::class, 'getGreetingUrl'])->name('greeting.url');
    Route::get('/greetings/serve/{file_name}', [GreetingsController::class, 'serveGreetingFile'])->name('greeting.file.serve');
    Route::post('/greetings/text-to-speech', [GreetingsController::class, 'textToSpeech'])->name('greetings.textToSpeech');
    Route::post('/greetings/apply', [GreetingsController::class, 'applyAIGreetingFile'])->name('greeting.file.apply');
    Route::post('greetings/delete-greeting', [GreetingsController::class, 'deleteGreetingFile'])->name('greetings.file.delete');
    Route::post('greetings/update-greeting', [GreetingsController::class, 'updateGreetingFile'])->name('greetings.file.update');
    Route::post('greetings/upload-greeting', [GreetingsController::class, 'uploadGreeting'])->name('greetings.file.upload');
    Route::post('/ivr/message/url', [GreetingsController::class, 'getIvrMessageUrl'])->name('ivr.message.url');
    Route::get('/ivr/message/serve/{file_name}', [GreetingsController::class, 'serveIvrMessageFile'])
        ->name('ivr.message.file.serve')
        ->where('file_name', '(.*)');

    // Business Hours
    Route::get('business-hours/data', [BusinessHoursController::class, 'getData'])->name('business-hours.data');
    Route::post('business-hours', [BusinessHoursController::class, 'store'])->name('business-hours.store');
    Route::put('business-hours/{business_hour}', [BusinessHoursController::class, 'update'])->name('business-hours.update');
    Route::post('business-hours/item-options', [BusinessHoursController::class, 'getItemOptions'])->name('business-hours.item.options');
    Route::post('business-hours/bulk-delete', [BusinessHoursController::class, 'bulkDelete'])->name('business-hours.bulk.delete');
    Route::post('business-hours/select-all', [BusinessHoursController::class, 'selectAll'])->name('business-hours.select.all');
    Route::post('business-hours/duplicate', [BusinessHoursController::class, 'duplicate'])->name('business-hours.duplicate');

    // Flags
    Route::get('flags/data', [FlagsController::class, 'getData'])->name('flags.data');
    Route::post('flags', [FlagsController::class, 'store'])->name('flags.store');
    Route::put('flags/{flag}', [FlagsController::class, 'update'])->name('flags.update');
    Route::post('flags/item-options', [FlagsController::class, 'getItemOptions'])->name('flags.item.options');
    Route::post('flags/select-all', [FlagsController::class, 'selectAll'])->name('flags.select.all');
    Route::post('flags/bulk-delete', [FlagsController::class, 'bulkDelete'])->name('flags.bulk.delete');
    Route::post('flags/bulk-toggle', [FlagsController::class, 'bulkToggle'])->name('flags.bulk.toggle');
    // Paging groups
    Route::get('paging-groups/data', [PagingGroupsController::class, 'getData'])->name('paging-groups.data');
    Route::post('paging-groups', [PagingGroupsController::class, 'store'])->name('paging-groups.store');
    Route::put('paging-groups/{paging_group}', [PagingGroupsController::class, 'update'])->name('paging-groups.update');
    Route::post('paging-groups/item-options', [PagingGroupsController::class, 'getItemOptions'])->name('paging-groups.item.options');
    Route::post('paging-groups/select-all', [PagingGroupsController::class, 'selectAll'])->name('paging-groups.select.all');
    Route::post('paging-groups/bulk-delete', [PagingGroupsController::class, 'bulkDelete'])->name('paging-groups.bulk.delete');
    Route::post('paging-groups/bulk-toggle', [PagingGroupsController::class, 'bulkToggle'])->name('paging-groups.bulk.toggle');

    // Holiday Hours
    Route::resource('/holiday-hours', HolidayHoursController::class)->whereUuid('holiday_hour');
    Route::post('/holiday-hours/item-options', [HolidayHoursController::class, 'getItemOptions'])->name('holiday-hours.item.options');
    Route::post('/holiday-hours/bulk-delete', [HolidayHoursController::class, 'bulkDelete'])->name('holiday-hours.bulk.delete');

    // Groups
    Route::post('groups', [GroupsController::class, 'store'])->name('groups.store');
    Route::put('groups/{group}', [GroupsController::class, 'update'])->name('groups.update');
    Route::get('groups/data', [GroupsController::class, 'getData'])->name('groups.data');
    Route::post('groups/item-options', [GroupsController::class, 'getItemOptions'])->name('groups.item.options');
    Route::post('groups/bulk-delete', [GroupsController::class, 'bulkDelete'])->name('groups.bulk.delete');
    Route::post('groups/clone', [GroupsController::class, 'cloneGroup'])->name('groups.clone');
    Route::post('groups/select-all', [GroupsController::class, 'selectAll'])->name('groups.select.all');
    Route::get('groups/{group}/members', [GroupsController::class, 'membersData'])->name('groups.members.data');
    Route::post('groups/{group}/members', [GroupsController::class, 'addMember'])->name('groups.members.store');
    Route::post('groups/{group}/members/delete', [GroupsController::class, 'deleteMembers'])->name('groups.members.delete');
    Route::get('groups/{group}/permissions/data', [GroupsController::class, 'permissionsData'])->name('groups.permissions.data');
    Route::post('groups/{group}/permissions/toggle', [GroupsController::class, 'togglePermissionAssignments'])->name('groups.permissions.toggle');
    Route::post('groups/{group}/permissions/reload', [GroupsController::class, 'reloadPermissionSession'])->name('groups.permissions.reload');

    // Menu Manager
    Route::get('menus/{menu}/data', [MenuManagerController::class, 'data'])->name('menus.data');
    Route::post('menus', [MenuManagerController::class, 'store'])->name('menus.store');
    Route::post('menus/{menu}/copy', [MenuManagerController::class, 'copy'])->name('menus.copy');
    Route::put('menus/{menu}', [MenuManagerController::class, 'update'])->name('menus.update');
    Route::delete('menus/{menu}', [MenuManagerController::class, 'destroy'])->name('menus.destroy');
    Route::post('menus/{menu}/items', [MenuManagerController::class, 'storeItem'])->name('menus.items.store');
    Route::post('menus/{menu}/items/bulk-groups', [MenuManagerController::class, 'bulkUpdateItemGroups'])->name('menus.items.bulk-groups');
    Route::put('menus/{menu}/items/{menuItem}', [MenuManagerController::class, 'updateItem'])->name('menus.items.update');
    Route::delete('menus/{menu}/items/{menuItem}', [MenuManagerController::class, 'destroyItem'])->name('menus.items.destroy');
    Route::post('menus/{menu}/items/bulk-delete', [MenuManagerController::class, 'bulkDestroyItems'])->name('menus.items.bulk-destroy');

    // Activity Log
    Route::get('activities/data', [ActivityLogController::class, 'getData'])->name('activities.data');

    // Whitelisted Numbers
    Route::get('whitelisted-numbers/data', [WhitelistedNumbersController::class, 'getData'])->name('whitelisted-numbers.data');
    Route::post('whitelisted-numbers/select-all', [WhitelistedNumbersController::class, 'selectAll'])->name('whitelisted-numbers.select.all');
    Route::post('whitelisted-numbers/bulk-delete', [WhitelistedNumbersController::class, 'bulkDelete'])->name('whitelisted-numbers.bulk.delete');
    Route::resource('whitelisted-numbers', WhitelistedNumbersController::class)->only(['store', 'destroy']);

    // Reports
    Route::get('reports/data', [ReportsController::class, 'getData'])->name('reports.data');
    Route::post('reports/generate', [ReportsController::class, 'store'])->name('reports.generate');

    // Pro Features
    Route::get('pro-features/data', [ProFeaturesController::class, 'getData'])->name('pro-features.data');
    Route::post('pro-features/select-all', [ProFeaturesController::class, 'selectAll'])->name('pro-features.select.all');
    Route::post('pro-features/item-options', [ProFeaturesController::class, 'getItemOptions'])->name('pro-features.item.options');
    Route::post('pro-features/install', [ProFeaturesController::class, 'install'])->name('pro-features.install');
    Route::post('pro-features/uninstall', [ProFeaturesController::class, 'uninstall'])->name('pro-features.uninstall');
    Route::resource('pro-features', ProFeaturesController::class)->only(['update', 'destroy']);

    // Domain Groups
    Route::get('domain-groups/data', [DomainGroupsController::class, 'getData'])->name('domain-groups.data');
    Route::post('domain-groups', [DomainGroupsController::class, 'store'])->name('domain-groups.store');
    Route::put('domain-groups/{domain_group}', [DomainGroupsController::class, 'update'])->name('domain-groups.update');
    Route::post('domain-groups/item-options', [DomainGroupsController::class, 'getItemOptions'])->name('domain-groups.item.options');
    Route::post('domain-groups/bulk-delete', [DomainGroupsController::class, 'bulkDelete'])->name('domain-groups.bulk.delete');
    Route::post('domain-groups/select-all', [DomainGroupsController::class, 'selectAll'])->name('domain-groups.select.all');

    // Users
    Route::get('users/data', [UserController::class, 'getData'])->name('users.data');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('users/item-options', [UserController::class, 'getItemOptions'])->name('users.item.options');
    Route::post('users/bulk-delete', [UserController::class, 'bulkDelete'])->name('users.bulk.delete');
    Route::post('users/select-all', [UserController::class, 'selectAll'])->name('users.select.all');
    Route::get('ldap-directories', [LdapDirectoryController::class, 'index'])->name('ldap-directories.index');
    Route::get('scheduled-jobs/active-node', [ScheduledJobCoordinationController::class, 'show'])->name('scheduled-jobs.active-node.show');
    Route::post('scheduled-jobs/nodes/discover', [ScheduledJobCoordinationController::class, 'discover'])->name('scheduled-jobs.nodes.discover');
    Route::post('scheduled-jobs/nodes/{node}/approve', [ScheduledJobCoordinationController::class, 'approve'])->name('scheduled-jobs.nodes.approve');
    Route::post('scheduled-jobs/nodes/{node}/retire', [ScheduledJobCoordinationController::class, 'retire'])->name('scheduled-jobs.nodes.retire');
    Route::delete('scheduled-jobs/nodes/{node}', [ScheduledJobCoordinationController::class, 'remove'])->name('scheduled-jobs.nodes.remove');
    Route::put('scheduled-jobs/active-node', [ScheduledJobCoordinationController::class, 'updateOwner'])->name('scheduled-jobs.active-node.update');
    Route::post('scheduled-jobs/active-node/force', [ScheduledJobCoordinationController::class, 'force'])->name('scheduled-jobs.active-node.force');
    Route::post('scheduled-jobs/handoffs/{handoff}/force', [ScheduledJobCoordinationController::class, 'forceHandoff'])->name('scheduled-jobs.handoffs.force');
    Route::post('scheduled-jobs/coordination-secret/rotate', [ScheduledJobCoordinationController::class, 'rotateSecret'])->name('scheduled-jobs.secret.rotate');
    Route::post('ldap-directories', [LdapDirectoryController::class, 'store'])->name('ldap-directories.store');
    Route::put('ldap-directories/{directory}', [LdapDirectoryController::class, 'update'])->name('ldap-directories.update');
    Route::delete('ldap-directories/{directory}', [LdapDirectoryController::class, 'destroy'])->name('ldap-directories.destroy');
    Route::post('ldap-directories/{directory}/test', [LdapDirectoryController::class, 'test'])->name('ldap-directories.test');
    Route::post('ldap-directories/{directory}/sync', [LdapDirectoryController::class, 'sync'])->name('ldap-directories.sync');
    Route::get('ldap-directories/{directory}/mappings', [LdapDirectoryController::class, 'mappings'])->name('ldap-directories.mappings');
    Route::put('ldap-directories/{directory}/mappings', [LdapDirectoryController::class, 'updateMappings'])->name('ldap-directories.mappings.update');
    Route::get('ldap-directories/{directory}/groups/{group}/members', [LdapDirectoryController::class, 'groupMembers'])
        ->name('ldap-directories.groups.members');

    // Extensions
    Route::post('extensions', [ExtensionsController::class, 'store'])->name('extensions.store');
    Route::put('extensions/company-caller-id/{domain}', [CompanyCallerIdController::class, 'update'])->name('extensions.company-caller-id.update');
    Route::put('extensions/{extension}', [ExtensionsController::class, 'update'])->name('extensions.update');
    Route::get('extensions/data', [ExtensionsController::class, 'getData'])->name('extensions.data');
    Route::post('extensions/item-options', [ExtensionsController::class, 'getItemOptions'])->name('extensions.item.options');
    Route::post('extensions/bulk-update', [ExtensionsController::class, 'bulkUpdate'])->name('extensions.bulk.update');
    Route::post('extensions/bulk-delete', [ExtensionsController::class, 'bulkDelete'])->name('extensions.bulk.delete');
    Route::post('extensions/select-all', [ExtensionsController::class, 'selectAll'])->name('extensions.select.all');
    Route::get('/extensions/registrations', [ExtensionsController::class, 'registrations'])->name('extensions.registrations');
    Route::get('/extensions/ringotel-status', [ExtensionsController::class, 'ringotelStatus'])->name('extensions.ringotel.status');
    Route::get('/extensions/{extension}/devices', [ExtensionsController::class, 'devices'])->name('extensions.devices');
    Route::get('/extensions/{extension}/sip-credentials', [ExtensionsController::class, 'sipCredentials'])->name('extensions.sip.credentials');
    Route::post('/extensions/{extension}/regenerate-sip-credentials', [ExtensionsController::class, 'regenerateSipCredentials'])->name('extensions.sip.credentials.regenerate');
    Route::get('/extensions/template/download', [ExtensionsController::class, 'downloadTemplate'])->name('extensions.template.download');
    Route::post('/extensions/import', [ExtensionsController::class, 'import'])->name('extensions.import');
    Route::post('/extensions/make-user', [ExtensionsController::class, 'makeUser'])->name('extensions.make.user');
    Route::post('/extensions/make-users', [ExtensionsController::class, 'bulkMakeUsers'])->name('extensions.make.users');
    Route::post('/extensions/password', [ExtensionsController::class, 'updatePassword'])->name('extensions.password.update');
    Route::post('/extensions/welcome-email/options', [ExtensionWelcomeEmailController::class, 'options'])->name('extensions.welcome-email.options');
    Route::post('/extensions/welcome-email/send', [ExtensionWelcomeEmailController::class, 'send'])->name('extensions.welcome-email.send');

    // Mobile Apps
    Route::post('/apps/users/bulk-action', [AppsController::class, 'bulkUserAction'])->name('apps.users.bulk-action');

    // Extension statistics
    //Route::get('/extension-statistics/data', [ExtensionStatisticsController::class, 'getData'])->name('extension-statistics.data');

    // Voicemails
    Route::post('voicemails', [VoicemailController::class, 'store'])->name('voicemails.store');
    Route::put('voicemails/{voicemail}', [VoicemailController::class, 'update'])->name('voicemails.update');
    Route::get('voicemails/data', [VoicemailController::class, 'getData'])->name('voicemails.data');
    Route::post('voicemails/item-options', [VoicemailController::class, 'getItemOptions'])->name('voicemails.item.options');
    Route::post('/voicemails/bulk-delete', [VoicemailController::class, 'bulkDelete'])->name('voicemails.bulk.delete');
    Route::post('/voicemails/select-all', [VoicemailController::class, 'selectAll'])->name('voicemails.select.all');
    Route::post('/voicemails/{voicemail}/text-to-speech', [VoicemailController::class, 'textToSpeech'])->name('voicemails.textToSpeech');
    Route::post('/voicemails/{voicemail}/text-to-speech-for-name', [VoicemailController::class, 'textToSpeechForName'])->name('voicemails.textToSpeechForName');
    Route::get('/voicemail/{domain}/{voicemail_id}/{file}', [VoicemailController::class, 'serveVoicemailFile'])->name('voicemail.file.serve');
    Route::get('/voicemails/{voicemail}/greetings', [VoicemailController::class, 'getGreetings'])->name('voicemails.getGreetings');
    Route::post('/voicemail/apply-greeting', [VoicemailController::class, 'applyVoicemailFile'])->name('voicemail.file.apply');
    Route::post('/voicemail/{domain}/{voicemail}/{file}/name', [VoicemailController::class, 'applyVoicemailFileForName'])->name('voicemail.file.name.apply');
    Route::post('/voicemail/{voicemail}/greeting', [VoicemailController::class, 'getVoicemailGreeting'])->name('voicemail.greeting');
    Route::post('voicemails/{voicemail}/delete-greeting', [VoicemailController::class, 'deleteGreeting'])->name('voicemails.deleteGreeting');
    Route::post('voicemails/{voicemail}/upload-greeting', [VoicemailController::class, 'uploadGreeting'])->name('voicemails.uploadGreeting');
    Route::post('/voicemail/{voicemail}/recorded-name', [VoicemailController::class, 'getRecordedName'])->name('voicemail.recorded_name');
    Route::post('voicemails/{voicemail}/delete-recorded-name', [VoicemailController::class, 'deleteRecordedName'])->name('voicemails.deleteRecordedName');
    Route::post('voicemails/{voicemail}/upload-recorded-name', [VoicemailController::class, 'uploadRecordedName'])->name('voicemails.uploadRecordedName');

    // Voicemail Messages
    Route::get('/voicemails/messages/data', [VoicemailMessagesController::class, 'getData'])->name('voicemails.messages.data');
    Route::get('/voicemails/messages/recording', [VoicemailMessagesController::class, 'getRecording'])->name('voicemails.messages.recording');
    Route::get('/voicemails/messages/{uuid}/file', [VoicemailMessagesController::class, 'getFile'])->name('voicemails.messages.file');
    Route::post('/voicemails/messages/get-url', [VoicemailMessagesController::class, 'getVoicemailMessageUrl'])->name('voicemail.message.url');
    Route::post('/voicemails/messages/bulk-delete', [VoicemailMessagesController::class, 'bulkDelete'])->name('voicemails.messages.bulk.delete');
    Route::post('/voicemails/messages/select-all', [VoicemailMessagesController::class, 'selectAll'])->name('voicemails.messages.select.all');
    Route::post('/voicemails/messages/status', [VoicemailMessagesController::class, 'updateStatus'])->name('voicemails.messages.update-status');
    Route::get('/voicemails/messages/{message}', [VoicemailMessagesController::class, 'getVoicemailMessage'])->name('voicemail.message');
    Route::delete('/voicemails/messages/{message}', [VoicemailMessagesController::class, 'destroy'])->name('voicemails.messages.destroy');
    Route::get('/voicemails/messages/{message}/download', [VoicemailMessagesController::class, 'downloadVoicemailMessage'])->name('downloadVoicemailMessage');
    Route::get('/voicemails/messages/{message}/delete', [VoicemailMessagesController::class, 'deleteVoicemailMessage'])->name('deleteVoicemailMessage');

    // Virtual Receptionist
    Route::post('virtual-receptionists', [VirtualReceptionistController::class, 'store'])->name('virtual-receptionists.store');
    Route::put('virtual-receptionists/{virtual_receptionist}', [VirtualReceptionistController::class, 'update'])->name('virtual-receptionists.update');
    Route::get('virtual-receptionists/data', [VirtualReceptionistController::class, 'getData'])->name('virtual-receptionists.data');
    Route::post('virtual-receptionists/item-options', [VirtualReceptionistController::class, 'getItemOptions'])->name('virtual-receptionists.item.options');
    Route::post('/virtual-receptionists/bulk-delete', [VirtualReceptionistController::class, 'bulkDelete'])->name('virtual-receptionists.bulk.delete');
    Route::post('/virtual-receptionists/select-all', [VirtualReceptionistController::class, 'selectAll'])->name('virtual-receptionists.select.all');
    Route::post('/virtual-receptionists/{virtual_receptionist}/greeting', [VirtualReceptionistController::class, 'getVirtualReceptionistGreeting'])->name('virtual-receptionist.greeting');
    Route::post('/virtual-receptionists/greeting/apply', [VirtualReceptionistController::class, 'applyGreeting'])->name('virtual-receptionist.greeting.apply');
    Route::post('/virtual-receptionists/key/create', [VirtualReceptionistController::class, 'createKey'])->name('virtual-receptionist.key.create');
    Route::put('/virtual-receptionists/key/update', [VirtualReceptionistController::class, 'updateKey'])->name('virtual-receptionist.key.update');
    Route::post('/virtual-receptionists/key/delete', [VirtualReceptionistController::class, 'destroyKey'])->name('virtual-receptionist.key.destroy');
    Route::get('/virtual-receptionists/greetings', [VirtualReceptionistController::class, 'getGreetings'])->name('virtual-receptionists.getGreetings');

    // Inbound Webhooks
    Route::get('/inbound-webhooks/data', [InboundWebhooksController::class, 'getData'])->name('inbound-webhooks.data');

    // User logs
    Route::get('user-logs/data', [UserLogsController::class, 'getData'])->name('user-logs.data');
    Route::post('user-logs/select-all', [UserLogsController::class, 'selectAll'])->name('user-logs.select.all');

    // Database Transactions
    Route::get('database-transactions/data', [DatabaseTransactionController::class, 'getData'])->name('database-transactions.data');
    Route::get('database-transactions/{database_transaction}', [DatabaseTransactionController::class, 'show'])->name('database-transactions.show');

    // Devices 
    Route::post('devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::put('devices/{device}', [DeviceController::class, 'update'])->whereUuid('device')->name('devices.update');
    Route::get('/devices/data', [DeviceController::class, 'getData'])->name('devices.data');
    Route::post('/devices/bulk-update', [DeviceController::class, 'bulkUpdate'])->name('devices.bulk.update');
    Route::post('/devices/bulk-delete', [DeviceController::class, 'bulkDelete'])->name('devices.bulk.delete');
    Route::post('/devices/restart', [DeviceController::class, 'restart'])->name('devices.restart');
    Route::post('/devices/sync', [DeviceController::class, 'sync'])->name('devices.sync');
    Route::get('/devices/{device}/provisioning-preview', [ProvisioningController::class, 'previewDevice'])->name('devices.provisioning-preview');
    Route::post('/devices/select-all', [DeviceController::class, 'selectAll'])->name('devices.select.all');
    Route::post('devices/item-options', [DeviceController::class, 'getItemOptions'])->name('devices.item.options');
    Route::post('devices/assign', [DeviceController::class, 'assign'])->name('devices.assign');
    Route::post('devices/bulk-unassign', [DeviceController::class, 'bulkUnassign'])->name('devices.bulk.unassign');

    // Device Key Templates
    Route::get('/device-key-templates/data', [DeviceKeyTemplateController::class, 'getData'])->name('device-key-templates.data');
    Route::post('/device-key-templates', [DeviceKeyTemplateController::class, 'store'])->name('device-key-templates.store');
    Route::put('/device-key-templates/{device_key_template}', [DeviceKeyTemplateController::class, 'update'])->name('device-key-templates.update');
    Route::post('/device-key-templates/item-options', [DeviceKeyTemplateController::class, 'getItemOptions'])->name('device-key-templates.item.options');
    Route::post('/device-key-templates/select-all', [DeviceKeyTemplateController::class, 'selectAll'])->name('device-key-templates.select.all');
    Route::post('/device-key-templates/duplicate', [DeviceKeyTemplateController::class, 'duplicate'])->name('device-key-templates.duplicate');
    Route::post('/device-key-templates/copy-to-domain', [DeviceKeyTemplateController::class, 'copyToDomain'])->name('device-key-templates.copy-to-domain');
    Route::post('/device-key-templates/bulk-delete', [DeviceKeyTemplateController::class, 'bulkDelete'])->name('device-key-templates.bulk.delete');
    Route::post('/devices/{device}/key-templates', [DeviceKeyTemplateController::class, 'storeFromDevice'])->name('devices.key-templates.store-from-device');

    // Device Profiles
    Route::get('/device-profiles/data', [DeviceProfileController::class, 'getData'])->name('device-profiles.data');
    Route::post('/device-profiles', [DeviceProfileController::class, 'store'])->name('device-profiles.store');
    Route::put('/device-profiles/{device_profile}', [DeviceProfileController::class, 'update'])->name('device-profiles.update');
    Route::post('/device-profiles/item-options', [DeviceProfileController::class, 'getItemOptions'])->name('device-profiles.item.options');
    Route::post('/device-profiles/select-all', [DeviceProfileController::class, 'selectAll'])->name('device-profiles.select.all');
    Route::post('/device-profiles/bulk-copy', [DeviceProfileController::class, 'bulkCopy'])->name('device-profiles.bulk.copy');
    Route::post('/device-profiles/bulk-toggle', [DeviceProfileController::class, 'bulkToggle'])->name('device-profiles.bulk.toggle');
    Route::post('/device-profiles/bulk-delete', [DeviceProfileController::class, 'bulkDelete'])->name('device-profiles.bulk.delete');

    // Phonebooks
    Route::get('/phonebooks/data', [PhonebookManagerController::class, 'getData'])->name('phonebooks.data');
    Route::post('/phonebooks', [PhonebookManagerController::class, 'store'])->name('phonebooks.store');
    Route::put('/phonebooks/{phonebook}', [PhonebookManagerController::class, 'update'])->name('phonebooks.update');
    Route::post('/phonebooks/item-options', [PhonebookManagerController::class, 'getItemOptions'])->name('phonebooks.item.options');
    Route::post('/phonebooks/select-all', [PhonebookManagerController::class, 'selectAll'])->name('phonebooks.select.all');
    Route::post('/phonebooks/copy-to-domain', [PhonebookManagerController::class, 'copyToDomain'])->name('phonebooks.copy-to-domain');
    Route::post('/phonebooks/bulk-delete', [PhonebookManagerController::class, 'bulkDelete'])->name('phonebooks.bulk.delete');
    Route::get('/phonebooks/{phonebook}/preview', [PhonebookManagerController::class, 'preview'])->name('phonebooks.preview');

    // Call Webhooks
    Route::get('/call-webhooks', [CallWebhookController::class, 'show'])->name('call-webhooks.show');
    Route::put('/call-webhooks', [CallWebhookController::class, 'save'])->name('call-webhooks.save');
    Route::post('/call-webhooks/test', [CallWebhookController::class, 'test'])->name('call-webhooks.test');
    Route::post('/call-webhooks/rotate-secret', [CallWebhookController::class, 'rotateSecret'])->name('call-webhooks.rotate-secret');
    Route::delete('/call-webhooks', [CallWebhookController::class, 'destroy'])->name('call-webhooks.destroy');

    // Mobile app account settings
    Route::get('apps/summary', [MobileAppSettingsController::class, 'summary'])->name('apps.summary');
    Route::get('apps/settings/{scope}', [MobileAppSettingsController::class, 'settings'])->name('apps.settings');
    Route::put('apps/settings/{scope}', [MobileAppSettingsController::class, 'saveSettings'])->name('apps.settings.update');
    Route::put('apps/default-provider', [MobileAppSettingsController::class, 'makeDefault'])->name('apps.default-provider');
    Route::put('apps/accounts/provider', [MobileAppSettingsController::class, 'bulkProvider'])->name('apps.accounts.provider');
    Route::get('apps/accounts/{domain}', [MobileAppSettingsController::class, 'account'])->whereUuid('domain')->name('apps.accounts.show');
    Route::put('apps/accounts/{domain}', [MobileAppSettingsController::class, 'saveAccount'])->whereUuid('domain')->name('apps.accounts.update');
    Route::get('apps/fonimo/customer', [MobileAppSettingsController::class, 'customerSettings'])->name('apps.fonimo.customer.show');
    Route::match(['post', 'put', 'delete'], 'apps/fonimo/customer', [MobileAppSettingsController::class, 'customer'])->name('apps.fonimo.customer');
    Route::get('apps/data', [AppsController::class, 'getData'])->name('apps.data');
    Route::post('apps/select-all', [AppsController::class, 'selectAll'])->name('apps.select.all');
    Route::post('apps/item-options', [AppsController::class, 'getItemOptions'])->name('apps.item.options');
    Route::post('/apps/organization/create', [AppsController::class, 'createOrganization'])->name('apps.organization.create');
    Route::put('/apps/organization/update', [AppsController::class, 'updateOrganization'])->name('apps.organization.update');
    Route::post('/apps/organization/destroy', [AppsController::class, 'destroyOrganization'])->name('apps.organization.destroy');
    Route::post('/apps/organization/all', [AppsController::class, 'getOrganizations'])->name('apps.organization.all');
    Route::post('/apps/organization/pair', [AppsController::class, 'pairOrganization'])->name('apps.organization.pair');
    Route::post('/apps/connection/create', [AppsController::class, 'createConnection'])->name('apps.connection.create');
    Route::put('/apps/connection/update', [AppsController::class, 'updateConnection'])->name('apps.connection.update');
    Route::post('/apps/connection/delete', [AppsController::class, 'destroyConnection'])->name('apps.connection.destroy');
    Route::post('/apps/sync-users', [AppsController::class, 'syncUsers'])->name('apps.users.sync');

    // Sansay Registrations
    Route::get('sansay/registrations/data', [SansayRegistrationsController::class, 'getData'])->name('sansay.registrations.data');
    Route::post('sansay/registrations/select-all', [SansayRegistrationsController::class, 'selectAll'])->name('sansay.registrations.select.all');
    Route::post('sansay/registrations/delete', [SansayRegistrationsController::class, 'destroy'])->name('sansay.registrations.delete');

    // Sansay Active Calls
    Route::get('/sansay/active-calls/data', [SansayActiveCallsController::class, 'getData'])->name('sansay.active-calls.data');
    Route::post('/sansay/active-calls/select-all', [SansayActiveCallsController::class, 'selectAll'])->name('sansay.active-calls.select.all');
    Route::post('/sansay/active-calls/delete', [SansayActiveCallsController::class, 'destroy'])->name('sansay.active-calls.delete');

    // Active Calls
    Route::get('/active-calls/data', [ActiveCallsController::class, 'getData'])->name('active-calls.data');
    Route::post('/active-calls/select-all', [ActiveCallsController::class, 'selectAll'])->name('active-calls.select.all');
    Route::post('/active-calls/action', [ActiveCallsController::class, 'handleAction'])->name('active-calls.action');

    // Registrations
    Route::get('/registrations/data', [RegistrationsController::class, 'getData'])->name('registrations.data');
    Route::post('/registrations/select-all', [RegistrationsController::class, 'selectAll'])->name('registrations.select.all');
    Route::post('/registrations/action', [RegistrationsController::class, 'handleAction'])->name('registrations.action');

    // Gateways
    Route::post('gateways', [GatewayController::class, 'store'])->name('gateways.store');
    Route::post('gateways/preferred-carrier', [GatewayController::class, 'storePreferredCarrier'])->name('gateways.preferred-carrier.store');
    Route::put('gateways/{gateway}', [GatewayController::class, 'update'])->name('gateways.update');
    Route::get('/gateways/data', [GatewayController::class, 'getData'])->name('gateways.data');
    Route::post('/gateways/item-options', [GatewayController::class, 'getItemOptions'])->name('gateways.item.options');
    Route::post('/gateways/select-all', [GatewayController::class, 'selectAll'])->name('gateways.select.all');
    Route::post('/gateways/bulk-delete', [GatewayController::class, 'bulkDelete'])->name('gateways.bulk.delete');
    Route::post('/gateways/bulk-copy', [GatewayController::class, 'bulkCopy'])->name('gateways.bulk.copy');
    Route::post('/gateways/bulk-toggle', [GatewayController::class, 'bulkToggle'])->name('gateways.bulk.toggle');
    Route::post('/gateways/bulk-start', [GatewayController::class, 'bulkStart'])->name('gateways.bulk.start');
    Route::post('/gateways/bulk-stop', [GatewayController::class, 'bulkStop'])->name('gateways.bulk.stop');

    // Access Controls
    Route::post('access-controls', [AccessControlController::class, 'store'])->name('access-controls.store');
    Route::put('access-controls/{access_control}', [AccessControlController::class, 'update'])->name('access-controls.update');
    Route::get('/access-controls/data', [AccessControlController::class, 'getData'])->name('access-controls.data');
    Route::post('/access-controls/item-options', [AccessControlController::class, 'getItemOptions'])->name('access-controls.item.options');
    Route::post('/access-controls/select-all', [AccessControlController::class, 'selectAll'])->name('access-controls.select.all');
    Route::post('/access-controls/bulk-delete', [AccessControlController::class, 'bulkDelete'])->name('access-controls.bulk.delete');
    Route::post('/access-controls/bulk-copy', [AccessControlController::class, 'bulkCopy'])->name('access-controls.bulk.copy');
    Route::post('/access-controls/reload', [AccessControlController::class, 'reload'])->name('access-controls.reload');

    // Dialplans
    Route::post('dialplans', [DialplanController::class, 'store'])->name('dialplans.store');
    Route::put('dialplans/{dialplan}', [DialplanController::class, 'update'])->name('dialplans.update');
    Route::get('/dialplans/data', [DialplanController::class, 'getData'])->name('dialplans.data');
    Route::post('/dialplans/item-options', [DialplanController::class, 'getItemOptions'])->name('dialplans.item.options');
    Route::post('/dialplans/outbound-routes/options', [DialplanController::class, 'getOutboundRouteOptions'])->name('dialplans.outbound-routes.options');
    Route::post('/dialplans/outbound-routes', [DialplanController::class, 'storeOutboundRoute'])->name('dialplans.outbound-routes.store');
    Route::post('/dialplans/outbound-routes/copy-to-domain', [DialplanController::class, 'copyOutboundRoutesToDomain'])->name('dialplans.outbound-routes.copy-to-domain');
    Route::post('/dialplans/select-all', [DialplanController::class, 'selectAll'])->name('dialplans.select.all');
    Route::post('/dialplans/bulk-delete', [DialplanController::class, 'bulkDelete'])->name('dialplans.bulk.delete');
    Route::post('/dialplans/bulk-copy', [DialplanController::class, 'bulkCopy'])->name('dialplans.bulk.copy');
    Route::post('/dialplans/bulk-toggle', [DialplanController::class, 'bulkToggle'])->name('dialplans.bulk.toggle');

    // Call Flows
    Route::post('call-flows', [CallFlowController::class, 'store'])->name('call-flows.store');
    Route::put('call-flows/{call_flow}', [CallFlowController::class, 'update'])->name('call-flows.update');
    Route::get('/call-flows/data', [CallFlowController::class, 'getData'])->name('call-flows.data');
    Route::post('/call-flows/item-options', [CallFlowController::class, 'getItemOptions'])->name('call-flows.item.options');
    Route::post('/call-flows/groups', [CallFlowController::class, 'storeGroup'])->name('call-flows.groups.store');
    Route::post('/call-flows/select-all', [CallFlowController::class, 'selectAll'])->name('call-flows.select.all');
    Route::post('/call-flows/bulk-delete', [CallFlowController::class, 'bulkDelete'])->name('call-flows.bulk.delete');
    Route::post('/call-flows/bulk-copy', [CallFlowController::class, 'bulkCopy'])->name('call-flows.bulk.copy');
    Route::post('/call-flows/bulk-toggle', [CallFlowController::class, 'bulkToggle'])->name('call-flows.bulk.toggle');

    // Dynamic Routes
    Route::post('dynamic-routes', [DynamicRouteController::class, 'store'])->name('dynamic-routes.store');
    Route::put('dynamic-routes/{dynamic_route}', [DynamicRouteController::class, 'update'])->name('dynamic-routes.update');
    Route::get('dynamic-routes/data', [DynamicRouteController::class, 'getData'])->name('dynamic-routes.data');
    Route::post('dynamic-routes/item-options', [DynamicRouteController::class, 'getItemOptions'])->name('dynamic-routes.item.options');
    Route::post('dynamic-routes/select-all', [DynamicRouteController::class, 'selectAll'])->name('dynamic-routes.select.all');
    Route::post('dynamic-routes/bulk-delete', [DynamicRouteController::class, 'bulkDelete'])->name('dynamic-routes.bulk.delete');
    Route::post('dynamic-routes/bulk-toggle', [DynamicRouteController::class, 'bulkToggle'])->name('dynamic-routes.bulk.toggle');

    // Bridges
    Route::post('bridges', [BridgeController::class, 'store'])->name('bridges.store');
    Route::put('bridges/{bridge}', [BridgeController::class, 'update'])->name('bridges.update');
    Route::get('/bridges/data', [BridgeController::class, 'getData'])->name('bridges.data');
    Route::post('/bridges/item-options', [BridgeController::class, 'getItemOptions'])->name('bridges.item.options');
    Route::post('/bridges/select-all', [BridgeController::class, 'selectAll'])->name('bridges.select.all');
    Route::post('/bridges/bulk-copy', [BridgeController::class, 'bulkCopy'])->name('bridges.bulk.copy');
    Route::post('/bridges/bulk-delete', [BridgeController::class, 'bulkDelete'])->name('bridges.bulk.delete');
    Route::post('/bridges/bulk-toggle', [BridgeController::class, 'bulkToggle'])->name('bridges.bulk.toggle');

    // PIN Numbers
    Route::post('pin-numbers', [PinNumberController::class, 'store'])->name('pin-numbers.store');
    Route::put('pin-numbers/{pin_number}', [PinNumberController::class, 'update'])->name('pin-numbers.update');
    Route::get('/pin-numbers/data', [PinNumberController::class, 'getData'])->name('pin-numbers.data');
    Route::post('/pin-numbers/item-options', [PinNumberController::class, 'getItemOptions'])->name('pin-numbers.item.options');
    Route::post('/pin-numbers/select-all', [PinNumberController::class, 'selectAll'])->name('pin-numbers.select.all');
    Route::post('/pin-numbers/bulk-copy', [PinNumberController::class, 'bulkCopy'])->name('pin-numbers.bulk.copy');
    Route::post('/pin-numbers/bulk-delete', [PinNumberController::class, 'bulkDelete'])->name('pin-numbers.bulk.delete');
    Route::post('/pin-numbers/bulk-toggle', [PinNumberController::class, 'bulkToggle'])->name('pin-numbers.bulk.toggle');

    // Call Blocks
    Route::post('call-blocks', [CallBlockController::class, 'store'])->name('call-blocks.store');
    Route::put('call-blocks/{call_block}', [CallBlockController::class, 'update'])->name('call-blocks.update');
    Route::get('/call-blocks/data', [CallBlockController::class, 'getData'])->name('call-blocks.data');
    Route::post('/call-blocks/item-options', [CallBlockController::class, 'getItemOptions'])->name('call-blocks.item.options');
    Route::post('/call-blocks/select-all', [CallBlockController::class, 'selectAll'])->name('call-blocks.select.all');
    Route::post('/call-blocks/bulk-delete', [CallBlockController::class, 'bulkDelete'])->name('call-blocks.bulk.delete');
    Route::post('/call-blocks/bulk-toggle', [CallBlockController::class, 'bulkToggle'])->name('call-blocks.bulk.toggle');

    Route::post('wakeup-calls', [WakeupCallsController::class, 'store'])->name('wakeup-calls.store');
    Route::put('wakeup-calls/{wakeup_call}', [WakeupCallsController::class, 'update'])->name('wakeup-calls.update');
    Route::delete('wakeup-calls/{wakeup_call}', [WakeupCallsController::class, 'destroy'])->name('wakeup-calls.destroy');
    Route::get('/wakeup-calls/data', [WakeupCallsController::class, 'getData'])->name('wakeup-calls.data');
    Route::post('/wakeup-calls/item-options', [WakeupCallsController::class, 'getItemOptions'])->name('wakeup-calls.item.options');
    Route::post('/wakeup-calls/select-all', [WakeupCallsController::class, 'selectAll'])->name('wakeup-calls.select.all');
    Route::post('/wakeup-calls/bulk-delete', [WakeupCallsController::class, 'bulkDelete'])->name('wakeup-calls.bulk.delete');
    Route::post('wakeup-calls/settings', [WakeupCallsController::class, 'getSettings'])->name('wakeup-calls.settings');
    Route::put('wakeup-calls/settings/update', [WakeupCallsController::class, 'updateSettings'])->name('wakeup-calls.settings.update');

    // Scheduled Announcements
    Route::get('scheduled-announcements/data', [ScheduledAnnouncementController::class, 'data'])->name('scheduled-announcements.data');
    Route::post('scheduled-announcements/schedules', [ScheduledAnnouncementController::class, 'storeSchedule'])->name('scheduled-announcements.schedules.store');
    Route::put('scheduled-announcements/schedules/{schedule}', [ScheduledAnnouncementController::class, 'updateSchedule'])->name('scheduled-announcements.schedules.update');
    Route::delete('scheduled-announcements/schedules/{schedule}', [ScheduledAnnouncementController::class, 'destroySchedule'])->name('scheduled-announcements.schedules.destroy');
    Route::post('scheduled-announcements/events', [ScheduledAnnouncementController::class, 'storeEvent'])->name('scheduled-announcements.events.store');
    Route::put('scheduled-announcements/events/{event}', [ScheduledAnnouncementController::class, 'updateEvent'])->name('scheduled-announcements.events.update');
    Route::delete('scheduled-announcements/events/{event}', [ScheduledAnnouncementController::class, 'destroyEvent'])->name('scheduled-announcements.events.destroy');
    Route::post('scheduled-announcements/events/{event}/run', [ScheduledAnnouncementController::class, 'runEvent'])->name('scheduled-announcements.events.run');
    Route::post('scheduled-announcements/exceptions', [ScheduledAnnouncementController::class, 'storeException'])->name('scheduled-announcements.exceptions.store');
    Route::put('scheduled-announcements/exceptions/{exception}', [ScheduledAnnouncementController::class, 'updateException'])->name('scheduled-announcements.exceptions.update');
    Route::delete('scheduled-announcements/exceptions/{exception}', [ScheduledAnnouncementController::class, 'destroyException'])->name('scheduled-announcements.exceptions.destroy');

    // Conference Centers
    Route::post('conference-centers', [ConferenceCenterController::class, 'store'])->name('conference-centers.store');
    Route::put('conference-centers/{conference_center}', [ConferenceCenterController::class, 'update'])->name('conference-centers.update');
    Route::get('/conference-centers/data', [ConferenceCenterController::class, 'getData'])->name('conference-centers.data');
    Route::post('/conference-centers/item-options', [ConferenceCenterController::class, 'getItemOptions'])->name('conference-centers.item.options');
    Route::post('/conference-centers/select-all', [ConferenceCenterController::class, 'selectAll'])->name('conference-centers.select.all');
    Route::post('/conference-centers/bulk-delete', [ConferenceCenterController::class, 'bulkDelete'])->name('conference-centers.bulk.delete');
    Route::post('/conference-centers/bulk-toggle', [ConferenceCenterController::class, 'bulkToggle'])->name('conference-centers.bulk.toggle');

    // Music on Hold
    Route::get('streams/data', [\App\Http\Controllers\StreamController::class, 'getData'])->name('streams.data');
    Route::get('streams/module-status', [\App\Http\Controllers\StreamController::class, 'moduleStatus'])->name('streams.module.status');
    Route::post('streams/item-options', [\App\Http\Controllers\StreamController::class, 'getItemOptions'])->name('streams.item.options');
    Route::post('streams/select-all', [\App\Http\Controllers\StreamController::class, 'selectAll'])->name('streams.select.all');
    Route::post('streams/bulk-action', [\App\Http\Controllers\StreamController::class, 'bulkAction'])->name('streams.bulk.action');
    Route::post('streams', [\App\Http\Controllers\StreamController::class, 'store'])->name('streams.store');
    Route::put('streams/{stream}', [\App\Http\Controllers\StreamController::class, 'update'])->name('streams.update');

    Route::post('music-on-hold', [MusicOnHoldController::class, 'store'])->name('music-on-hold.store');
    Route::put('music-on-hold/{music_on_hold}', [MusicOnHoldController::class, 'update'])->name('music-on-hold.update');
    Route::get('/music-on-hold/data', [MusicOnHoldController::class, 'getData'])->name('music-on-hold.data');
    Route::post('/music-on-hold/item-options', [MusicOnHoldController::class, 'getItemOptions'])->name('music-on-hold.item.options');
    Route::post('/music-on-hold/select-all', [MusicOnHoldController::class, 'selectAll'])->name('music-on-hold.select.all');
    Route::post('/music-on-hold/bulk-delete', [MusicOnHoldController::class, 'bulkDelete'])->name('music-on-hold.bulk.delete');
    Route::post('/music-on-hold/upload', [MusicOnHoldController::class, 'upload'])->name('music-on-hold.upload');
    Route::post('/music-on-hold/files/delete', [MusicOnHoldController::class, 'deleteFile'])->name('music-on-hold.files.delete');
    Route::post('/music-on-hold/reload', [MusicOnHoldController::class, 'reload'])->name('music-on-hold.reload');
    Route::post('/music-on-hold/tenant-settings', [MusicOnHoldController::class, 'tenantSettings'])->name('music-on-hold.tenant-settings');

    // Modules
    Route::get('/modules/data', [SwitchModuleController::class, 'getData'])->name('modules.data');
    Route::post('/modules/item-options', [SwitchModuleController::class, 'itemOptions'])->name('modules.item.options');
    Route::post('/modules', [SwitchModuleController::class, 'store'])->name('modules.store');
    Route::put('/modules/{module}', [SwitchModuleController::class, 'update'])->whereUuid('module')->name('modules.update');
    Route::post('/modules/select-all', [SwitchModuleController::class, 'selectAll'])->name('modules.select.all');
    Route::post('/modules/bulk-start', [SwitchModuleController::class, 'bulkStart'])->name('modules.bulk.start');
    Route::post('/modules/bulk-stop', [SwitchModuleController::class, 'bulkStop'])->name('modules.bulk.stop');
    Route::post('/modules/bulk-toggle', [SwitchModuleController::class, 'bulkToggle'])->name('modules.bulk.toggle');
    Route::post('/modules/bulk-delete', [SwitchModuleController::class, 'bulkDelete'])->name('modules.bulk.delete');

    // Conferences
    Route::post('conferences', [ConferenceController::class, 'store'])->name('conferences.store');
    Route::put('conferences/{conference}', [ConferenceController::class, 'update'])->name('conferences.update');
    Route::get('/conferences/data', [ConferenceController::class, 'getData'])->name('conferences.data');
    Route::post('/conferences/item-options', [ConferenceController::class, 'getItemOptions'])->name('conferences.item.options');
    Route::post('/conferences/select-all', [ConferenceController::class, 'selectAll'])->name('conferences.select.all');
    Route::post('/conferences/bulk-copy', [ConferenceController::class, 'bulkCopy'])->name('conferences.bulk.copy');
    Route::post('/conferences/bulk-delete', [ConferenceController::class, 'bulkDelete'])->name('conferences.bulk.delete');
    Route::post('/conferences/bulk-toggle', [ConferenceController::class, 'bulkToggle'])->name('conferences.bulk.toggle');

    // Firewall
    Route::get('/firewall/data', [FirewallController::class, 'getData'])->name('firewall.data');
    Route::post('/firewall/block', [FirewallController::class, 'store'])->name('firewall.block');
    Route::post('/firewall/unblock', [FirewallController::class, 'destroy'])->name('firewall.unblock');
    Route::post('/firewall/select-all', [FirewallController::class, 'selectAll'])->name('firewall.select.all');

    // Conference Controls
    Route::post('/conference-controls', [ConferenceControlController::class, 'store'])->name('conference-controls.store');
    Route::get('/conference-controls/data', [ConferenceControlController::class, 'getData'])->name('conference-controls.data');
    Route::post('/conference-controls/item-options', [ConferenceControlController::class, 'getItemOptions'])->name('conference-controls.item.options');
    Route::post('/conference-controls/select-all', [ConferenceControlController::class, 'selectAll'])->name('conference-controls.select.all');
    Route::post('/conference-controls/bulk-copy', [ConferenceControlController::class, 'bulkCopy'])->name('conference-controls.bulk.copy');
    Route::post('/conference-controls/bulk-delete', [ConferenceControlController::class, 'bulkDelete'])->name('conference-controls.bulk.delete');
    Route::post('/conference-controls/bulk-toggle', [ConferenceControlController::class, 'bulkToggle'])->name('conference-controls.bulk.toggle');
    Route::put('/conference-controls/{conference_control}', [ConferenceControlController::class, 'update'])->name('conference-controls.update');
    Route::delete('/conference-controls/{conference_control}', [ConferenceControlController::class, 'destroy'])->name('conference-controls.destroy');
    Route::post('/conference-controls/{conference_control}/details', [ConferenceControlController::class, 'storeDetail'])->name('conference-controls.details.store');
    Route::post('/conference-controls/details/bulk-delete', [ConferenceControlController::class, 'bulkDeleteDetails'])->name('conference-controls.details.bulk.delete');
    Route::post('/conference-controls/details/bulk-toggle', [ConferenceControlController::class, 'bulkToggleDetails'])->name('conference-controls.details.bulk.toggle');
    Route::put('/conference-controls/details/{conference_control_detail}', [ConferenceControlController::class, 'updateDetail'])->name('conference-controls.details.update');
    Route::delete('/conference-controls/details/{conference_control_detail}', [ConferenceControlController::class, 'destroyDetail'])->name('conference-controls.details.destroy');

    // Conference Profiles
    Route::post('/conference-profiles', [ConferenceProfileController::class, 'store'])->name('conference-profiles.store');
    Route::get('/conference-profiles/data', [ConferenceProfileController::class, 'getData'])->name('conference-profiles.data');
    Route::post('/conference-profiles/item-options', [ConferenceProfileController::class, 'getItemOptions'])->name('conference-profiles.item.options');
    Route::post('/conference-profiles/select-all', [ConferenceProfileController::class, 'selectAll'])->name('conference-profiles.select.all');
    Route::post('/conference-profiles/bulk-copy', [ConferenceProfileController::class, 'bulkCopy'])->name('conference-profiles.bulk.copy');
    Route::post('/conference-profiles/bulk-delete', [ConferenceProfileController::class, 'bulkDelete'])->name('conference-profiles.bulk.delete');
    Route::post('/conference-profiles/bulk-toggle', [ConferenceProfileController::class, 'bulkToggle'])->name('conference-profiles.bulk.toggle');
    Route::put('/conference-profiles/{conference_profile}', [ConferenceProfileController::class, 'update'])->name('conference-profiles.update');
    Route::delete('/conference-profiles/{conference_profile}', [ConferenceProfileController::class, 'destroy'])->name('conference-profiles.destroy');
    Route::post('/conference-profiles/{conference_profile}/params', [ConferenceProfileController::class, 'storeParam'])->name('conference-profiles.params.store');
    Route::post('/conference-profiles/params/bulk-delete', [ConferenceProfileController::class, 'bulkDeleteParams'])->name('conference-profiles.params.bulk.delete');
    Route::post('/conference-profiles/params/bulk-toggle', [ConferenceProfileController::class, 'bulkToggleParams'])->name('conference-profiles.params.bulk.toggle');
    Route::put('/conference-profiles/params/{conference_profile_param}', [ConferenceProfileController::class, 'updateParam'])->name('conference-profiles.params.update');
    Route::delete('/conference-profiles/params/{conference_profile_param}', [ConferenceProfileController::class, 'destroyParam'])->name('conference-profiles.params.destroy');

    // Conference Rooms
    Route::post('conference-rooms', [ConferenceRoomController::class, 'store'])->name('conference-rooms.store');
    Route::put('conference-rooms/{conference_room}', [ConferenceRoomController::class, 'update'])->name('conference-rooms.update');
    Route::get('/conference-rooms/data', [ConferenceRoomController::class, 'getData'])->name('conference-rooms.data');
    Route::post('/conference-rooms/item-options', [ConferenceRoomController::class, 'getItemOptions'])->name('conference-rooms.item.options');
    Route::post('/conference-rooms/select-all', [ConferenceRoomController::class, 'selectAll'])->name('conference-rooms.select.all');
    Route::post('/conference-rooms/bulk-delete', [ConferenceRoomController::class, 'bulkDelete'])->name('conference-rooms.bulk.delete');
    Route::post('/conference-rooms/bulk-toggle', [ConferenceRoomController::class, 'bulkToggle'])->name('conference-rooms.bulk.toggle');

    Route::prefix('conference-rooms/{conference_room}/sessions')->whereUuid('conference_room')->group(function () {
        Route::get('data', [ConferenceSessionController::class, 'data'])->name('conference-sessions.data');
        Route::post('bulk-delete', [ConferenceSessionController::class, 'bulkDelete'])->name('conference-sessions.bulk-delete');
        Route::get('{conference_session}/participants', [ConferenceSessionController::class, 'participants'])->whereUuid('conference_session')->name('conference-sessions.participants');
        Route::get('{conference_session}/participants/{conference_session_detail}/call', [ConferenceSessionController::class, 'callDetails'])->whereUuid(['conference_session', 'conference_session_detail'])->name('conference-sessions.call-details');
        Route::get('{conference_session}/recording/stream', [ConferenceSessionController::class, 'stream'])->whereUuid('conference_session')->name('conference-sessions.stream');
        Route::get('{conference_session}/recording/download', [ConferenceSessionController::class, 'download'])->whereUuid('conference_session')->name('conference-sessions.download');
    });

    // Active Conferences
    Route::get('/active-conferences/data', [ActiveConferenceController::class, 'getData'])->name('active-conferences.data');
    Route::get('/active-conferences/{conference}/interactive/data', [ActiveConferenceController::class, 'getInteractiveData'])->name('active-conferences.interactive.data');
    Route::post('/active-conferences/{conference}/interactive/action', [ActiveConferenceController::class, 'executeInteractiveAction'])->name('active-conferences.interactive.action');

    // Phone Numbers
    Route::post('phone-numbers', [PhoneNumbersController::class, 'store'])->name('phone-numbers.store');
    Route::put('phone-numbers/{phone_number}', [PhoneNumbersController::class, 'update'])->whereUuid('phone_number')->name('phone-numbers.update');
    Route::get('/phone-numbers/data', [PhoneNumbersController::class, 'getData'])->name('phone-numbers.data');
    Route::post('/phone-numbers/select-all', [PhoneNumbersController::class, 'selectAll'])->name('phone-numbers.select.all');
    Route::post('/phone-numbers/bulk-update', [PhoneNumbersController::class, 'bulkUpdate'])->name('phone-numbers.bulk.update');
    Route::post('/phone-numbers/bulk-delete', [PhoneNumbersController::class, 'bulkDelete'])->name('phone-numbers.bulk.delete');
    Route::post('phone-numbers/item-options', [PhoneNumbersController::class, 'getItemOptions'])->name('phone-numbers.item.options');
    Route::post('phone-numbers/routing-options', [PhoneNumbersController::class, 'routingOptions'])->name('phone-numbers.routing.options');
    Route::get('/phone-numbers/template/download', [PhoneNumbersController::class, 'downloadTemplate'])->name('phone-numbers.template.download');
    //    Route::post('/phone-numbers/import', [PhoneNumbersController::class, 'import'])->name('phone-numbers.import');

    //Cloud Provisioning
    Route::get('/cloud-provisioning/{device}/status', [DeviceCloudProvisioningController::class, 'status'])->name('cloud-provisioning.status');
    Route::post('/cloud-provisioning/{device}/reset', [DeviceCloudProvisioningController::class, 'reset'])->name('cloud-provisioning.reset');
    Route::post('/cloud-provisioning/item-options', [DeviceCloudProvisioningController::class, 'getItemOptions'])->name('cloud-provisioning.item.options');
    Route::post('/cloud-provisioning/organization/create', [DeviceCloudProvisioningController::class, 'createOrganization'])->name('cloud-provisioning.organization.create');
    Route::put('/cloud-provisioning/organization/update', [DeviceCloudProvisioningController::class, 'updateOrganization'])->name('cloud-provisioning.organization.update');
    Route::post('/cloud-provisioning/organization/destroy', [DeviceCloudProvisioningController::class, 'destroyOrganization'])->name('cloud-provisioning.organization.destroy');
    Route::post('/cloud-provisioning/organization/pair', [DeviceCloudProvisioningController::class, 'pairOrganization'])->name('cloud-provisioning.organization.pair');
    Route::post('/cloud-provisioning/organization/all', [DeviceCloudProvisioningController::class, 'getOrganizations'])->name('cloud-provisioning.organization.all');
    Route::post('/cloud-provisioning/token/get', [DeviceCloudProvisioningController::class, 'getToken'])->name('cloud-provisioning.token.get');
    Route::post('/cloud-provisioning/token/update', [DeviceCloudProvisioningController::class, 'updateToken'])->name('cloud-provisioning.token.update');

    // Faxes
    Route::post('faxes', [FaxesController::class, 'store'])->name('faxes.store');
    Route::put('faxes/{fax}', [FaxesController::class, 'update'])->name('faxes.update');
    Route::post('faxes/item-options', [FaxesController::class, 'getItemOptions'])->name('faxes.item.options');
    Route::post('faxes/new-fax-options', [FaxesController::class, 'getNewFaxOptions'])->name('faxes.new.fax.options');
    Route::get('faxes/location-options', [FaxesController::class, 'getLocationOptions'])->name('faxes.location-options');
    Route::post('/faxes/bulk-delete', [FaxesController::class, 'bulkDelete'])->name('faxes.bulk.delete');
    Route::post('/faxes/bulk-update', [FaxesController::class, 'bulkUpdate'])->name('faxes.bulk.update');
    Route::get('faxes/data', [FaxesController::class, 'getData'])->name('faxes.data');
    Route::get('faxes/stats', [FaxesController::class, 'getStats'])->name('faxes.stats');
    Route::get('faxes/recent-outbound', [FaxesController::class, 'getRecentOutbound'])->name('faxes.recent-outbound');
    Route::get('faxes/recent-inbound', [FaxesController::class, 'getRecentInbound'])->name('faxes.recent-inbound');
    Route::get('/faxes/newfax/create', [FaxesController::class, 'new'])->name('faxes.newfax');
    Route::get('/fax/inbox/{file}/download', [FaxInboxController::class, 'download'])->name('fax-inbox.fax.download');
    Route::get('/fax/inbox/{file}/preview', [FaxInboxController::class, 'preview'])->name('fax-inbox.preview');
    Route::post('/fax/inbox/bulk-delete', [FaxInboxController::class, 'bulkDelete'])->name('fax-inbox.bulk.delete');
    Route::post('/fax/inbox/select-all', [FaxInboxController::class, 'selectAll'])->name('fax-inbox.select.all');
    Route::get('/fax/inbox/stats', [FaxInboxController::class, 'getStats'])->name('fax-inbox.stats');
    Route::post('/faxes/send', [FaxesController::class, 'sendFax'])->name('faxes.new.fax.send');
    Route::get('/fax/inbox/data', [FaxInboxController::class, 'getData'])->name('fax-inbox.data');
    Route::get('/fax/sent/data', [FaxSentController::class, 'getData'])->name('fax-sent.data');
    Route::get('/fax/sent/stats', [FaxSentController::class, 'getStats'])->name('fax-sent.stats');
    Route::get('/fax/sent/{file}/download', [FaxSentController::class, 'download'])->name('fax-sent.fax.download');
    Route::get('/fax/sent/{file}/preview', [FaxSentController::class, 'preview'])->name('fax-sent.preview');
    Route::post('/fax/sent/bulk-delete', [FaxSentController::class, 'bulkDelete'])->name('fax-sent.bulk.delete');
    Route::post('/fax/sent/select-all', [FaxSentController::class, 'selectAll'])->name('fax-sent.select.all');
    Route::get('/fax/log/data', [FaxLogController::class, 'getData'])->name('fax-logs.data');
    Route::post('/fax/log/{faxLog}/retry', [FaxLogController::class, 'retryOutbound'])->name('fax-logs.retry');
    Route::post('/fax/log/bulk-delete', [FaxLogController::class, 'bulkDelete'])->name('fax-logs.bulk.delete');
    Route::post('/fax/log/select-all', [FaxLogController::class, 'selectAll'])->name('fax-logs.select.all');
    // Route::get('/fax/sent/{faxQueue}/{status?}', [FaxesController::class, 'updateStatus'])->name('faxes.file.updateStatus');

    // Call Detail Records
    Route::get('/call-detail-records/data', [CdrsController::class, 'getData'])->name('cdrs.data');
    Route::get('/call-detail-records/entities', [CdrsController::class, 'getEntities'])->name('cdrs.entities');
    Route::post('/call-detail-records/item-options', [CdrsController::class, 'getItemOptions'])->name('cdrs.item.options');
    Route::get('/call-detail-records/recording-options', [CdrsController::class, 'getRecordingOptions'])->name('cdrs.recording.options');
    Route::post('/call-detail-records/recordings/transcribe', [CallTranscriptionController::class, 'transcribe'])->name('cdrs.recording.transcribe');
    Route::post('/call-detail-records/recordings/summarize', [CallTranscriptionController::class, 'summarize'])->name('cdrs.recording.summarize');

    // Account Settings
    Route::get('account-settings/pms-provider', [AccountSettingsController::class, 'pmsProvider'])->name('account-settings.pms-provider');
    Route::put('account-settings/pms-provider', [AccountSettingsController::class, 'updatePmsProvider'])->name('account-settings.pms-provider.update');
    Route::put('account-settings/update', [AccountSettingsController::class, 'update'])->name('account-settings.update');
    Route::put('account-settings/messaging', [AccountSettingsController::class, 'updateMessaging'])->name('account-settings.messaging.update');
    Route::put('account-settings/message-webhook', [\App\Http\Controllers\MessageWebhookSettingsController::class, 'update'])
        ->name('account-settings.message-webhook.update');
    Route::post('account-settings/message-webhook/secret', [\App\Http\Controllers\MessageWebhookSettingsController::class, 'secret'])
        ->name('account-settings.message-webhook.secret');
    Route::delete('account-settings/messaging', [AccountSettingsController::class, 'destroyMessaging'])->name('account-settings.messaging.destroy');

    // Default Settings
    Route::get('default-settings/data', [DefaultSettingsController::class, 'data'])->name('default-settings.data');
    Route::post('default-settings/item-options', [DefaultSettingsController::class, 'itemOptions'])->name('default-settings.item.options');
    Route::post('default-settings', [DefaultSettingsController::class, 'store'])->name('default-settings.store');
    Route::put('default-settings/{default_setting}', [DefaultSettingsController::class, 'update'])->name('default-settings.update');
    Route::delete('default-settings/{default_setting}', [DefaultSettingsController::class, 'destroy'])->name('default-settings.destroy');
    Route::post('default-settings/select-all', [DefaultSettingsController::class, 'selectAll'])->name('default-settings.select.all');
    Route::post('default-settings/bulk-toggle', [DefaultSettingsController::class, 'bulkToggle'])->name('default-settings.bulk.toggle');
    Route::post('default-settings/bulk-delete', [DefaultSettingsController::class, 'bulkDelete'])->name('default-settings.bulk.delete');
    Route::post('default-settings/copy-to-domain', [DefaultSettingsController::class, 'copyToDomain'])->name('default-settings.copy-to-domain');
    Route::post('default-settings/reload', [DefaultSettingsController::class, 'reload'])->name('default-settings.reload');
    Route::get('default-settings/{default_setting}/affected-domains', [DefaultSettingsController::class, 'affectedDomains'])->name('default-settings.affected-domains');

    // Domain Settings
    Route::get('domains/{domain}/settings/data', [DomainSettingsController::class, 'data'])->name('domains.settings.data');
    Route::post('domains/{domain}/settings/item-options', [DomainSettingsController::class, 'itemOptions'])->name('domains.settings.item.options');
    Route::post('domains/{domain}/settings', [DomainSettingsController::class, 'store'])->name('domains.settings.store');
    Route::put('domains/{domain}/settings/{setting}', [DomainSettingsController::class, 'update'])->name('domains.settings.update');
    Route::post('domains/{domain}/settings/select-all', [DomainSettingsController::class, 'selectAll'])->name('domains.settings.select.all');
    Route::post('domains/{domain}/settings/bulk-revert', [DomainSettingsController::class, 'bulkRevert'])->name('domains.settings.bulk.revert');
    Route::post('domains/{domain}/settings/bulk-toggle', [DomainSettingsController::class, 'bulkToggle'])->name('domains.settings.bulk.toggle');
    Route::post('domains/{domain}/settings/copy', [DomainSettingsController::class, 'copy'])->name('domains.settings.copy');
    Route::post('domains/{domain}/settings/reload', [DomainSettingsController::class, 'reload'])->name('domains.settings.reload');

    // Contacts
    Route::post('contacts', [ContactController::class, 'store'])->name('contacts.store');
    Route::get('contacts/options', [ContactController::class, 'options'])->name('contacts.options');
    Route::get('contacts/{phoneNumber}', [ContactController::class, 'show'])->name('contacts.show');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');

    // Route::post('/contacts/item-options', [ContactsController::class, 'getItemOptions'])->name('contacts.item.options');
    // Route::post('/contacts/bulk-delete', [ContactsController::class, 'bulkDelete'])->name('contacts.bulk.delete');
    // Route::post('/contacts/select-all', [ContactsController::class, 'selectAll'])->name('contacts.select.all');
    // Route::post('/contacts/import', [ContactsController::class, 'import'])->name('contacts.import');
    // Route::get('/contacts/template/download', [ContactsController::class, 'downloadTemplate'])->name('contacts.download.template');
    // Route::get('/contacts-export', [ContactsController::class, 'export'])->name('contacts.export');

    //Organizations
    Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');

    // Speed Dial
    Route::post('speed-dial', [SpeedDialController::class, 'store'])->name('speed-dial.store');
    Route::put('speed-dial/{speed_dial}', [SpeedDialController::class, 'update'])->name('speed-dial.update');
    Route::get('/speed-dial/data', [SpeedDialController::class, 'getData'])->name('speed-dial.data');
    Route::post('/speed-dial/item-options', [SpeedDialController::class, 'getItemOptions'])->name('speed-dial.item.options');
    Route::post('/speed-dial/bulk-delete', [SpeedDialController::class, 'bulkDelete'])->name('speed-dial.bulk.delete');
    Route::post('/speed-dial/select-all', [SpeedDialController::class, 'selectAll'])->name('speed-dial.select.all');
    Route::post('/speed-dial/import', [SpeedDialController::class, 'import'])->name('speed-dial.import');
    Route::get('/speed-dial/template/download', [SpeedDialController::class, 'downloadTemplate'])->name('speed-dial.download.template');
    Route::get('/speed-dial-export', [SpeedDialController::class, 'export'])->name('speed-dial.export');

    // System Settings
    Route::put('system-settings/update', [SystemSettingsController::class, 'update'])->name('system-settings.update');
    Route::put('system-settings/messaging', [SystemSettingsController::class, 'updateMessaging'])->name('system-settings.messaging.update');
    Route::get('system-settings/number-translations', [NumberTranslationController::class, 'index'])->name('number-translations.index');
    Route::post('system-settings/number-translations', [NumberTranslationController::class, 'store'])->name('number-translations.store');
    Route::post('system-settings/number-translations/sync', [NumberTranslationController::class, 'sync'])->name('number-translations.sync');
    Route::get('system-settings/number-translations/{number_translation}', [NumberTranslationController::class, 'show'])->whereUuid('number_translation')->name('number-translations.show');
    Route::put('system-settings/number-translations/{number_translation}', [NumberTranslationController::class, 'update'])->whereUuid('number_translation')->name('number-translations.update');
    Route::delete('system-settings/number-translations/{number_translation}', [NumberTranslationController::class, 'destroy'])->whereUuid('number_translation')->name('number-translations.destroy');
    Route::put('system-settings/sip-capture', [SystemSettingsController::class, 'updateSipCapture'])->name('system-settings.sip_capture.update');
    Route::get('system-settings/payment_gateways', [SystemSettingsController::class, 'getPaymentGatewayData'])->name('system-settings.payment_gateways');
    Route::post('/gateways/test', [PaymentGatewayController::class, 'test'])->name('gateway.test');

    // System
    Route::get('system/data', [SystemController::class, 'data'])->name('system.data');

    // Switch Variables
    Route::get('switch-variables/network', [\App\Http\Controllers\SwitchNetworkController::class, 'show'])->name('switch-variables.network');
    Route::post('switch-variables/network/preview', [\App\Http\Controllers\SwitchNetworkController::class, 'preview'])->name('switch-variables.network.preview');
    Route::put('switch-variables/network', [\App\Http\Controllers\SwitchNetworkController::class, 'update'])->name('switch-variables.network.update');
    Route::get('switch-variables/data', [SwitchVariableController::class, 'data'])->name('switch-variables.data');
    Route::post('switch-variables/item-options', [SwitchVariableController::class, 'itemOptions'])->name('switch-variables.item.options');
    Route::post('switch-variables', [SwitchVariableController::class, 'store'])->name('switch-variables.store');
    Route::put('switch-variables/{switch_variable}', [SwitchVariableController::class, 'update'])->name('switch-variables.update');
    Route::post('switch-variables/bulk-copy', [SwitchVariableController::class, 'bulkCopy'])->name('switch-variables.bulk.copy');
    Route::post('switch-variables/bulk-toggle', [SwitchVariableController::class, 'bulkToggle'])->name('switch-variables.bulk.toggle');
    Route::post('switch-variables/bulk-delete', [SwitchVariableController::class, 'bulkDelete'])->name('switch-variables.bulk.delete');
    Route::post('switch-variables/sync', [SwitchVariableController::class, 'sync'])->name('switch-variables.sync');

    // Call Transcription
    Route::get('/call-transcription/providers', [CallTranscriptionController::class, 'getProviders'])->name('call-transcription.providers');
    Route::get('/call-transcription/policy', [CallTranscriptionController::class, 'getPolicy'])->name('call-transcription.policy');
    Route::post('/call-transcription/policy', [CallTranscriptionController::class, 'storePolicy'])->name('call-transcription.policy.store');
    Route::delete('/call-transcription/policy', [CallTranscriptionController::class, 'destroyPolicy'])->name('call-transcription.policy.destroy');
    Route::get('/call-transcription/assemblyai', [CallTranscriptionController::class, 'getAssemblyAiConfig'])->name('call-transcription.assemblyai');
    Route::post('/call-transcription/assemblyai', [CallTranscriptionController::class, 'storeAssemblyAiConfig'])->name('call-transcription.assemblyai.store');
    Route::delete('/call-transcription/assemblyai', [CallTranscriptionController::class, 'destroyAssemblyAiConfig'])->name('call-transcription.assemblyai.destroy');

    // Payment Gateways
    Route::put('/gateways', [PaymentGatewayController::class, 'update'])->name('gateway.update');
    Route::post('/gateways/deactivate', [PaymentGatewayController::class, 'deactivate'])->name('gateway.deactivate');

    // Virtual Receptionist
    Route::post('virtual-receptionists/duplicate', [VirtualReceptionistController::class, 'duplicate'])->name('virtual-receptionists.duplicate');

    // Messages
    Route::get('/messages/rooms', [MessageController::class, 'rooms'])->name('messages.rooms');
    Route::post('/messages/conversations', [MessageController::class, 'prepareConversation'])->name('messages.prepare-conversation');
    Route::get('/messages/rooms/{roomId}/messages', [MessageController::class, 'roomMessages'])->name('messages.room.messages');
    Route::post('/messages/send', [MessageController::class, 'send'])->name('messages.send');
    Route::get('/messages/logs', [MessageController::class, 'logs'])->name('messages.logs');
    Route::get('/messages/data', [MessageController::class, 'getData'])->name('messages.data');
    Route::post('/messages/mark-read', [MessageController::class, 'markRead'])->name('messages.mark-read');
    Route::post('/messages/hide-conversation', [MessageController::class, 'hideConversation'])->name('messages.hide-conversation');
    Route::delete('/messages/conversation', [MessageController::class, 'deleteConversation'])->name('messages.delete-conversation');
    Route::post('/messages/retry', [MessageController::class, 'retry'])->name('messages.retry');

    // Message Settings
    Route::get('/message-settings/{setting}/auto-replies', [\App\Http\Controllers\MessageAutoReplyController::class, 'index'])->name('messages.auto-replies.index');
    Route::post('/message-settings/{setting}/auto-replies', [\App\Http\Controllers\MessageAutoReplyController::class, 'update'])->name('messages.auto-replies.update');
    Route::get('/message-settings/{setting}/opt-outs', [\App\Http\Controllers\MessageOptOutController::class, 'index'])->name('messages.opt-outs.index');
    Route::post('/message-settings/{setting}/opt-outs', [\App\Http\Controllers\MessageOptOutController::class, 'update'])->name('messages.opt-outs.update');
    Route::delete('/message-settings/{setting}/opt-outs/{optOut}', [\App\Http\Controllers\MessageOptOutController::class, 'destroy'])->whereUuid('optOut')->name('messages.opt-outs.destroy');
    Route::get('/message-settings/data', [MessageSettingsController::class, 'getData'])->name('messages.settings.data');
    Route::put('/message-settings/{setting}', [MessageSettingsController::class, 'update'])->name('messages.settings.update');
    Route::post('/message-settings', [MessageSettingsController::class, 'store'])->name('messages.settings.store');
    Route::delete('/message-settings/{setting}', [MessageSettingsController::class, 'destroy'])->name('messages.settings.destroy');
    Route::post('/message-settings/item-options', [MessageSettingsController::class, 'getItemOptions'])->name('messages.settings.item.options');
    Route::post('/message-settings/select-all', [MessageSettingsController::class, 'selectAll'])->name('messages.settings.select.all');
    Route::post('/message-settings/bulk-delete', [MessageSettingsController::class, 'bulkDelete'])->name('messages.settings.bulk.delete');
    Route::post('/message-settings/bulk-update', [MessageSettingsController::class, 'bulkUpdate'])->name('messages.settings.bulk.update');

    // Domains 
    Route::post('domains', [DomainController::class, 'store'])->name('domains.store');
    Route::put('domains/{domain}', [DomainController::class, 'update'])->name('domains.update');
    Route::get('domains/data', [DomainController::class, 'getData'])->name('domains.data');
    Route::get('domains/registration-summary', [DomainController::class, 'registrationSummary'])->name('domains.registration-summary');
    Route::post('domains/item-options', [DomainController::class, 'getItemOptions'])->name('domains.item.options');
    Route::post('domains/bulk-delete', [DomainController::class, 'bulkDelete'])->name('domains.bulk.delete');
});

Route::group(['middleware' => ['auth:sanctum']], function () {
    // CHAR PMS
    Route::post('/pms/char', CharPmsWebhookController::class)->name('pms.char');
});

Route::post('/pms/tigertms', TigerTmsWebhookController::class)->name('pms.tigertms');

// Peer-to-peer ACME token and TLS certificate replication. These endpoints use
// the shared push secret instead of a user session.
Route::post('letsencrypt/challenge', [LetsEncryptController::class, 'receiveChallenge'])
    ->name('letsencrypt.challenge');
Route::post('letsencrypt/receive-certificate', [LetsEncryptController::class, 'receiveCertificate'])
    ->name('letsencrypt.receive-certificate');

// Signed peer-to-peer scheduled-job coordination. These routes do not use a
// user session; each request and response is authenticated by HMAC.
Route::post('ha/node/identify', [ScheduledJobPeerController::class, 'identify'])
    ->middleware('throttle:30,1')->name('ha.node.identify');
Route::post('ha/scheduled-jobs/nodes/approve', [ScheduledJobPeerController::class, 'approveNode'])
    ->middleware('throttle:30,1')->name('ha.scheduled-jobs.nodes.approve');
Route::post('ha/scheduled-jobs/nodes/remove', [ScheduledJobPeerController::class, 'removeNode'])
    ->middleware('throttle:30,1')->name('ha.scheduled-jobs.nodes.remove');
Route::post('ha/scheduled-jobs/handoffs', [ScheduledJobPeerController::class, 'prepareHandoff'])
    ->middleware('throttle:30,1')->name('ha.scheduled-jobs.handoffs.store');
Route::get('ha/scheduled-jobs/handoffs/{handoff}', [ScheduledJobPeerController::class, 'handoffStatus'])
    ->middleware('throttle:30,1')->name('ha.scheduled-jobs.handoffs.show');
