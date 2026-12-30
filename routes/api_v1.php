<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\DomainController;
use App\Http\Controllers\Api\V1\ActiveCallController;
use App\Http\Controllers\Api\V1\ActiveExtensionReportController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\ExtensionController;
use App\Http\Controllers\Api\V1\ExtensionStatisticController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\RingGroupController;
use App\Http\Controllers\Api\V1\VoicemailController;
use App\Http\Controllers\Api\V1\PhoneNumberController;
use App\Http\Controllers\Api\V1\BusinessHoursController;
use App\Http\Controllers\Api\V1\CdrController;
use App\Http\Controllers\Api\V1\ClickToDialController;
use App\Http\Controllers\Api\V1\PhoneControlController;
use App\Http\Controllers\Api\V1\RecordingController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\MessageSettingsController;

/*
|--------------------------------------------------------------------------
| API V1 Routes
|--------------------------------------------------------------------------
|
*/

Route::middleware(['auth:sanctum', 'api.token.auth', 'throttle:api'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Messages (domain-scoped)
    |--------------------------------------------------------------------------
    */

    Route::post('/domains/{domain_uuid}/messages', [\App\Http\Controllers\Api\V1\MessageController::class, 'store'])
        ->middleware('user.authorize:messages_send')->name('api.v1.messages.send');

    Route::post('/domains/{domain_uuid}/messages/group_mms', [\App\Http\Controllers\Api\V1\MessageController::class, 'group'])
        ->middleware('user.authorize:messages_send')->name('api.v1.messages.group');

    /*
    |--------------------------------------------------------------------------
    | Domains
    |--------------------------------------------------------------------------
    */

    Route::get('/domains', [DomainController::class, 'index'])
        ->middleware('user.authorize:domain_select');

    Route::get('/domains/{domain_uuid}', [DomainController::class, 'show'])
        ->middleware('user.authorize:domain_view');

    Route::post('/domains', [DomainController::class, 'store'])
        ->middleware('user.authorize:domain_add');

    Route::patch('/domains/{domain_uuid}', [DomainController::class, 'update'])
        ->middleware('user.authorize:domain_edit');

    Route::delete('/domains/{domain_uuid}', [DomainController::class, 'destroy'])
        ->middleware('user.authorize:domain_delete');

    /*
    |--------------------------------------------------------------------------
    | Users (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/users', [UserController::class, 'index'])
        ->middleware('user.authorize:user_view');
    Route::get('/domains/{domain_uuid}/users/{user_uuid}', [UserController::class, 'show'])
        ->middleware('user.authorize:user_view');
    Route::post('/domains/{domain_uuid}/users', [UserController::class, 'store'])
        ->middleware('user.authorize:user_add');
    Route::patch('/domains/{domain_uuid}/users/{user_uuid}', [UserController::class, 'update'])
        ->middleware('user.authorize:user_edit');
    Route::post('/domains/{domain_uuid}/users/{user_uuid}/password-reset', [UserController::class, 'sendPasswordReset'])
        ->middleware('user.authorize:user_edit');
    Route::delete('/domains/{domain_uuid}/users/{user_uuid}', [UserController::class, 'destroy'])
        ->middleware('user.authorize:user_delete');

    /*
    |--------------------------------------------------------------------------
    | Message Settings (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/message-settings', [MessageSettingsController::class, 'index'])
        ->middleware('user.authorize:message_settings_list_view');
    Route::get('/domains/{domain_uuid}/message-settings/{sms_destination_uuid}', [MessageSettingsController::class, 'show'])
        ->middleware('user.authorize:message_settings_list_view');
    Route::post('/domains/{domain_uuid}/message-settings', [MessageSettingsController::class, 'store'])
        ->middleware('user.authorize:message_settings_manage');
    Route::patch('/domains/{domain_uuid}/message-settings/{sms_destination_uuid}', [MessageSettingsController::class, 'update'])
        ->middleware('user.authorize:message_settings_manage');
    Route::delete('/domains/{domain_uuid}/message-settings/{sms_destination_uuid}', [MessageSettingsController::class, 'destroy'])
        ->middleware('user.authorize:message_settings_manage');

    /*
    |--------------------------------------------------------------------------
    | Extensions (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/extensions', [ExtensionController::class, 'index'])
        ->middleware('user.authorize:extension_view');

    Route::get('/domains/{domain_uuid}/extensions/{extension_uuid}', [ExtensionController::class, 'show'])
        ->middleware('user.authorize:extension_view');

    Route::get('/domains/{domain_uuid}/extensions/{extension_uuid}/sip-credentials', [ExtensionController::class, 'sipCredentials'])
        ->middleware(['user.authorize:extension_view', 'user.authorize:extension_password']);

    Route::post('/domains/{domain_uuid}/extensions/{extension_uuid}/regenerate-sip-credentials', [ExtensionController::class, 'regenerateSipCredentials'])
        ->middleware(['user.authorize:extension_edit', 'user.authorize:extension_password']);

    Route::get('/domains/{domain_uuid}/extension-statistics', [ExtensionStatisticController::class, 'index'])
        ->middleware('user.authorize:xml_cdr_view');

    Route::post('/domains/{domain_uuid}/extensions', [ExtensionController::class, 'store'])
        ->middleware('user.authorize:extension_add');

    Route::patch('/domains/{domain_uuid}/extensions/{extension_uuid}', [ExtensionController::class, 'update'])
        ->middleware('user.authorize:extension_edit');

    Route::delete('/domains/{domain_uuid}/extensions/{extension_uuid}', [ExtensionController::class, 'destroy'])
        ->middleware('user.authorize:extension_delete');

    /*
    |--------------------------------------------------------------------------
    | Reports (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/reports/active-extensions', [ActiveExtensionReportController::class, 'show'])
        ->middleware('user.authorize:extension_view');

    /*
    |--------------------------------------------------------------------------
    | Voicemails (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/voicemails', [VoicemailController::class, 'index'])
        ->middleware('user.authorize:voicemail_domain');

    Route::get('/domains/{domain_uuid}/voicemails/{voicemail_uuid}', [VoicemailController::class, 'show'])
        ->middleware('user.authorize:voicemail_view');

    Route::post('/domains/{domain_uuid}/voicemails', [VoicemailController::class, 'store'])
        ->middleware('user.authorize:voicemail_add');

    Route::patch('/domains/{domain_uuid}/voicemails/{voicemail_uuid}', [VoicemailController::class, 'update'])
        ->middleware('user.authorize:voicemail_edit');

    Route::delete('/domains/{domain_uuid}/voicemails/{voicemail_uuid}', [VoicemailController::class, 'destroy'])
        ->middleware('user.authorize:voicemail_delete');

    /*
    |--------------------------------------------------------------------------
    | Ring Groups (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/ring-groups', [RingGroupController::class, 'index'])
        ->middleware('user.authorize:ring_group_view');

    Route::get('/domains/{domain_uuid}/ring-groups/{ring_group_uuid}', [RingGroupController::class, 'show'])
        ->middleware('user.authorize:ring_group_view');

    Route::post('/domains/{domain_uuid}/ring-groups', [RingGroupController::class, 'store'])
        ->middleware('user.authorize:ring_group_add');

    Route::patch('/domains/{domain_uuid}/ring-groups/{ring_group_uuid}', [RingGroupController::class, 'update'])
        ->middleware('user.authorize:ring_group_edit');

    Route::delete('/domains/{domain_uuid}/ring-groups/{ring_group_uuid}', [RingGroupController::class, 'destroy'])
        ->middleware('user.authorize:ring_group_delete');

    /*
    |--------------------------------------------------------------------------
    | Devices (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/devices', [DeviceController::class, 'index'])
        ->middleware('user.authorize:device_view');

    Route::get('/domains/{domain_uuid}/devices/{device_uuid}', [DeviceController::class, 'show'])
        ->middleware('user.authorize:device_view');

    Route::post('/domains/{domain_uuid}/devices', [DeviceController::class, 'store'])
        ->middleware('user.authorize:device_add');

    Route::patch('/domains/{domain_uuid}/devices/{device_uuid}', [DeviceController::class, 'update'])
        ->middleware('user.authorize:device_edit');

    Route::delete('/domains/{domain_uuid}/devices/{device_uuid}', [DeviceController::class, 'destroy'])
        ->middleware('user.authorize:device_delete');

    /*
    |--------------------------------------------------------------------------
    | Active Calls (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/active-calls', [ActiveCallController::class, 'index'])
        ->middleware('user.authorize:domain_view');

    Route::get('/domains/{domain_uuid}/active-calls/{call_uuid}', [ActiveCallController::class, 'show'])
        ->middleware('user.authorize:domain_view');

    Route::delete('/domains/{domain_uuid}/active-calls/{call_uuid}', [ActiveCallController::class, 'destroy'])
        ->middleware('user.authorize:domain_view');

    /*
    |--------------------------------------------------------------------------
    | Registrations (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/registrations', [RegistrationController::class, 'index'])
        ->middleware('user.authorize:domain_view');

    Route::get('/domains/{domain_uuid}/registrations/{call_id}', [RegistrationController::class, 'show'])
        ->middleware('user.authorize:domain_view');

    Route::delete('/domains/{domain_uuid}/registrations/{call_id}', [RegistrationController::class, 'destroy'])
        ->middleware('user.authorize:domain_view');

    Route::post('/domains/{domain_uuid}/registrations/{call_id}/restart', [RegistrationController::class, 'restart'])
        ->middleware('user.authorize:domain_view');

    Route::post('/domains/{domain_uuid}/registrations/{call_id}/sync', [RegistrationController::class, 'sync'])
        ->middleware('user.authorize:domain_view');

    /*
    |--------------------------------------------------------------------------
    | Phone Control (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/click-to-dial/targets', [ClickToDialController::class, 'targets'])
        ->middleware('user.authorize:phone_control_view');

    Route::post('/domains/{domain_uuid}/click-to-dial', [ClickToDialController::class, 'store'])
        ->middleware('user.authorize:phone_control_call');

    Route::get('/domains/{domain_uuid}/phone-control/targets', [PhoneControlController::class, 'targets'])
        ->middleware('user.authorize:phone_control_view');

    Route::get('/domains/{domain_uuid}/phone-control/calls', [PhoneControlController::class, 'calls'])
        ->middleware('user.authorize:phone_control_view');

    Route::post('/domains/{domain_uuid}/phone-control/actions', [PhoneControlController::class, 'store'])
        ->middleware('user.authorize:phone_control_call');

    /*
    |--------------------------------------------------------------------------
    | Phone Numbers (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/phone-numbers', [PhoneNumberController::class, 'index'])
        ->middleware('user.authorize:destination_view');

    Route::get('/domains/{domain_uuid}/phone-numbers/{destination_uuid}', [PhoneNumberController::class, 'show'])
        ->middleware('user.authorize:destination_view');

    Route::post('/domains/{domain_uuid}/phone-numbers', [PhoneNumberController::class, 'store'])
        ->middleware('user.authorize:destination_add');

    Route::patch('/domains/{domain_uuid}/phone-numbers/{destination_uuid}', [PhoneNumberController::class, 'update'])
        ->middleware('user.authorize:destination_edit');

    Route::delete('/domains/{domain_uuid}/phone-numbers/{destination_uuid}', [PhoneNumberController::class, 'destroy'])
        ->middleware('user.authorize:destination_delete');

    /*
    |--------------------------------------------------------------------------
    | CDRs (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/cdrs', [CdrController::class, 'index'])
        ->middleware('user.authorize:xml_cdr_view');

    Route::get('/domains/{domain_uuid}/cdrs/{xml_cdr_uuid}', [CdrController::class, 'show'])
        ->middleware('user.authorize:xml_cdr_view');

    Route::get('/domains/{domain_uuid}/cdrs/{xml_cdr_uuid}/recording-url', [CdrController::class, 'recordingUrl'])
        ->middleware('user.authorize:xml_cdr_view');

    /*
    |--------------------------------------------------------------------------
    | Recording Manager (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/recordings', [RecordingController::class, 'index'])
        ->middleware('user.authorize:recording_view');
    Route::post('/domains/{domain_uuid}/recordings', [RecordingController::class, 'store'])
        ->middleware('user.authorize:recording_upload');
    Route::get('/domains/{domain_uuid}/recordings/{recording_uuid}', [RecordingController::class, 'show'])
        ->middleware('user.authorize:recording_view');
    Route::patch('/domains/{domain_uuid}/recordings/{recording_uuid}', [RecordingController::class, 'update'])
        ->middleware('user.authorize:recording_upload');
    Route::delete('/domains/{domain_uuid}/recordings/{recording_uuid}', [RecordingController::class, 'destroy'])
        ->middleware('user.authorize:recording_delete');

    /*
    |--------------------------------------------------------------------------
    | Business Hours (domain-scoped)
    |--------------------------------------------------------------------------
    */
    Route::get('/domains/{domain_uuid}/business-hours', [BusinessHoursController::class, 'index'])
        ->middleware('user.authorize:business_hours_list_view');
    Route::post('/domains/{domain_uuid}/business-hours', [BusinessHoursController::class, 'store'])
        ->middleware('user.authorize:business_hours_create');
    Route::get('/domains/{domain_uuid}/business-hours/{business_hour_uuid}', [BusinessHoursController::class, 'show'])
        ->middleware('user.authorize:business_hours_list_view');
    Route::patch('/domains/{domain_uuid}/business-hours/{business_hour_uuid}', [BusinessHoursController::class, 'update'])
        ->middleware('user.authorize:business_hours_update');
    Route::delete('/domains/{domain_uuid}/business-hours/{business_hour_uuid}', [BusinessHoursController::class, 'destroy'])
        ->middleware('user.authorize:business_hours_delete');
    Route::get('/domains/{domain_uuid}/business-hours/{business_hour_uuid}/holidays', [BusinessHoursController::class, 'indexHolidays'])
        ->middleware('user.authorize:business_hours_holidays_list_view');
    Route::post('/domains/{domain_uuid}/business-hours/{business_hour_uuid}/holidays', [BusinessHoursController::class, 'storeHoliday'])
        ->middleware('user.authorize:business_hours_holidays_create');
    Route::get('/domains/{domain_uuid}/business-hours/{business_hour_uuid}/holidays/{holiday_uuid}', [BusinessHoursController::class, 'showHoliday'])
        ->middleware('user.authorize:business_hours_holidays_list_view');
    Route::patch('/domains/{domain_uuid}/business-hours/{business_hour_uuid}/holidays/{holiday_uuid}', [BusinessHoursController::class, 'updateHoliday'])
        ->middleware('user.authorize:business_hours_holidays_update');
    Route::delete('/domains/{domain_uuid}/business-hours/{business_hour_uuid}/holidays/{holiday_uuid}', [BusinessHoursController::class, 'destroyHoliday'])
        ->middleware('user.authorize:business_hours_holidays_delete');
    Route::get('/domains/{domain_uuid}/holiday-calendars', [BusinessHoursController::class, 'indexCalendars'])
        ->middleware('user.authorize:business_hours_holidays_list_view');
    Route::get('/domains/{domain_uuid}/holiday-calendars/{country}', [BusinessHoursController::class, 'showCalendar'])
        ->middleware('user.authorize:business_hours_holidays_list_view');
});
