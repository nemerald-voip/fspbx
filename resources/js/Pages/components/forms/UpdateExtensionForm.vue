<template>
    <TransitionRoot as="div" :show="show">
        <Dialog as="div" class="relative z-10"
            :inert="showNewGreetingModal || showNewNameGreetingModal || showDeviceCreateModal || showDeviceAssignModal || showUpdatePasswordModal || showCompanyCallerIdModal">
            <TransitionChild as="div" enter="ease-out duration-300" enter-from="opacity-0" enter-to="opacity-100"
                leave="ease-in duration-200" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" />
            </TransitionChild>
            <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
                <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                    <TransitionChild as="template" enter="ease-out duration-300"
                        enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                        enter-to="opacity-100 translate-y-0 sm:scale-100" leave="ease-in duration-200"
                        leave-from="opacity-100 translate-y-0 sm:scale-100"
                        leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95">



                        <DialogPanel
                            class="relative transform  rounded-lg bg-white px-4 pb-4 pt-5 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-5xl sm:p-6">

                            <DialogTitle as="h3" class="mb-4 pr-8 text-base font-semibold leading-6 text-gray-900">
                                {{ header }}
                            </DialogTitle>

                            <div class="absolute right-0 top-0 pr-4 pt-4 sm:block">
                                <button type="button"
                                    class="rounded-md bg-white text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                                    @click="handleClose">
                                    <span class="sr-only">{{ $t('Close') }}</span>
                                    <XMarkIcon class="h-6 w-6" aria-hidden="true" />
                                </button>
                            </div>

                            <div v-if="loading" class="w-full h-full">
                                <div class="flex justify-center items-center space-x-3">
                                    <div>
                                        <svg class="animate-spin  h-10 w-10 text-blue-600"
                                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                stroke-width="4">
                                            </circle>
                                            <path class="opacity-75" fill="currentColor"
                                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                            </path>
                                        </svg>
                                    </div>
                                    <div class="text-lg text-blue-600 m-auto">{{ $t('Loading...') }}</div>
                                </div>
                            </div>


                            <Vueform v-if="!loading" ref="form$" @mounted="form => form.disableValidation()" :endpoint="submitForm" @success="handleSuccess"
                                @error="handleError" @response="handleResponse" :display-errors="false" :default="{
                                    extension_uuid: options.item.extension_uuid ?? '',
                                    directory_first_name: options.item.directory_first_name ?? '',
                                    directory_last_name: options.item.directory_last_name ?? '',
                                    extension: options.item.extension ?? '',
                                    last_name: options.item.last_name ?? '',
                                    voicemail_mail_to: options.item.email ?? '',
                                    description: options.item.description ?? '',
                                    suspended: options.item.suspended ?? false,
                                    enabled: options.item.enabled ?? 'true',
                                    do_not_disturb: options.item.do_not_disturb ?? 'false',
                                    directory_visible: options.item.directory_visible ?? '',
                                    directory_exten_visible: options.item.directory_exten_visible ?? '',
                                    outbound_caller_id_number: options.item.outbound_caller_id_number_e164 ?? '',
                                    emergency_caller_id_number: options.item.emergency_caller_id_number_e164 ?? '',
                                    outbound_caller_id_name: options.item.outbound_caller_id_name ?? '',
                                    emergency_caller_id_name: options.item.emergency_caller_id_name ?? '',
                                    emergency_location: options.item.emergency_location ?? '',
                                    call_timeout: options.item.call_timeout ?? null,
                                    call_screen_enabled: options.item.call_screen_enabled ?? 'false',
                                    max_registrations: options.item.max_registrations ?? '',
                                    limit_max: options.item.limit_max ?? '',
                                    limit_destination: options.item.limit_destination ?? '',
                                    toll_allow: options.item.toll_allow ?? '',
                                    call_group: options.item.call_group ?? '',
                                    hold_music: options.item.hold_music ?? '',
                                    auth_acl: options.item.auth_acl ?? '',
                                    cidr: options.item.cidr ?? '',
                                    sip_force_contact: options.item.sip_force_contact ?? '',
                                    sip_force_expires: options.item.sip_force_expires ?? '',
                                    sip_bypass_media: options.item.sip_bypass_media ?? '',
                                    mwi_account: options.item.mwi_account ?? '',
                                    absolute_codec_string: options.item.absolute_codec_string ?? '',
                                    dial_string: options.item.dial_string ?? '',
                                    force_ping: options.item.force_ping ?? 'false',
                                    user_context: options.item.user_context ?? '',
                                    accountcode: options.item.accountcode ?? '',
                                    exclude_from_ringotel_stale_users: options.item?.mobile_app?.exclude_from_stale_report ?? false,
                                    recording: !!options.item.user_record,
                                    user_record: options.item.user_record ?? null,
                                    forward_all_enabled: props.options.item.forward_all_enabled ?? 'false',
                                    forward_all_action: props.options.item.forward_all_action ?? '',

                                    // only set forward_all_external_target when forwarding_action==='external'
                                    forward_all_external_target: props.options.item.forward_all_action === 'external'
                                        ? props.options.item.forward_all_target_extension ?? null
                                        : null,

                                    // for any other action, set forward_target
                                    forward_all_target: props.options.item.forward_all_action != 'external'
                                        ? { value: props.options.item.forward_all_target_uuid ?? null, extension: props.options.item.forward_all_target_extension ?? null, name: props.options.item.forward_all_target_name ?? null }
                                        : null,

                                    forward_busy_enabled: props.options.item.forward_busy_enabled ?? 'false',
                                    forward_busy_action: props.options.item.forward_busy_action ?? '',

                                    // only set forward_busy_external_target when action is 'external'
                                    forward_busy_external_target: props.options.item.forward_busy_action === 'external'
                                        ? props.options.item.forward_busy_target_extension ?? null
                                        : null,

                                    // for any other action, set forward_busy_target
                                    forward_busy_target: props.options.item.forward_busy_action != 'external'
                                        ? {
                                            value: props.options.item.forward_busy_target_uuid ?? null,
                                            extension: props.options.item.forward_busy_target_extension ?? null,
                                            name: props.options.item.forward_busy_target_name ?? null,
                                        }
                                        : null,

                                    forward_no_answer_enabled: props.options.item.forward_no_answer_enabled ?? 'false',
                                    forward_no_answer_action: props.options.item.forward_no_answer_action ?? '',

                                    forward_no_answer_external_target: props.options.item.forward_no_answer_action === 'external'
                                        ? props.options.item.forward_no_answer_target_extension ?? null
                                        : null,

                                    forward_no_answer_target: props.options.item.forward_no_answer_action != 'external'
                                        ? {
                                            value: props.options.item.forward_no_answer_target_uuid ?? null,
                                            extension: props.options.item.forward_no_answer_target_extension ?? null,
                                            name: props.options.item.forward_no_answer_target_name ?? null,
                                        }
                                        : null,


                                    forward_user_not_registered_enabled: props.options.item.forward_user_not_registered_enabled ?? 'false',
                                    forward_user_not_registered_action: props.options.item.forward_user_not_registered_action ?? '',

                                    forward_user_not_registered_external_target: props.options.item.forward_user_not_registered_action === 'external'
                                        ? props.options.item.forward_user_not_registered_target_extension ?? null
                                        : null,

                                    forward_user_not_registered_target: props.options.item.forward_user_not_registered_action != 'external'
                                        ? {
                                            value: props.options.item.forward_user_not_registered_target_uuid ?? null,
                                            extension: props.options.item.forward_user_not_registered_target_extension ?? null,
                                            name: props.options.item.forward_user_not_registered_target_name ?? null,
                                        }
                                        : null,



                                    follow_me_enabled: options.item.follow_me_enabled ?? 'false',
                                    // follow_me_destinations: options.item.follow_me_destinations ?? [],
                                    follow_me_destinations: (
                                        options.item.follow_me_destinations?.length > 0 &&
                                            options.item.follow_me_destinations[0].destination == options.item.extension
                                            ? options.item.follow_me_destinations.slice(1).map(dest => ({
                                                ...dest,
                                                delay: Math.max(0, (dest.delay ?? 0) - (options.item.follow_me_destinations[0].timeout ?? 0)),
                                            }))
                                            : (options.item.follow_me_destinations ?? [])
                                    ),
                                    follow_me_ring_my_phone_timeout: (
                                        options.item.follow_me_destinations?.length > 0 &&
                                            options.item.follow_me_destinations[0].destination == options.item.extension
                                            ? options.item.follow_me_destinations[0].timeout
                                            : 0
                                    ),

                                    voicemail_enabled: options.voicemail?.voicemail_enabled ?? 'false',
                                    voicemail_id: options.voicemail?.voicemail_id ?? '',
                                    voicemail_password: options.voicemail?.voicemail_password ?? options.item.voicemail,
                                    voicemail_description: options.voicemail?.voicemail_description ?? '',
                                    voicemail_transcription_enabled: options.voicemail?.voicemail_transcription_enabled ?? 'true',
                                    voicemail_file: ['attach', 'link'].includes(options.voicemail?.voicemail_file) ? options.voicemail.voicemail_file : '',
                                    voicemail_local_after_email: options.voicemail?.voicemail_file === 'link' ? 'true' : (options.voicemail?.voicemail_local_after_email ?? 'true'),
                                    voicemail_copies: options.voicemail_copies ?? [],
                                    greeting_id: options.voicemail?.greeting_id ?? null,
                                    voicemail_tutorial: options.voicemail?.voicemail_tutorial ?? 'false',
                                    voicemail_recording_instructions: options.voicemail?.voicemail_recording_instructions ?? 'true',
                                    voicemail_sms_to: options.voicemail?.voicemail_sms_to ?? '',
                                    voicemail_alternate_greet_id: options.voicemail?.voicemail_alternate_greet_id ?? '',

                                }">

                                <template #empty>

                                    <div class="lg:grid lg:grid-cols-12 lg:gap-x-5">
                                        <div class="px-2 py-6 sm:px-6 lg:col-span-3 lg:px-0 lg:py-0">
                                            <FormTabs view="vertical" @select="handleTabSelected">
                                                <FormTab name="page0" :label="$t('Basic Info')" :elements="[
                                                    'basic_info_title',
                                                    'uuid_clean',
                                                    'directory_first_name',
                                                    'directory_last_name',
                                                    'extension',
                                                    'extension_uuid',
                                                    'voicemail_mail_to',
                                                    'description',
                                                    'user_enabled',
                                                    'enabled',
                                                    'suspended',
                                                    'do_not_disturb',
                                                    'call_timeout',
                                                    'divider',
                                                    'divider1',
                                                    'divider2',
                                                    'recording',
                                                    'user_record',
                                                    'divider17',
                                                    'container_2',
                                                    'container_basic',
                                                    'submit_basic',

                                                ]" />
                                                <FormTab name="caller_id" :label="$t('Caller ID')" :elements="[
                                                    'external_caller_id_title',
                                                    'emergency_caller_id_title',
                                                    'outbound_caller_id_number',
                                                    'outbound_caller_id_name',
                                                    'emergency_caller_id_number',
                                                    'emergency_caller_id_name',
                                                    'emergency_location',
                                                    'container_caller_id',
                                                    'submit_caller_id',

                                                ]"
                                                    :conditions="[() => options.permissions.manage_external_caller_id_number || options.permissions.manage_emergency_caller_id_number]" />
                                                <FormTab name="call_forward" :label="$t('Call Forward')" :elements="[
                                                    'forward_all_calls_title',
                                                    'forward_all_enabled',
                                                    'token_title',
                                                    'forward_all_action',
                                                    'forward_all_target',
                                                    'forward_all_external_target',
                                                    'divider5',
                                                    'forward_busy_title',
                                                    'forward_busy_enabled',
                                                    'forward_busy_action',
                                                    'forward_busy_target',
                                                    'forward_busy_external_target',
                                                    'divider6',
                                                    'forward_no_answer_title',
                                                    'forward_no_answer_enabled',
                                                    'forward_no_answer_action',
                                                    'forward_no_answer_target',
                                                    'forward_no_answer_external_target',
                                                    'divider7',
                                                    'forward_user_not_registered_title',
                                                    'forward_user_not_registered_enabled',
                                                    'forward_user_not_registered_action',
                                                    'forward_user_not_registered_target',
                                                    'forward_user_not_registered_external_target',
                                                    'divider8',
                                                    'follow_me_title',
                                                    'follow_me_enabled',
                                                    'divider9',
                                                    'follow_me_destinations',
                                                    'members_title',
                                                    'selectedDestinations',
                                                    'follow_me_ring_my_phone_timeout',
                                                    'addFollowMeDestinationsButton',
                                                    'container_forward',
                                                    'submit_forward',

                                                ]" :conditions="[() => options.permissions.manage_forwarding]" />
                                                <FormTab name="voicemail" :label="$t('Voicemail')" :elements="[
                                                    'voicemail_title',
                                                    'voicemail_enabled',
                                                    'voicemail_password',
                                                    'voicemail_description',
                                                    'voicemail_transcription_enabled',
                                                    'divider10',
                                                    'voicemail_file',
                                                    'divider11',
                                                    'voicemail_local_after_email',
                                                    'voicemail_copies',
                                                    'divider12',
                                                    'voicemail_greetings_title',
                                                    'voicemail_action_buttons',
                                                    'greeting_id',
                                                    'delete_button',
                                                    'name_greeting_title',
                                                    'divider13',
                                                    'voicemail_name_title',
                                                    'voicemail_name_action_buttons',
                                                    'divider14',
                                                    'voicemail_advanced_title',
                                                    'voicemail_tutorial',
                                                    'divider15',
                                                    'voicemail_recording_instructions',
                                                    'divider18',
                                                    'voicemail_sms_to',
                                                    'container_voicemail',
                                                    'submit_voicemail',
                                                    'voicemail_alternate_greet_id',

                                                ]" :conditions="[() => options.permissions.manage_voicemail]" />

                                                <FormTab name="devices" :label="$t('Devices')" :elements="[
                                                    'devices_title',
                                                    'container1',
                                                    'assign_existing',
                                                    'device_table',
                                                    'container_devices',
                                                    'submit_devices',
                                                    'add_device',

                                                ]" />

                                                <FormTab name="mobile_app" :label="$t('Mobile App')" :elements="[
                                                    'mobile_app_title',
                                                    'mobile_app_status',
                                                    'mobile_app_ringotel_state',
                                                    'enable_mobile_app',
                                                    'enable_mobile_app_contact',
                                                    'mobile_app_connection',
                                                    'mobile_app_credentials',
                                                    'submit_enabling_mobile_app',
                                                    'reset_mobile_app_password',
                                                    'deactivate_mobile_app',
                                                    'activate_mobile_app',
                                                    'remove_mobile_app',
                                                    'mobile_app_devices',
                                                    'mobile_app_loading',
                                                    'mobile_app_error',
                                                    'container2',
                                                    'container3',
                                                    'container4',
                                                    'container5',
                                                    'container_mobile_app',
                                                    'submit_mobile_app',

                                                ]" :conditions="[() => options.permissions.manage_mobile_app]" />

                                                <FormTab name="sip_credentials" :label="$t('SIP Credentials')" :elements="[
                                                    'sip_credentials_title',
                                                    'show_sip_credentials',
                                                    'sip_credentials',
                                                    'regenerate_sip_credentials',
                                                    'edit_sip_password',
                                                    'submit_sip_credentials',

                                                ]" :conditions="[() => options.permissions.extension_password]" />

                                                <FormTab name="advanced" :label="$t('Advanced Settings')" :elements="[
                                                    'advanced_title',
                                                    'directory_visible',
                                                    'directory_exten_visible',
                                                    'call_screen_enabled',
                                                    'max_registrations',
                                                    'limit_destination',
                                                    'toll_allow',
                                                    'call_group',
                                                    'limit_max',
                                                    'hold_music',
                                                    'cidr',
                                                    'sip_force_contact',
                                                    'sip_force_expires',
                                                    'sip_bypass_media',
                                                    'mwi_account',
                                                    'absolute_codec_string',
                                                    'dial_string',
                                                    'force_ping',
                                                    'user_context',
                                                    'accountcode',
                                                    'exclude_from_ringotel_stale_users',
                                                    'auth_acl',
                                                    'divider3',
                                                    'divider4',
                                                    'divider16',
                                                    'container_advanced',
                                                    'submit_advanced',

                                                ]" :conditions="[() => options.permissions.extension_advanced]" />
                                            </FormTabs>
                                        </div>

                                        <div
                                            class="sm:px-6 lg:col-span-9 shadow sm:rounded-md space-y-6 text-gray-600 bg-gray-50 px-4 py-6 sm:p-6">
                                            <FormElements>

                                                <HiddenElement name="extension_uuid" :meta="true" />
                                                <StaticElement name="uuid_clean"
                                                    :conditions="[() => options.permissions.is_superadmin]">

                                                    <div class="mb-1">
                                                        <div class="text-sm font-medium text-gray-600 mb-1">
                                                            {{ $t('Unique ID') }}
                                                        </div>

                                                        <div class="flex items-center group">
                                                            <span class="text-sm text-gray-900 select-all font-normal">
                                                                {{ options.item.extension_uuid }}
                                                            </span>
                                                            <button type="button"
                                                                @click="handleCopyToClipboard(options.item.extension_uuid)"
                                                                class="ml-2 p-1 rounded-full text-gray-400 hover:text-blue-600 hover:bg-blue-50 transition-colors focus:outline-none focus:ring-2 focus:ring-offset-2"
                                                                :title="$t('Copy to clipboard')">
                                                                <!-- Small Copy Icon -->
                                                                <ClipboardDocumentIcon
                                                                    class="h-4 w-4 text-gray-500 hover:text-gray-900  cursor-pointer" />
                                                            </button>
                                                        </div>
                                                    </div>
                                                </StaticElement>
                                                <StaticElement name="basic_info_title" tag="h4" :content="$t('Basic Info')"
                                                    :description="$t('Fill in basic details to identify and describe this extension.')" />
                                                <TextElement name="directory_first_name" :label="$t('First Name')"
                                                    :placeholder="$t('Enter First Name')" :floating="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" />
                                                <TextElement name="directory_last_name" :label="$t('Last Name')"
                                                    :placeholder="$t('Enter Last Name')" :floating="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" />
                                                <TextElement name="extension" :label="$t('Extension')"
                                                    :placeholder="$t('Enter Extension')" :floating="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        }
                                                    }" :disabled="!options.permissions.extension_extension" />

                                                <TextElement name="voicemail_mail_to" :label="$t('Email')"
                                                    :placeholder="$t('Enter Email')" :floating="false" :columns="{
                                                        container: 6,
                                                    }" />
                                                <TextElement name="description" :label="$t('Description')"
                                                    :placeholder="$t('Enter Description')" :floating="false" />

                                                <GroupElement name="container_2" />

                                                <ToggleElement name="suspended" :text="$t('Suspended')"
                                                    :description="$t('Prevents users from making or receiving calls, except for emergency calls. Typically used for billing or policy-related suspensions.')"
                                                    :replace-class="{
                                                        'toggle.toggleOn': {
                                                            'form-bg-primary': 'bg-red-500',
                                                            'form-border-color-primary': 'border-red-500',
                                                            'form-color-on-primary': 'form-color-on-danger'

                                                        }
                                                    }" :disabled="!options.permissions.extension_suspended" />

                                                <StaticElement name="divider" tag="hr" />

                                                <ToggleElement name="do_not_disturb" :text="$t('Do Not Disturb')"
                                                    true-value="true" false-value="false" :replace-class="{
                                                        'toggle.toggleOn': {
                                                            'form-bg-primary': 'bg-red-500',
                                                            'form-border-color-primary': 'border-red-500',
                                                            'form-color-on-primary': 'form-color-on-danger'

                                                        }
                                                    }"
                                                    :conditions="[(form$) => options.permissions.extension_do_not_disturb && form$.el$('suspended')?.value != true]" />

                                                <StaticElement name="divider1" tag="hr"
                                                    :conditions="[(form$) => options.permissions.extension_do_not_disturb && form$.el$('suspended')?.value != true]" />

                                                <ToggleElement name="enabled" :text="$t('Status')" true-value="true"
                                                    false-value="false"
                                                    :description="$t('Activate or deactivate the extension. When deactivated, devices cannot connect and calls cannot be placed or received.')"
                                                    :conditions="[() => options.permissions.extension_enabled]" />

                                                <StaticElement name="divider2" tag="hr"
                                                    :conditions="[() => options.permissions.extension_enabled]" />

                                                <ToggleElement name="recording" :text="$t('Record Calls')" :submit="false"
                                                    :description="$t('Activate or deactivate call recording for the extension.')"
                                                    :conditions="[() => options.permissions.extension_user_record]" />

                                                <RadiogroupElement name="user_record" :items="[
                                                    {
                                                        value: 'all',
                                                        label: $t('All'),
                                                    },
                                                    {
                                                        value: 'local',
                                                        label: $t('Local'),
                                                    },
                                                    {
                                                        value: 'outbound',
                                                        label: $t('Outbound'),
                                                    },
                                                    {
                                                        value: 'inbound',
                                                        label: $t('Inbound'),
                                                    },
                                                ]" :label="$t('Record')" :conditions="[['recording', '==', true,],]" />

                                                <StaticElement name="divider17" tag="hr"
                                                    :conditions="[() => options.permissions.extension_user_record]" />

                                                <SelectElement name="call_timeout" :items="delayOptions" :search="true"
                                                    :native="false" :label="$t('Send unanswered calls to voicemail after')"
                                                    input-type="search" allow-absent autocomplete="off" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }"
                                                    :info="$t('Set how many seconds to ring before redirecting unanswered calls to voicemail.')"
                                                    :placeholder="$t('Select option')" :floating="false" />


                                                <GroupElement name="container_basic" />

                                                <ButtonElement name="submit_basic" :button-label="$t('Save')" :submits="true"
                                                    align="right" />


                                                <!-- Caller ID Tab -->
                                                <StaticElement name="external_caller_id_title" tag="h4"
                                                    :content="$t('External Caller ID')"
                                                    :description="$t('Define the External Caller ID that will be displayed on the recipient\'s device when dialing outside the company.')"
                                                    :conditions="[() => options.permissions.manage_external_caller_id_number]" />

                                                <SelectElement name="outbound_caller_id_number"
                                                    :items="options.phone_numbers" :search="true" :native="false"
                                                    input-type="search" autocomplete="off"
                                                    :conditions="[() => options.permissions.manage_external_caller_id_number]">
                                                    <template #description>
                                                        <CompanyCallerId v-if="showCompanyCallerId('outbound')"
                                                            :defaults="companyCallerId" type="outbound"
                                                            :phone-numbers="options.phone_numbers"
                                                            :extension-name="form$?.el$('outbound_caller_id_name')?.value"
                                                            @edit="showCompanyCallerIdModal = true" />
                                                    </template>
                                                </SelectElement>

                                                <TextElement name="outbound_caller_id_name" :label="$t('Name')"
                                                    :placeholder="companyNamePlaceholder('outbound') || $t('Enter External Caller ID Name')" :floating="false"
                                                    :conditions="[() => options.permissions.manage_external_caller_id_name]" />

                                                <StaticElement name="emergency_caller_id_title" tag="h4"
                                                    :content="$t('Emergency Caller ID')"
                                                    :description="$t('Define the Emergency Caller ID that will be displayed when dialing emergency services.')"
                                                    :conditions="[() => options.permissions.manage_emergency_caller_id_number]" />

                                                <SelectElement name="emergency_caller_id_number"
                                                    :items="options.emergency_phone_numbers" :search="true" :native="false"
                                                    input-type="search" autocomplete="off"
                                                    :conditions="[() => options.permissions.manage_emergency_caller_id_number]">
                                                    <template #description>
                                                        <CompanyCallerId v-if="showCompanyCallerId('emergency')"
                                                            :defaults="companyCallerId" type="emergency"
                                                            :phone-numbers="options.phone_numbers"
                                                            :extension-name="form$?.el$('emergency_caller_id_name')?.value"
                                                            @edit="showCompanyCallerIdModal = true" />
                                                    </template>
                                                </SelectElement>

                                                <TextElement name="emergency_caller_id_name" :label="$t('Name')"
                                                    :placeholder="companyNamePlaceholder('emergency') || $t('Enter Emergency Caller ID Name')" :floating="false"
                                                    :conditions="[() => options.permissions.manage_emergency_caller_id_name]" />

                                                <TextElement name="emergency_location" :label="$t('Location')" autocomplete="off"
                                                    :placeholder="$t('Suite, floor, or other location')" :floating="false"
                                                    :info="$t('Location information for Dynamic E911, such as a suite or floor. Your carrier must support this feature.')"
                                                    :conditions="[() => options.permissions.manage_emergency_caller_id_number]" />

                                                <GroupElement name="container_caller_id" />

                                                <ButtonElement name="submit_caller_id" :button-label="$t('Save')"
                                                    :submits="true" align="right" />

                                                <!-- Call Forward Tab -->

                                                <StaticElement name="forward_all_calls_title" tag="h4"
                                                    :content="$t('Forward All Calls')"
                                                    :description="$t('Instantly and unconditionally forward all incoming calls to another destination. No calls will ring to your phone until forwarding is disabled.')"
                                                    :conditions="[() => options.permissions.extension_forward_all]" />

                                                <ToggleElement name="forward_all_enabled" :labels="{
                                                    on: $t('On'),
                                                    off: $t('Off'),
                                                }" true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_forward_all]" />

                                                <SelectElement name="forward_all_action"
                                                    :items="options.forwarding_types" :search="true" :native="false"
                                                    :label="$t('Choose Action')" input-type="search" autocomplete="off"
                                                    :placeholder="$t('Choose Action')" :floating="false" :strict="false"
                                                    :conditions="[['forward_all_enabled', '==', 'true'],]" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" @change="(newValue, oldValue, el$) => {
                                                        let forward_all_target = el$.form$.el$('forward_all_target')

                                                        // only clear when this isn’t the very first time (i.e. oldValue was set)
                                                        if (oldValue !== null && oldValue !== undefined) {
                                                            forward_all_target.clear();
                                                        }

                                                        forward_all_target.updateItems()
                                                    }" />
                                                <SelectElement name="forward_all_target" :items="async (query, input) => {
                                                    let forward_all_action = input.$parent.el$.form$.el$('forward_all_action');

                                                    try {
                                                        let response = await forward_all_action.$vueform.services.axios.post(
                                                            options.routes.get_routing_options,
                                                            { category: forward_all_action.value }
                                                        );
                                                        // console.log(response.data.options);
                                                        return response.data.options;
                                                    } catch (error) {
                                                        emit('error', error);
                                                        return [];  // Return an empty array in case of error
                                                    }
                                                }" :search="true" label-prop="name" :native="false" :label="$t('Target')"
                                                    input-type="search" allow-absent :object="true"
                                                    :format-data="formatTarget" autocomplete="off"
                                                    :placeholder="$t('Choose Target')" :floating="false" :strict="false"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_all_enabled', '==', 'true'],
                                                        ['forward_all_action', 'not_empty'],
                                                        ['forward_all_action', 'not_in', ['external']]
                                                    ]" />

                                                <TextElement name="forward_all_external_target" :label="$t('Target')"
                                                    :placeholder="$t('Enter External Number')" :floating="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_all_enabled', '==', 'true'],
                                                        ['forward_all_action', 'not_empty'],
                                                        ['forward_all_action', 'in', ['external']]
                                                    ]" />
                                                <StaticElement name="divider5" tag="hr"
                                                    :conditions="[() => options.permissions.extension_forward_all]" />



                                                <StaticElement name="forward_busy_title" tag="h4"
                                                    :content="$t('When user is busy')"
                                                    :description="$t('Automatically redirect incoming calls to a different destination when your line is busy or Do Not Disturb is active.')"
                                                    :conditions="[() => options.permissions.extension_forward_busy]" />

                                                <ToggleElement name="forward_busy_enabled" :labels="{
                                                    on: $t('On'),
                                                    off: $t('Off'),
                                                }" true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_forward_busy]" />

                                                <SelectElement name="forward_busy_action"
                                                    :items="options.forwarding_types" :search="true" :native="false"
                                                    :label="$t('Choose Action')" input-type="search" autocomplete="off"
                                                    :placeholder="$t('Choose Action')" :floating="false" :strict="false"
                                                    :conditions="[['forward_busy_enabled', '==', 'true']]" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" @change="(newValue, oldValue, el$) => {
                                                        let forward_busy_target = el$.form$.el$('forward_busy_target');

                                                        // only clear when this isn’t the very first time (i.e. oldValue was set)
                                                        if (oldValue !== null && oldValue !== undefined) {
                                                            forward_busy_target.clear();
                                                        }

                                                        forward_busy_target.updateItems();
                                                    }" />

                                                <SelectElement name="forward_busy_target" :items="async (query, input) => {
                                                    let forward_busy_action = input.$parent.el$.form$.el$('forward_busy_action');

                                                    try {
                                                        let response = await forward_busy_action.$vueform.services.axios.post(
                                                            options.routes.get_routing_options,
                                                            { category: forward_busy_action.value }
                                                        );
                                                        // console.log(response.data.options);
                                                        return response.data.options;
                                                    } catch (error) {
                                                        emit('error', error);
                                                        return [];  // Return an empty array in case of error
                                                    }
                                                }" :search="true" label-prop="name" :native="false" :label="$t('Target')"
                                                    input-type="search" allow-absent :object="true"
                                                    :format-data="formatTarget" autocomplete="off"
                                                    :placeholder="$t('Choose Target')" :floating="false" :strict="false"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_busy_enabled', '==', 'true'],
                                                        ['forward_busy_action', 'not_empty'],
                                                        ['forward_busy_action', 'not_in', ['external']]
                                                    ]" />

                                                <TextElement name="forward_busy_external_target" :label="$t('Target')"
                                                    :placeholder="$t('Enter External Number')" :floating="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_busy_enabled', '==', 'true'],
                                                        ['forward_busy_action', 'not_empty'],
                                                        ['forward_busy_action', 'in', ['external']]
                                                    ]" />
                                                <StaticElement name="divider6" tag="hr"
                                                    :conditions="[() => options.permissions.extension_forward_busy]" />

                                                <StaticElement name="forward_no_answer_title" tag="h4"
                                                    :content="$t('When user does not answer the call')"
                                                    :description="$t('Automatically redirect incoming calls to another number if you do not answer within a set time.')"
                                                    :conditions="[() => options.permissions.extension_forward_no_answer]" />

                                                <ToggleElement name="forward_no_answer_enabled" :labels="{
                                                    on: $t('On'),
                                                    off: $t('Off'),
                                                }" true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_forward_no_answer]" />

                                                <SelectElement name="forward_no_answer_action"
                                                    :items="options.forwarding_types" :search="true" :native="false"
                                                    :label="$t('Choose Action')" input-type="search" autocomplete="off"
                                                    :placeholder="$t('Choose Action')" :floating="false" :strict="false"
                                                    :conditions="[['forward_no_answer_enabled', '==', 'true']]"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" @change="(newValue, oldValue, el$) => {
                                                        let forward_no_answer_target = el$.form$.el$('forward_no_answer_target');

                                                        // only clear when this isn’t the very first time (i.e. oldValue was set)
                                                        if (oldValue !== null && oldValue !== undefined) {
                                                            forward_no_answer_target.clear();
                                                        }

                                                        forward_no_answer_target.updateItems();
                                                    }" />

                                                <SelectElement name="forward_no_answer_target" :items="async (query, input) => {
                                                    let forward_no_answer_action = input.$parent.el$.form$.el$('forward_no_answer_action');

                                                    try {
                                                        let response = await forward_no_answer_action.$vueform.services.axios.post(
                                                            options.routes.get_routing_options,
                                                            { category: forward_no_answer_action.value }
                                                        );
                                                        // console.log(response.data.options);
                                                        return response.data.options;
                                                    } catch (error) {
                                                        emit('error', error);
                                                        return [];  // Return an empty array in case of error
                                                    }
                                                }" :search="true" label-prop="name" :native="false" :label="$t('Target')"
                                                    input-type="search" allow-absent :object="true"
                                                    :format-data="formatTarget" autocomplete="off"
                                                    :placeholder="$t('Choose Target')" :floating="false" :strict="false"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_no_answer_enabled', '==', 'true'],
                                                        ['forward_no_answer_action', 'not_empty'],
                                                        ['forward_no_answer_action', 'not_in', ['external']]
                                                    ]" />

                                                <TextElement name="forward_no_answer_external_target" :label="$t('Target')"
                                                    :placeholder="$t('Enter External Number')" :floating="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_no_answer_enabled', '==', 'true'],
                                                        ['forward_no_answer_action', 'not_empty'],
                                                        ['forward_no_answer_action', 'in', ['external']]
                                                    ]" />

                                                <StaticElement name="divider7" tag="hr"
                                                    :conditions="[() => options.permissions.extension_forward_no_answer]" />


                                                <StaticElement name="forward_user_not_registered_title" tag="h4"
                                                    :content="$t('When Device Is Not Registered (Internet Outage)')"
                                                    :description="$t('Redirect calls to a different number if your device is not registered or unreachable.')"
                                                    :conditions="[() => options.permissions.extension_forward_not_registered]" />

                                                <ToggleElement name="forward_user_not_registered_enabled" :labels="{
                                                    on: $t('On'),
                                                    off: $t('Off'),
                                                }" true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_forward_not_registered]" />

                                                <SelectElement name="forward_user_not_registered_action"
                                                    :items="options.forwarding_types" :search="true" :native="false"
                                                    :label="$t('Choose Action')" input-type="search" autocomplete="off"
                                                    :placeholder="$t('Choose Action')" :floating="false" :strict="false"
                                                    :conditions="[['forward_user_not_registered_enabled', '==', 'true']]"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" @change="(newValue, oldValue, el$) => {
                                                        let forward_user_not_registered_target = el$.form$.el$('forward_user_not_registered_target');

                                                        // only clear when this isn’t the very first time (i.e. oldValue was set)
                                                        if (oldValue !== null && oldValue !== undefined) {
                                                            forward_user_not_registered_target.clear();
                                                        }

                                                        forward_user_not_registered_target.updateItems();
                                                    }" />

                                                <SelectElement name="forward_user_not_registered_target" :items="async (query, input) => {
                                                    let forward_user_not_registered_action = input.$parent.el$.form$.el$('forward_user_not_registered_action');

                                                    try {
                                                        let response = await forward_user_not_registered_action.$vueform.services.axios.post(
                                                            options.routes.get_routing_options,
                                                            { category: forward_user_not_registered_action.value }
                                                        );
                                                        // console.log(response.data.options);
                                                        return response.data.options;
                                                    } catch (error) {
                                                        emit('error', error);
                                                        return [];  // Return an empty array in case of error
                                                    }
                                                }" :search="true" label-prop="name" :native="false" :label="$t('Target')"
                                                    input-type="search" allow-absent :object="true"
                                                    :format-data="formatTarget" autocomplete="off"
                                                    :placeholder="$t('Choose Target')" :floating="false" :strict="false"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_user_not_registered_enabled', '==', 'true'],
                                                        ['forward_user_not_registered_action', 'not_empty'],
                                                        ['forward_user_not_registered_action', 'not_in', ['external']]
                                                    ]" />

                                                <TextElement name="forward_user_not_registered_external_target"
                                                    :label="$t('Target')" :placeholder="$t('Enter External Number')" :floating="false"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        ['forward_user_not_registered_enabled', '==', 'true'],
                                                        ['forward_user_not_registered_action', 'not_empty'],
                                                        ['forward_user_not_registered_action', 'in', ['external']]
                                                    ]" />

                                                <StaticElement name="divider8" tag="hr"
                                                    :conditions="[() => options.permissions.extension_forward_not_registered]" />


                                                <StaticElement name="follow_me_title" tag="h4"
                                                    :content="$t('Call Sequence (Follow Me)')"
                                                    :description="$t('Calls ring all your devices first, then your backup destinations one at a time until someone answers')"
                                                    :conditions="[() => options.permissions.extension_call_sequence]" />

                                                <ToggleElement name="follow_me_enabled" :labels="{
                                                    on: $t('On'),
                                                    off: $t('Off'),
                                                }" true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_call_sequence]" />

                                                <SelectElement name="follow_me_ring_my_phone_timeout"
                                                    :items="timeoutOptions" :search="true" :native="false"
                                                    :label="$t('Ring my devices first for')" input-type="search" allow-absent
                                                    autocomplete="off" :columns="{

                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" size="sm"
                                                    :info="$t('How long to ring your devices before trying your other destinations or contacts.')"
                                                    :placeholder="$t('Select option')" :floating="false"
                                                    :conditions="[['follow_me_enabled', '==', 'true']]" />


                                                <TagsElement name="selectedDestinations" :close-on-select="true"
                                                    :items="availableDestinations" :create="true" :search="true"
                                                    :groups="true" :native="false"
                                                    :label="$t('Add Backup Destinations or Contacts')" input-type="search"
                                                    autocomplete="off"
                                                    :placeholder="$t('Search by name, extension, or enter a number')"
                                                    :floating="false" :hide-selected="false" :object="true"
                                                    :group-hide-empty="true" :append-new-option="false" :submit="false"
                                                    :description="$t('Choose from the list of available options or enter an external number manually.')"
                                                    :conditions="[['follow_me_enabled', '==', 'true']]" />

                                                <ButtonElement @click="addSelectedDestinations"
                                                    name="addFollowMeDestinationsButton" :button-label="$t('Add to Sequence')"
                                                    :secondary="true" align="center" :full="false"
                                                    :conditions="[['follow_me_enabled', '==', 'true']]" />

                                                <ListElement name="follow_me_destinations" :sort="true"
                                                    :controls="{ add: false }"
                                                    :add-classes="{ ListElement: { listItem: 'bg-white p-4 mb-4 rounded-lg shadow-md' } }"
                                                    :conditions="[['follow_me_enabled', '==', 'true']]">
                                                    <template #default="{ index }">
                                                        <ObjectElement :name="index">
                                                            <HiddenElement name="destination" :meta="true" />
                                                            <StaticElement name="p_1" tag="p" :content="(el$) => {
                                                                const num = el$.parent.value.destination;
                                                                return getDestinationLabel(num);
                                                            }" :columns="{ default: { container: 8, }, sm: { container: 4, }, }"
                                                                :label="$t('Destination')"
                                                                :attrs="{ class: 'text-base font-semibold' }" />

                                                            <SelectElement name="delay" :items="delayOptions"
                                                                :search="true" :native="false" :label="$t('Delay')"
                                                                input-type="search" allow-absent autocomplete="off"
                                                                :columns="{
                                                                    default: {
                                                                        container: 6,
                                                                    },
                                                                    sm: {
                                                                        container: 4,
                                                                    },
                                                                }" size="sm"
                                                                :info="$t('How many seconds to wait before starting to ring this member.')"
                                                                :placeholder="$t('Select option')" :floating="false" />


                                                            <SelectElement name="timeout" :items="timeoutOptions"
                                                                :search="true" :native="false" :label="$t('Ring for')"
                                                                input-type="search" allow-absent autocomplete="off"
                                                                :columns="{
                                                                    default: {
                                                                        container: 6,
                                                                    },
                                                                    sm: {
                                                                        container: 4,
                                                                    },
                                                                }" size="sm"
                                                                :info="$t('How many seconds to keep ringing this member before giving up.')"
                                                                :placeholder="$t('Select option')" :floating="false" />


                                                            <ToggleElement name="prompt" align="left" size="sm"
                                                                true-value="1" false-value="false"
                                                                :text="$t('Enable answer confirmation')"
                                                                :description="$t('This prevents voicemails and automated systems from answering a call.')"
                                                                :info="$t('Enable answer confirmation to prevent voicemails and automated systems from answering a call.')" />


                                                        </ObjectElement>
                                                    </template>
                                                </ListElement>

                                                <GroupElement name="container_forward" />

                                                <ButtonElement name="submit_forward" :button-label="$t('Save')" :submits="true"
                                                    align="right" />



                                                <!-- Voicemail Tab -->

                                                <StaticElement name="voicemail_title" tag="h4" :content="$t('Voicemail')"
                                                    :description="$t('Customize voicemail preferences')" />
                                                <ToggleElement name="voicemail_enabled" :text="$t('Status')" true-value="true"
                                                    false-value="false" default="true" />

                                                <HiddenElement name="voicemail_id" :meta="true"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <TextElement name="voicemail_password" :label="$t('Password')" :columns="{
                                                    sm: {
                                                        container: 6,
                                                    },
                                                }" :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <TextElement name="voicemail_description" :label="$t('Description')"
                                                    :placeholder="$t('Enter Description')" :floating="false"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <ToggleElement name="voicemail_transcription_enabled"
                                                    :text="$t('Voicemail Transcription')" true-value="true" false-value="false"
                                                    :description="$t('Convert voicemail messages to text using AI-powered transcription.')"
                                                    :conditions="[
                                                        (form$) => form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.manage_voicemail_transcription
                                                    ]" />

                                                <StaticElement name="divider10" tag="hr"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <SelectElement name="voicemail_file" :items="voicemailFileOptions"
                                                    :native="false" :label="$t('Voicemail Recording Delivery')"
                                                    value-prop="value" label-prop="label"
                                                    :description="$t('Choose whether voicemail emails include the recording as an attachment, a download link, or not at all.')"
                                                    @change="handleVoicemailFileChange"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <StaticElement name="divider11" tag="hr"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <ToggleElement name="voicemail_local_after_email"
                                                    :text="$t('Automatically Delete Voicemail After Email')" true-value="false"
                                                    false-value="true"
                                                    :description="$t('Remove voicemail from the cloud once the email is sent.')"
                                                    :disabled="isAutoDeleteDisabled"
                                                    :conditions="[
                                                        (form$) => form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.manage_voicemail_auto_delete
                                                    ]" />

                                                <TagsElement name="voicemail_copies" :search="true"
                                                    :items="options.all_voicemails"
                                                    :label="$t('Copy Voicemail to Other Extensions')" input-type="search"
                                                    autocomplete="off"
                                                    :description="$t('Automatically send a copy of the voicemail to selected additional extensions.')"
                                                    :floating="false" :placeholder="$t('Enter name or extension')"
                                                    :conditions="[
                                                        (form$) => form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.manage_voicemail_copies
                                                    ]" />

                                                <StaticElement name="divider12" tag="hr" top="1" bottom="1"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <!-- Voicemail Greetings -->
                                                <StaticElement name="voicemail_greetings_title" tag="h4"
                                                    :content="$t('Voicemail Greetings')"
                                                    :description="$t('Customize the message that callers hear when they reach your voicemail.')"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />


                                                <SelectElement name="greeting_id" :search="true" :native="false"
                                                    :label="$t('Select Greeting')" :items="fetchGreetings" input-type="search"
                                                    autocomplete="off" :placeholder="$t('Select Greeting')" :floating="false"
                                                    :strict="false" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        }
                                                    }" :conditions="[['voicemail_enabled', '==', 'true']]">
                                                    <template #after>
                                                        <span v-if="greetingTranscription" class="text-xs italic">
                                                            "{{ greetingTranscription }}"
                                                        </span>
                                                    </template>
                                                </SelectElement>

                                                <GroupElement name="voicemail_action_buttons"
                                                    :columns="{ container: 6, }"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]">

                                                    <ButtonElement v-if="!isAudioPlaying" @click="playGreeting"
                                                        :columns="{
                                                            container: 2,
                                                        }" name="play_button" label="&nbsp;" :secondary="true"
                                                        :conditions="[hasPlayableGreeting]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PlayCircleIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />
                                                    </ButtonElement>


                                                    <ButtonElement v-if="isAudioPlaying" @click="pauseGreeting"
                                                        name="pause_button" label="&nbsp;" :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PauseCircleIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-red-400 hover:bg-red-200 hover:text-red-600 active:bg-red-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <ButtonElement v-if="!isDownloading" @click="downloadGreeting"
                                                        name="download_button" label="&nbsp;" :secondary="true"
                                                        :columns="{
                                                            container: 2,
                                                        }" :conditions="[hasPlayableGreeting]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <CloudArrowDownIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <ButtonElement v-if="isDownloading" name="download_spinner_button"
                                                        label="&nbsp;" :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <Spinner :show="true"
                                                            class="h-8 w-8 ml-0 mr-0 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <!-- <ButtonElement @click="editGreeting" name="edit_button" label="&nbsp;"
                                                        :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :conditions="[hasPlayableGreeting]"                                                        
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PencilSquareIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement> -->

                                                    <ButtonElement @click="deleteGreeting" name="delete_button"
                                                        label="&nbsp;" :secondary="true" :columns="{
                                                            container: 2,
                                                        }" :conditions="[hasPlayableGreeting]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <TrashIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-red-400 hover:bg-red-200 hover:text-red-600 active:bg-red-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <ButtonElement @click="handleNewGreetingButtonClick"
                                                        name="add_button" label="&nbsp;" :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PlusIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                </GroupElement>


                                                <StaticElement name="divider13" top="1"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <StaticElement name="voicemail_name_title" tag="h4"
                                                    :content="$t('Dial-by-name Directory Name')"
                                                    :description="$t('Set the recorded name used by the dial-by-name directory to help callers locate this mailbox.')"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <StaticElement name="name_greeting_title" :columns="{
                                                    sm: {
                                                        container: 3,
                                                    },
                                                    md: {
                                                        container: 2,
                                                    },
                                                    lg: {
                                                        container: 3,
                                                    },
                                                }" :label="$t('Recorded Name')" info=""
                                                    :conditions="[['voicemail_enabled', '==', 'true']]">
                                                    <div class="pt-2 flex items-center whitespace-nowrap space-x-2">
                                                        <Badge v-if="hasCustomRecordedName"
                                                            :text="recordedName" backgroundColor="bg-green-50"
                                                            textColor="text-green-700" ringColor="ring-green-600/20" />

                                                        <Badge v-if="!hasCustomRecordedName"
                                                            :text="recordedName" backgroundColor="bg-blue-50"
                                                            textColor="text-blue-700" ringColor="ring-blue-600/20" />
                                                    </div>
                                                </StaticElement>


                                                <GroupElement name="voicemail_name_action_buttons"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]"
                                                    :columns="{ container: 6, }">

                                                    <ButtonElement v-if="!isNameAudioPlaying" @click="playRecordedName"
                                                        :columns="{
                                                            container: 2,
                                                        }" name="play_name_button" label="&nbsp;" :secondary="true"
                                                        :conditions="[function () { return hasCustomRecordedName }]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PlayCircleIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />
                                                    </ButtonElement>


                                                    <ButtonElement v-if="isNameAudioPlaying" @click="pauseRecordedName"
                                                        name="pause_name_button" label="&nbsp;" :secondary="true"
                                                        :columns="{
                                                            container: 2,
                                                        }"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PauseCircleIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-red-400 hover:bg-red-200 hover:text-red-600 active:bg-red-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <ButtonElement v-if="!isNameDownloading"
                                                        @click="downloadRecordedName" name="download_name_button"
                                                        label="&nbsp;" :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :conditions="[function () { return hasCustomRecordedName }]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <CloudArrowDownIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <ButtonElement v-if="isNameDownloading"
                                                        name="download_name_spinner_button" label="&nbsp;"
                                                        :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <Spinner :show="true"
                                                            class="h-8 w-8 ml-0 mr-0 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <!-- <ButtonElement @click="editGreeting" name="edit_button" label="&nbsp;"
                                                        :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :conditions="[hasPlayableGreeting]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PencilSquareIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement> -->

                                                    <ButtonElement @click="deleteRecordedName" name="delete_name_button"
                                                        label="&nbsp;" :secondary="true" :columns="{
                                                            container: 2,
                                                        }"
                                                        :conditions="[function () { return hasCustomRecordedName }]"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <TrashIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-red-400 hover:bg-red-200 hover:text-red-600 active:bg-red-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                    <ButtonElement @click="handleNewNameGreetingButtonClick"
                                                        name="add_name_button" label="&nbsp;" :secondary="true"
                                                        :columns="{
                                                            container: 2,
                                                        }"
                                                        :remove-classes="{ ButtonElement: { button_secondary: ['form-bg-btn-secondary'], button: ['form-border-width-btn'], button_enabled: ['focus:form-ring'], button_md: ['form-p-btn'] } }">
                                                        <PlusIcon
                                                            class="h-8 w-8 shrink-0 transition duration-500 ease-in-out py-1 rounded-full ring-1 text-blue-400 hover:bg-blue-200 hover:text-blue-600 active:bg-blue-300 active:duration-150 cursor-pointer" />

                                                    </ButtonElement>

                                                </GroupElement>


                                                <StaticElement name="divider14" tag="hr" top="1" bottom="1"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />


                                                <!-- Voicemail Advanced -->
                                                <StaticElement name="voicemail_advanced_title" tag="h4"
                                                    :content="$t('Advanced')"
                                                    :description="$t('Set advanced settings for this voicemail.')"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />


                                                <ToggleElement name="voicemail_tutorial" :text="$t('Play Voicemail Tutorial')"
                                                    true-value="true" false-value="false"
                                                    :description="$t('Provide user with a guided tutorial when accessing voicemail for the first time.')"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <StaticElement name="divider15" tag="hr"
                                                    :conditions="[['voicemail_enabled', '==', 'true']]" />

                                                <ToggleElement name="voicemail_recording_instructions"
                                                    :text="$t('Play Recording Instructions')" true-value="true"
                                                    false-value="false"
                                                    :description='$t("Play a prompt instructing callers to \"Record your message after the tone. Stop speaking to end the recording.\"")'
                                                    :conditions="[
                                                        (form$) => form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.manage_voicemail_recording_instructions
                                                    ]" />

                                                <StaticElement name="divider18" tag="hr" :conditions="[
                                                    function (form$) {
                                                        return form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.manage_voicemail_mobile_notifications
                                                    }
                                                ]" />

                                                <TextElement name="voicemail_sms_to"
                                                    :label="$t('Mobile Number to Receive Voicemail Notifications')" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" :conditions="[
                                                        function (form$) {
                                                            return form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.manage_voicemail_mobile_notifications
                                                        }
                                                    ]" />

                                                <TextElement name="voicemail_alternate_greet_id"
                                                    :label="$t('Announce Voicemail Extension as')"
                                                    :description="$t('The parameter allows you to override the voicemail extension number spoken by the system in the voicemail greeting. This controls system greetings that read back an extension number, not user recorded greetings.')"
                                                    :floating="false" :placeholder="$t('Enter extension')" :columns="{
                                                        sm: {
                                                            wrapper: 6,
                                                        },
                                                    }" :conditions="[
                                                        (form$) => form$.el$('voicemail_enabled')?.value == 'true' && options.permissions.is_superadmin
                                                    ]" />

                                                <GroupElement name="container_voicemail" />

                                                <ButtonElement name="submit_voicemail" :button-label="$t('Save')"
                                                    :submits="true" align="right" />

                                                <!-- Devices tab-->
                                                <StaticElement name="devices_title" tag="h4" :content="$t('Assigned Devices')"
                                                    :description="$t('View and manage devices assigned to this extension, or assign a new device.')" />


                                                <GroupElement name="container1" />

                                                <ButtonElement name="assign_existing" :button-label="$t('Assign Existing')"
                                                    @click="handleAssignDeviceButtonClick" :loading="isModalLoading"
                                                    :conditions="[() => options.permissions.extension_device_assign]"
                                                    :columns="{
                                                        container: 6,
                                                    }" align="left" :secondary="true" />

                                                <ButtonElement name="add_device" :button-label="$t('Add Device')" align="right"
                                                    @click="handleAddDeviceButtonClick" :loading="isModalLoading"
                                                    :conditions="[() => options.permissions.extension_device_create]"
                                                    :columns="{
                                                        container: 6,
                                                    }" />


                                                <StaticElement name="device_table">
                                                    <AssignedDevices :devices="devices" :loading="isDevicesLoading"
                                                        :permissions="options.permissions"
                                                        @edit-item="handleDeviceEditButtonClick"
                                                        @delete-item="handleUnassignDeviceButtonClick" />
                                                </StaticElement>

                                                <GroupElement name="container_devices" />

                                                <ButtonElement name="submit_devices" :button-label="$t('Save')" :submits="true"
                                                    align="right" />

                                                <!-- Mobile App tab -->

                                                <StaticElement name="mobile_app_title" tag="h4"
                                                    :content="$t('Mobile App Settings')"
                                                    :description="$t('Manage mobile app assigned to this extension')" />


                                                <StaticElement name="mobile_app_status"
                                                    :conditions="[() => mobileAppOptions]">
                                                    <div v-if="mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == 1"
                                                        class="flex items-center gap-x-3">
                                                        <div
                                                            class="flex-none rounded-full bg-green-400/10 p-1 text-green-400">
                                                            <div class="size-2 rounded-full bg-current" />
                                                        </div>
                                                        <h1 class="flex gap-x-3 text-md">
                                                            <span class="font-semibold ">{{ $t('Mobile App Status') }}:</span>
                                                            <Badge backgroundColor="bg-green-100"
                                                                textColor="text-green-700" :text="$t('Active')"
                                                                ringColor="ring-green-400/20"
                                                                class="px-2 py-1 text-xs font-semibold" />
                                                        </h1>
                                                    </div>
                                                    <div v-if="mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == -1"
                                                        class="flex items-center gap-x-3">
                                                        <div
                                                            class="flex-none rounded-full bg-green-400/10 p-1 text-green-400">
                                                            <div class="size-2 rounded-full bg-current" />
                                                        </div>
                                                        <h1 class="flex gap-x-3 text-md">
                                                            <span class="font-semibold ">{{ $t('Mobile App Status') }}:</span>
                                                            <Badge backgroundColor="bg-blue-100"
                                                                textColor="text-blue-700" :text="hasAppCapability('contacts') ? $t('Contact Only') : $t('Inactive')"
                                                                ringColor="ring-blue-400/20"
                                                                class="px-2 py-1 text-xs font-semibold" />
                                                        </h1>
                                                    </div>
                                                    <div v-if="!mobileAppOptions?.mobile_app"
                                                        class="flex items-center gap-x-3">
                                                        <div
                                                            class="flex-none rounded-full bg-gray-400/10 p-1 text-gray-400">
                                                            <div class="size-2 rounded-full bg-current" />
                                                        </div>
                                                        <h1 class="flex gap-x-3 text-md">
                                                            <span class="font-semibold ">{{ $t('Mobile App Status') }}:</span>
                                                            <Badge backgroundColor="bg-gray-100"
                                                                textColor="text-gray-700" :text="$t('Not Enabled')"
                                                                ringColor="ring-gray-400/20"
                                                                class="px-2 py-1 text-xs font-semibold" />
                                                        </h1>
                                                    </div>
                                                </StaticElement>

                                                <StaticElement name="mobile_app_ringotel_state"
                                                    :conditions="[() => hasAppCapability('presence') && mobileAppOptions?.mobile_app?.status == 1]">
                                                    <div class="mt-4 space-y-4 rounded-md border border-gray-200 bg-gray-50 p-4">
                                                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                                            <div>
                                                                <div class="flex items-center gap-x-3">
                                                                    <span class="font-semibold">{{ $t('User Status') }}:</span>
                                                                    <div class="relative inline-flex items-center gap-2">
                                                                        <button type="button"
                                                                            :disabled="!canChangeMobileAppState"
                                                                            :class="[
                                                                                'inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs font-semibold shadow-sm ring-1 ring-inset transition',
                                                                                mobileAppStateButtonClass,
                                                                                canChangeMobileAppState ? 'cursor-pointer' : 'cursor-default opacity-80'
                                                                            ]"
                                                                            @click.stop="toggleMobileAppStateMenu">
                                                                            <span>{{ ringotelUser?.state_label ?? $t('Unavailable') }}</span>
                                                                            <ChevronDownIcon v-if="canChangeMobileAppState"
                                                                                class="h-3 w-3" aria-hidden="true" />
                                                                        </button>
                                                                        <Spinner :show="isMobileAppLoading.state" />
                                                                        <div v-if="showMobileAppStateMenu && canChangeMobileAppState"
                                                                            class="fixed inset-0 z-10"
                                                                            @click="showMobileAppStateMenu = false">
                                                                        </div>
                                                                        <div v-if="showMobileAppStateMenu && canChangeMobileAppState"
                                                                            class="absolute left-0 top-full z-20 mt-2 w-48 rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5"
                                                                            @click.stop>
                                                                            <button type="button"
                                                                                class="block w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"
                                                                                :class="{ 'font-semibold text-gray-900': isMobileAppAvailableState(ringotelUser) }"
                                                                                @click="handleRingotelStateOptionClick(false)">
                                                                                {{ $t('Available') }}
                                                                            </button>
                                                                            <button type="button"
                                                                                class="block w-full px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"
                                                                                :class="{ 'font-semibold text-gray-900': isMobileAppDndState(ringotelUser) }"
                                                                                @click="handleRingotelStateOptionClick(true)">
                                                                                {{ $t('Do Not Disturb') }}
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <p class="mt-1 text-xs text-gray-500">
                                                                    {{ $t('Mobile App state controls whether DND should be toggled on or off.') }}
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </StaticElement>

                                                <ButtonElement name="enable_mobile_app" :button-label="$t('Enable')"
                                                    :label="$t('Enable Mobile App for Extension')"
                                                    :loading="isMobileAppLoading.submit"
                                                    @click="handleMobileAppEnableButtonClick"
                                                    :description="$t('Allow this extension to sign in and use the mobile app.')"
                                                    :conditions="[() => !mobileAppOptions?.mobile_app && mobileAppOptions && !creatingInitiated]" />

                                                <GroupElement name="container2"
                                                    :conditions="[() => !mobileAppOptions?.mobile_app && mobileAppOptions]" />

                                                <ButtonElement name="enable_mobile_app_contact"
                                                    :button-label="$t('Add Contact')"
                                                    :label="$t('OR Step 1: Add to Address Book (BLF)')" :secondary="true"
                                                    @click="handleMobileAppContactButtonClick"
                                                    :description="$t('Create a new contact entry for this extension in the company address book.')"
                                                    :conditions="[() => hasAppCapability('contacts') && !mobileAppOptions?.mobile_app && mobileAppOptions && !creatingInitiated]" />


                                                <SelectElement name="mobile_app_connection"
                                                    :items="mobileAppOptions?.connections" :search="true"
                                                    :native="false" :label="$t('Select connection')" label-prop="name"
                                                    value-prop="id" input-type="search" autocomplete="off"
                                                    :strict="false" :columns="{
                                                        sm: {
                                                            wrapper: 6,
                                                        },
                                                    }"
                                                    :conditions="[() => hasAppCapability('connections') && creatingInitiated]" />

                                                <StaticElement name="mobile_app_credentials"
                                                    :conditions="[() => !!mobileApp]">
                                                    <div v-if="mobileApp && mobileApp.user"
                                                        class="flex bg-white p-6 rounded-lg shadow-md ">

                                                        <div class="grow">
                                                            <h3 class="text-lg font-semibold mb-4">{{ $t('Mobile App Details') }}
                                                            </h3>
                                                            <ul class="mb-4 space-y-1 text-sm">
                                                                <li
                                                                    class="flex flex-col sm:flex-row sm:items-center mt-1 gap-1 text-sm ">
                                                                    <strong>{{ $t('Username') }}:</strong> {{
                                                                        mobileApp.user.username }}
                                                                    <button type="button"
                                                                        @click="handleCopyToClipboard(mobileApp.user.username)">
                                                                        <ClipboardDocumentIcon
                                                                            class="h-5 w-5 text-blue-500 hover:text-blue-900 cursor-pointer" />
                                                                    </button>
                                                                </li>

                                                                <li
                                                                    class="flex flex-col sm:flex-row sm:items-center mt-1 gap-1 text-sm ">
                                                                    <strong>{{ $t('Domain') }}:</strong> {{ mobileApp.user.domain }}
                                                                    <button type="button"
                                                                        @click="handleCopyToClipboard(mobileApp.user.domain)">
                                                                        <ClipboardDocumentIcon
                                                                            class="h-5 w-5 text-blue-500 hover:text-blue-900 cursor-pointer" />
                                                                    </button>
                                                                </li>

                                                                <li
                                                                    class="flex flex-col sm:flex-row sm:items-center mt-1 gap-1 text-sm ">
                                                                    <strong>{{ $t('Password') }}:</strong>
                                                                    <span v-if="mobileApp.user.password"
                                                                        class="font-mono">{{
                                                                            mobileApp.user.password }}</span>
                                                                    <button v-if="mobileApp.user.password" type="button"
                                                                        @click="handleCopyToClipboard(mobileApp.user.password)">
                                                                        <ClipboardDocumentIcon
                                                                            class="h-5 w-5 text-blue-500 hover:text-blue-900 cursor-pointer" />
                                                                    </button>
                                                                    <a v-if="mobileApp.user.password_url"
                                                                        :href="mobileApp.user.password_url"
                                                                        target="_blank">{{ $t('Click here to get password') }}</a>
                                                                    <span
                                                                        v-if="!mobileApp.user.password && !mobileApp.user.password_url"
                                                                        class="font-mono">**********</span>
                                                                </li>

                                                            </ul>
                                                        </div>

                                                        <div v-if="mobileApp.qrcode" class="">
                                                            <h4 class="text-md font-semibold mb-2">{{ $t('QR Code') }}</h4>
                                                            <img :src="`data:image/png;base64,${mobileApp.qrcode}`"
                                                                :alt="$t('QR Code')" class="w-30 h-30 border rounded" />
                                                            <!-- <p class="text-xs text-gray-400 mt-1">Scan this code in the
                                                                mobile app to sign in.</p> -->
                                                        </div>
                                                    </div>

                                                </StaticElement>

                                                <ButtonElement name="submit_enabling_mobile_app" :button-label="$t('Submit')"
                                                    @click="handleMobileAppSubmitButtonClick"
                                                    :loading="isMobileAppLoading.submit"
                                                    :conditions="[() => !mobileAppOptions?.mobile_app && mobileAppOptions && creatingInitiated]" />

                                                <ButtonElement name="reset_mobile_app_password"
                                                    :button-label="$t('Reset Credentials')" :label="$t('Reset Mobile App Login')"
                                                    :loading="isMobileAppLoading.reset"
                                                    @click="handleMobileAppResetButtonClick"
                                                    :description="$t('Generate new credentials for this mobile app user.')"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == 1]" />

                                                <GroupElement name="container3"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == 1]" />

                                                <ButtonElement name="deactivate_mobile_app" :button-label="$t('Deactivate')"
                                                    :label="$t('Suspend Mobile App Access')"
                                                    :loading="isMobileAppLoading.deactivate"
                                                    @click="handleMobileAppDeactivateButtonClick"
                                                    :description="$t('Disable mobile app access for this extension.')"
                                                    :secondary="true"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == 1]" />


                                                <ButtonElement name="activate_mobile_app" :button-label="$t('Activate')"
                                                    :label="$t('Activate Mobile App')" :loading="isMobileAppLoading.activate"
                                                    @click="handleMobileAppActivateButtonClick"
                                                    :description="$t('Allow this extension to sign in and use the mobile app.')"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == -1]" />

                                                <GroupElement name="container4"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app && mobileAppOptions?.mobile_app?.status == -1]" />

                                                <ButtonElement name="remove_mobile_app" :button-label="$t('Remove')"
                                                    :label="$t('Remove Mobile App')" @click="handleMobileAppRemoveButtonClick"
                                                    :loading="isMobileAppLoading.remove"
                                                    :description="$t('Permanently delete the mobile app association for this extension.')"
                                                    :danger="true"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app]" />

                                                <GroupElement name="container5"
                                                    :conditions="[() => !!mobileAppOptions?.mobile_app]" />

                                                <StaticElement name="mobile_app_devices"
                                                    :conditions="[() => hasAppCapability('devices') && mobileAppOptions?.mobile_app?.status == 1]">
                                                    <div class="mt-5">
                                                        <h3 class="text-sm font-semibold text-gray-900">{{ $t('Mobile App Devices') }}</h3>
                                                        <div v-if="ringotelUser?.devices?.length"
                                                            class="mt-3 overflow-hidden rounded-md border border-gray-200">
                                                            <table class="min-w-full divide-y divide-gray-200">
                                                                <thead class="bg-gray-50">
                                                                    <tr>
                                                                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700">{{ $t('Device') }}</th>
                                                                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-700">{{ $t('Last Seen') }}</th>
                                                                        <th class="px-3 py-2 text-right text-xs font-semibold text-gray-700"></th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody class="divide-y divide-gray-200 bg-white">
                                                                    <tr v-for="device in ringotelUser.devices" :key="device.id || device.name">
                                                                        <td class="px-3 py-2 text-sm text-gray-700">
                                                                            <div class="font-medium text-gray-900">{{ device.name }}</div>
                                                                            <div v-if="device.id" class="text-xs text-gray-500">{{ device.id }}</div>
                                                                        </td>
                                                                        <td class="px-3 py-2 text-sm text-gray-700">{{ formatRingotelTimestamp(device.last_login_ts) }}</td>
                                                                        <td class="px-3 py-2 text-right">
                                                                            <button v-if="canDeleteMobileAppDevice(device)"
                                                                                type="button"
                                                                                :title="$t('Remove device')"
                                                                                :disabled="isMobileAppLoading.device"
                                                                                @click="handleMobileAppDeviceDeleteClick(device)"
                                                                                class="inline-flex h-7 w-7 items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 hover:text-rose-600 disabled:cursor-not-allowed disabled:text-gray-300">
                                                                                <XMarkIcon class="h-4 w-4" aria-hidden="true" />
                                                                            </button>
                                                                        </td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                        <div v-else class="mt-3 rounded-md border border-gray-200 bg-gray-50 px-3 py-3 text-sm text-gray-500">
                                                            {{ $t('No mobile app devices found.') }}
                                                        </div>
                                                    </div>
                                                </StaticElement>


                                                <StaticElement name="mobile_app_loading">
                                                    <div v-if="isMobileAppOptionsLoading"
                                                        class="text-center my-5 text-sm text-gray-500">
                                                        <div class="animate-pulse flex space-x-4">
                                                            <div class="flex-1 space-y-6 py-1">
                                                                <div class="h-2 bg-slate-200 rounded"></div>
                                                                <div class="h-2 bg-slate-200 rounded"></div>
                                                                <div class="h-2 bg-slate-200 rounded"></div>
                                                                <div class="h-2 bg-slate-200 rounded"></div>

                                                            </div>
                                                        </div>
                                                    </div>
                                                </StaticElement>

                                                <StaticElement name="mobile_app_error">
                                                    <div v-if="mobileAppError"
                                                        class="border-l-4 border-yellow-400 bg-yellow-50 p-4">
                                                        <div class="flex">
                                                            <div class="shrink-0">
                                                                <ExclamationTriangleIcon class="size-5 text-yellow-400"
                                                                    aria-hidden="true" />
                                                            </div>
                                                            <div class="ml-3">
                                                                <p class="text-sm text-yellow-700">
                                                                    {{ mobileAppError }}
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </StaticElement>

                                                <GroupElement name="container_mobile_app" />

                                                <ButtonElement name="submit_mobile_app" :button-label="$t('Save')"
                                                    :conditions="[() => hasAppCapability('connections')]"
                                                    :submits="true" align="right" />


                                                <!-- SIP Credentials -->

                                                <StaticElement name="sip_credentials_title" tag="h4"
                                                    :content="$t('Show SIP Credentials')" description="" />

                                                <ButtonElement name="show_sip_credentials" :button-label="$t('Show')"
                                                    :conditions="[() => { return !sip_credentials }]"
                                                    @click="handleSipCredentialsButtonClick" :label="$t('SIP Credentials')"
                                                    :loading="isSipCredentialsLoading" />

                                                <StaticElement name="sip_credentials"
                                                    :conditions="[() => { return !!sip_credentials }]">
                                                    <div class="space-y-8 sm:space-y-6">
                                                        <div>
                                                            <dt
                                                                class="text-sm font-medium text-gray-500 sm:w-40 sm:shrink-0">
                                                                {{ $t('Domain') }}</dt>
                                                            <dd
                                                                class="flex flex-row items-center mt-1 gap-2 text-sm text-gray-900 sm:col-span-2">
                                                                {{ sip_credentials?.context }}

                                                                <div
                                                                    @click="handleCopyToClipboard(sip_credentials?.context)">
                                                                    <ClipboardDocumentIcon
                                                                        class="h-5 w-5 text-gray-500 hover:text-gray-900 cursor-pointer" />
                                                                </div>

                                                            </dd>
                                                        </div>
                                                        <div>
                                                            <dt
                                                                class="text-sm font-medium text-gray-500 sm:w-40 sm:shrink-0">
                                                                {{ $t('Username') }}</dt>
                                                            <dd
                                                                class="flex flex-row items-center mt-1 gap-2 text-sm text-gray-900 sm:col-span-2">
                                                                {{ sip_credentials?.extension }}

                                                                <div
                                                                    @click="handleCopyToClipboard(sip_credentials?.extension)">
                                                                    <ClipboardDocumentIcon
                                                                        class="h-5 w-5 text-gray-500 hover:text-gray-900 cursor-pointer" />
                                                                </div>

                                                            </dd>
                                                        </div>
                                                        <div>
                                                            <dt
                                                                class="text-sm font-medium text-gray-500 sm:w-40 sm:shrink-0">
                                                                {{ $t('Password') }}</dt>
                                                            <dd
                                                                class="flex flex-row items-center mt-1 gap-2 text-sm text-gray-900 sm:col-span-2">
                                                                {{ sip_credentials?.password }}

                                                                <div
                                                                    @click="handleCopyToClipboard(sip_credentials?.password)">
                                                                    <ClipboardDocumentIcon
                                                                        class="h-5 w-5 text-gray-500 hover:text-gray-900 cursor-pointer" />
                                                                </div>

                                                            </dd>
                                                        </div>

                                                    </div>
                                                </StaticElement>

                                                <ButtonElement name="regenerate_sip_credentials"
                                                    :button-label="$t('Regenerate')"
                                                    :conditions="[() => { return !!sip_credentials }]"
                                                    @click="handleSipCredentialsRegenerateClick" :secondary="true"
                                                    :loading="isSipCredentialsRegenerateLoading" />

                                                <ButtonElement name="edit_sip_password" :button-label="$t('Edit')"
                                                    :conditions="[() => { return !!sip_credentials }]"
                                                    @click="handleSipCredentialsEditClick" :secondary="true" />

                                                <GroupElement name="container_sip_credentials" />

                                                <ButtonElement name="submit_sip_credentials" :button-label="$t('Save')"
                                                    :submits="true" align="right" />

                                                <!-- Advaced settings -->

                                                <StaticElement name="advanced_title" tag="h4"
                                                    :content="$t('Advanced Settings')" description="" />

                                                <ToggleElement name="directory_visible"
                                                    :text="$t('Show in company dial-by-name directory')"
                                                    :description="$t('Controls whether this extension appears in the company’s dial-by-name directory. Hide extensions for devices (door phones, intercoms) or private users (e.g., executives).')"
                                                    true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_directory]" />

                                                <StaticElement name="divider3" tag="hr"
                                                    :conditions="[() => options.permissions.extension_directory]" />

                                                <ToggleElement name="directory_exten_visible"
                                                    :text="$t('Announce extension after name in directory')"
                                                    :description="$t('Controls whether the extension number is played after the user’s name in the directory. Useful for making it easier for callers to reach the extension directly. Disable for privacy or security reasons.')"
                                                    true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_directory]" />

                                                <StaticElement name="divider4" tag="hr"
                                                    :conditions="[() => options.permissions.extension_directory]" />

                                                <ToggleElement name="call_screen_enabled" :text="$t('Enable call screening')"
                                                    :description="$t('You can use Call Screen to find out who’s calling and why before you pick up a call.')"
                                                    true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_call_screen]" />

                                                <StaticElement name="divider16" tag="hr"
                                                    :conditions="[() => options.permissions.extension_call_screen]" />

                                                <TextElement name="max_registrations" input-type="number"
                                                    autocomplete="off" :label="$t('Maximum registrations')"
                                                    :description="$t('Enter the maximum registration allowed for this user')"
                                                    :columns="{
                                                        default: {
                                                            wrapper: 6,
                                                        },
                                                        sm: {
                                                            container: 6,
                                                            wrapper: 4,
                                                        },
                                                    }"
                                                    :conditions="[() => options.permissions.extension_max_registrations]" />

                                                <TextElement name="limit_max" input-type="number"
                                                    autocomplete="off" :label="$t('Max number of outbound calls')"
                                                    :description="$t('Enter the max number of outgoing calls for this user.')"
                                                    :columns="{
                                                        default: {
                                                            wrapper: 6,
                                                        },
                                                        sm: {
                                                            container: 6,
                                                            wrapper: 4,
                                                        },
                                                    }" :conditions="[() => options.permissions.extension_limit]" />

                                                <TextElement name="limit_destination"
                                                    :label="$t('Hangup Cause when limit is reached')" :columns="{
                                                        sm: {
                                                            container: 6,
                                                        }
                                                    }"
                                                    :description="$t('Enter the destination to send the calls when the max number of outgoing calls has been reached.')"
                                                    :conditions="[() => options.permissions.extension_limit]" />

                                                <TextElement name="toll_allow" :label="$t('Toll Allow')" :columns="{
                                                    sm: {
                                                        container: 6,
                                                    }
                                                }" :description="$t('Examples: domestic,international,local')"
                                                    :conditions="[() => options.permissions.extension_toll]" />

                                                <TextElement name="call_group" :label="$t('Call Group')"
                                                    :description="$t('A user in a call group can perform a call pickup (or an intercept) of a ringing phone belonging to another user who is also in the call group.')"
                                                    :columns="{
                                                        sm: {
                                                            wrapper: 6,
                                                        },
                                                    }"
                                                    :conditions="[() => options.permissions.extension_call_group]" />


                                                <SelectElement name="hold_music" :items="options.music_on_hold_options"
                                                    :groups="true" default="" :search="true" :native="false"
                                                    :label="$t('Select custom Music On Hold')" input-type="search"
                                                    autocomplete="off" :strict="false" :columns="{
                                                        sm: {
                                                            wrapper: 6,
                                                        },
                                                    }"
                                                    :conditions="[() => options.permissions.extension_hold_music]" />

                                                <TextElement name="auth_acl" :label="$t('Auth ACL')" :columns="{
                                                    sm: {
                                                        container: 6,
                                                    }
                                                }" />

                                                <TextElement name="cidr" :label="$t('CIDR')" :columns="{
                                                    sm: {
                                                        container: 6,
                                                    }
                                                }" :conditions="[() => options.permissions.extension_cidr]" />


                                                <SelectElement name="sip_force_contact" :items="[
                                                    {
                                                        value: 'NDLB-connectile-dysfunction',
                                                        label: $t('Rewrite Contact IP and Port'),
                                                    },
                                                    {
                                                        value: 'NDLB-connectile-dysfunction-2.0',
                                                        label: $t('Rewrite Contact IP and Port 2.0'),
                                                    },
                                                    {
                                                        value: 'NDLB-tls-connectile-dysfunction',
                                                        label: $t('Rewrite TLS Contact Port'),
                                                    },
                                                ]" :search="true" :native="false" :label="$t('SIP Force Contact')"
                                                    input-type="search" autocomplete="off"
                                                    :columns="{ sm: { container: 6 }, }" />

                                                <TextElement name="sip_force_expires" :label="$t('SIP Force Expires')"
                                                    :columns="{
                                                        sm: {
                                                            container: 6,
                                                        },
                                                    }" />
                                                <SelectElement name="sip_bypass_media" :items="[
                                                    {
                                                        value: 'bypass-media',
                                                        label: $t('Bypass Media'),
                                                    },
                                                    {
                                                        value: 'bypass-media-after-bridge',
                                                        label: $t('Bypass Media After Bridge'),
                                                    },
                                                    {
                                                        value: 'proxy-media',
                                                        label: $t('Proxy Media'),
                                                    },
                                                ]" :search="true" :native="false" :label="$t('SIP Bypass Media ')"
                                                    input-type="search" autocomplete="off"
                                                    :columns="{ sm: { wrapper: 6, }, }" />

                                                <TextElement name="mwi_account" :label="$t('Monitor MWI Account')"
                                                    :description="$t('MWI Account with user@domain of the voicemail to monitor.')" />

                                                <TextElement name="absolute_codec_string" :label="$t('Absolute Codec String')"
                                                    :description="$t('Absolute Codec String for the extension')"
                                                    :conditions="[() => options.permissions.extension_absolute_codec_string]" />

                                                <TextElement name="dial_string" :label="$t('Dial String')"
                                                    :conditions="[() => options.permissions.extension_dial_string]" />

                                                <ToggleElement name="force_ping" :text="$t('Force ping')"
                                                    :description="$t('Use OPTIONS to detect if extension is reachable')"
                                                    true-value="true" false-value="false"
                                                    :conditions="[() => options.permissions.extension_force_ping]" />

                                                <TextElement name="user_context" :label="$t('Context')" :columns="{
                                                    sm: {
                                                        container: 6,
                                                    },
                                                }" :conditions="[() => options.permissions.extension_user_context]" />

                                                <TextElement name="accountcode" :label="$t('Account Code')" :columns="{
                                                    sm: {
                                                        container: 6,
                                                    },
                                                }" :conditions="[() => options.permissions.extension_accountcode]" />

                                                <ToggleElement name="exclude_from_ringotel_stale_users"
                                                    :conditions="[() => mobileAppOptions ? hasAppCapability('stale_report') && !!mobileAppOptions.mobile_app : options.item.mobile_app?.provider === 'ringotel']"
                                                    :text="$t('Exclude this user from the App Stale Users report')"
                                                    :description="$t('If enabled, this user will not appear in the App Stale Users report, preventing them from being flagged as inactive.')" />


                                                <GroupElement name="container_advanced" />

                                                <ButtonElement name="submit_advanced" :button-label="$t('Save')"
                                                    :submits="true" align="right" />



                                                <NewGreetingForm :header="$t('New Voicemail Greeting')"
                                                    :show="showNewGreetingModal" @close="showNewGreetingModal = false"
                                                    :voices="options.voices" :speeds="options.speeds"
                                                    :default_voice="options.default_voice"
                                                    :phone_call_instructions="options.phone_call_instructions"
                                                    :sample_message="options.sample_message"
                                                    :routes="getRoutesForGreetingForm"
                                                    @error="emitErrorToParentFromChild"
                                                    @success="emitSuccessToParentFromChild"
                                                    @saved="handleNewGreetingAdded" />

                                                <NewGreetingForm :header="$t('New Recorded Name')"
                                                    :show="showNewNameGreetingModal"
                                                    @close="showNewNameGreetingModal = false" :voices="options.voices"
                                                    :speeds="options.speeds" :default_voice="options.default_voice"
                                                    :phone_call_instructions="options.phone_call_instructions_for_name"
                                                    :sample_message="options.sample_message"
                                                    :routes="getRoutesForNameForm" @error="emitErrorToParentFromChild"
                                                    @success="emitSuccessToParentFromChild"
                                                    @saved="handleNewNameAdded" />
                                            </FormElements>
                                        </div>
                                    </div>
                                </template>
                            </Vueform>
                        </DialogPanel>

                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>

    <CreateExtensionDeviceForm :show="showDeviceCreateModal" :extension="options.item" :options="deviceItemOptions"
        :loading="isModalLoading" :header="$t('Create New Device')" @close="showDeviceCreateModal = false"
        @error="emitErrorToParentFromChild" @success="emitSuccessToParentFromChild" @refresh-data="getDevices" />

    <UpdateExtensionDeviceForm :show="showDeviceUpdateModal" :options="deviceItemOptions" :loading="isModalLoading"
        :header="$t('Update Device Settings')" @close="showDeviceUpdateModal = false" @error="emitErrorToParentFromChild"
        @success="emitSuccessToParentFromChild" @refresh-data="getDevices" />

    <AssignExtensionDeviceForm :show="showDeviceAssignModal" :extension="options.item" :devices="options.all_devices"
        :options="deviceItemOptions" :loading="isModalLoading" :header="$t('Assign Existing Device')"
        @close="showDeviceAssignModal = false" @error="emitErrorToParentFromChild"
        @success="emitSuccessToParentFromChild" @refresh-data="getDevices" />

    <ConfirmationModal :show="showDeleteConfirmationModal" @close="showDeleteConfirmationModal = false"
        @confirm="confirmGreetingDeleteAction" :header="$t('Confirm Deletion')"
        :text="$t('This action will permanently delete this greeting. Are you sure you want to proceed?')"
        :confirm-button-label="$t('Delete')" :cancel-button-label="$t('Cancel')" />

    <ConfirmationModal :show="showUnassignConfirmationModal" @close="showUnassignConfirmationModal = false"
        @confirm="confirmUnassignAction" :header="$t('Confirm Unassigning Device')" :loading="isUnassignDeviceLoading"
        :text="$t('This action will unassign this device and keep it in your inventory. Are you sure you want to proceed?')"
        :confirm-button-label="$t('Unassign')" :cancel-button-label="$t('Cancel')" />

    <ConfirmationModal :show="showDeleteNameConfirmationModal" @close="showDeleteNameConfirmationModal = false"
        @confirm="confirmDeleteNameAction" :header="$t('Confirm Deletion')"
        :text="$t('This action will permanently delete this greeting. Are you sure you want to proceed?')"
        :confirm-button-label="$t('Delete')" :cancel-button-label="$t('Cancel')" />

    <UpdateSipPasswordModal :show="showUpdatePasswordModal" :sip_credentials="sip_credentials"
        :extension_uuid="options?.item?.extension_uuid" :route="options?.routes?.update_password_route"
        @close="showUpdatePasswordModal = false" @error="emitErrorToParentFromChild"
        @success="emitSuccessToParentFromChild" @refresh-data="handleSipCredentialsButtonClick" />

    <CompanyCallerIdModal v-if="companyCallerId" :show="showCompanyCallerIdModal" :defaults="companyCallerId"
        :phone-numbers="(options.phone_numbers ?? []).filter(item => item.value)"
        @close="showCompanyCallerIdModal = false" @saved="companyCallerId = $event"
        @success="emitSuccessToParentFromChild" />

</template>

<script setup>
import { ref, computed, watch, reactive, onBeforeUnmount } from "vue";
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue'
import { XMarkIcon } from "@heroicons/vue/24/solid";
import { ChevronDownIcon, PlusIcon, TrashIcon, PencilSquareIcon } from '@heroicons/vue/20/solid'
import { PlayCircleIcon, CloudArrowDownIcon, PauseCircleIcon } from '@heroicons/vue/24/solid';
import Spinner from "@generalComponents/Spinner.vue";
import NewGreetingForm from './NewGreetingForm.vue';
import ConfirmationModal from "../modal/ConfirmationModal.vue";
import UpdateExtensionDeviceForm from "../forms/UpdateExtensionDeviceForm.vue";
import CreateExtensionDeviceForm from "../forms/CreateExtensionDeviceForm.vue";
import AssignExtensionDeviceForm from "../forms/AssignExtensionDeviceForm.vue";
import UpdateSipPasswordModal from "../modal/UpdateSipPasswordModal.vue";
import Badge from "@generalComponents/Badge.vue";
import AssignedDevices from "../AssignedDevices.vue";
import CompanyCallerId from '../CompanyCallerId.vue';
import CompanyCallerIdModal from '../modal/CompanyCallerIdModal.vue';
import { ClipboardDocumentIcon } from "@heroicons/vue/24/outline";
import { ExclamationTriangleIcon } from '@heroicons/vue/20/solid'
import { trans } from '@i18n';


const emit = defineEmits(['close', 'error', 'success', 'refresh-data'])

const props = defineProps({
    show: Boolean,
    options: Object,
    header: String,
    loading: Boolean,
});

const voicemailFileOptions = [
    { value: 'attach', label: trans('Attach recording') },
    { value: 'link', label: trans('Send download link') },
    { value: '', label: trans('Do not include recording') },
]

const handleVoicemailFileChange = (newValue, oldValue, el$) => {
    if (newValue === 'link') {
        el$.form$.el$('voicemail_local_after_email')?.update('true')
    }
}

const isAutoDeleteDisabled = [
    (form$) => form$.el$('voicemail_file')?.value === 'link',
]

const copied = ref({ uuid: false })

async function copy(value, key) {
    try {
        if (navigator?.clipboard?.writeText) {
            await navigator.clipboard.writeText(value ?? '')
        } else {
            const ta = document.createElement('textarea')
            ta.value = value ?? ''
            ta.style.position = 'fixed'
            ta.style.opacity = '0'
            document.body.appendChild(ta)
            ta.select()
            document.execCommand('copy')
            document.body.removeChild(ta)
        }
        copied.value[key] = true
        setTimeout(() => (copied.value[key] = false), 800)
    } catch (e) {
        console.error('Failed to copy:', e)
    }
}

const form$ = ref(null)
const companyCallerId = ref(props.options?.company_caller_id)
watch(() => props.options?.company_caller_id, value => { companyCallerId.value = value })
const showCompanyCallerIdModal = ref(false)
// Only explain the company caller ID while a company option (an empty value) is selected.
const showCompanyCallerId = (type) => Boolean(companyCallerId.value
    && !form$.value?.el$(`${type}_caller_id_number`)?.value)
// An empty name falls back to the company name whenever company caller ID is active.
const companyNamePlaceholder = (type) => {
    const defaults = companyCallerId.value
    const name = defaults?.values?.[`${type}_caller_id_name`]
    const active = defaults?.status === 'ready' || (defaults?.status === 'shared' && defaults.enabled)
    return active && name ? trans('Company name: :name', { name }) : ''
}
const showResetConfirmationModal = ref(false);
const isDevicesLoading = ref(false)
const isMobileAppOptionsLoading = ref(false)
const mobileAppError = ref(false)
const isSipCredentialsLoading = ref(false)
const isSipCredentialsRegenerateLoading = ref(false)
const isUnassignDeviceLoading = ref(false)
const showDeleteConfirmationModal = ref(false)
const showUnassignConfirmationModal = ref(false)
const showDeleteNameConfirmationModal = ref(false)
const showDeviceUpdateModal = ref(false)
const showDeviceCreateModal = ref(false)
const showDeviceAssignModal = ref(false)
const showUpdatePasswordModal = ref(false)
const devices = ref([])
const sip_credentials = ref(null)
const mobileApp = ref(null)
const mobileAppOptions = ref(null)
const showApiTokenModal = ref(false)
const isDownloading = ref(false);
const isNameAudioPlaying = ref(false);
const isNameDownloading = ref(false);
const currentNameAudio = ref(null);
const showNewGreetingModal = ref(false);
const showNewNameGreetingModal = ref(false);
const isModalLoading = ref(false);
const deviceItemOptions = ref(null)
const confirmUnassignAction = ref(null)
const creatingInitiated = ref(false)
const isMobileAppLoading = reactive({
    submit: false,
    reset: false,
    activate: false,
    deactivate: false,
    remove: false,
    state: false,
    device: false,
})
const mobileAppContactOnly = ref(false)
const showMobileAppStateMenu = ref(false)
const recordedName = ref(props.options?.recorded_name)
const hasCustomRecordedName = ref(Boolean(props.options?.has_custom_recorded_name))
const availableGreetings = ref(null)
const hasAppCapability = (name) => mobileAppOptions.value?.capabilities?.includes(name) === true
const ringotelUser = computed(() => mobileAppOptions.value?.ringotel_user ?? null)
const canChangeMobileAppState = computed(() => {
    const user = ringotelUser.value

    return !!user
        && Number(user.state) !== 0
        && user.state_label?.toLowerCase() !== 'offline'
        && !isMobileAppLoading.state
})

const ringotelStateBadge = (user) => {
    return {
        green: {
            backgroundColor: 'bg-green-100',
            textColor: 'text-green-700',
            ringColor: 'ring-green-400/20',
        },
        blue: {
            backgroundColor: 'bg-blue-100',
            textColor: 'text-blue-700',
            ringColor: 'ring-blue-400/20',
        },
        yellow: {
            backgroundColor: 'bg-amber-100',
            textColor: 'text-amber-800',
            ringColor: 'ring-amber-400/20',
        },
        red: {
            backgroundColor: 'bg-rose-100',
            textColor: 'text-rose-700',
            ringColor: 'ring-rose-400/20',
        },
        gray: {
            backgroundColor: 'bg-gray-100',
            textColor: 'text-gray-700',
            ringColor: 'ring-gray-400/20',
        },
    }[user?.state_color] ?? {
        backgroundColor: 'bg-gray-100',
        textColor: 'text-gray-700',
        ringColor: 'ring-gray-400/20',
    }
}

const mobileAppStateButtonClass = computed(() => {
    const badge = ringotelStateBadge(ringotelUser.value)

    return [
        badge.backgroundColor,
        badge.textColor,
        badge.ringColor,
        canChangeMobileAppState.value ? 'hover:brightness-95' : '',
    ]
})

const toggleMobileAppStateMenu = () => {
    if (!canChangeMobileAppState.value) {
        return
    }

    showMobileAppStateMenu.value = !showMobileAppStateMenu.value
}

const isMobileAppAvailableState = (user) => {
    return [1, 5].includes(Number(user?.state))
}

const isMobileAppDndState = (user) => {
    return Number(user?.state) === 3 || user?.dnd === true
}

const formatRingotelTimestamp = (timestamp) => {
    if (!timestamp) {
        return trans('Never')
    }

    const normalized = Number(timestamp) > 9999999999 ? Number(timestamp) : Number(timestamp) * 1000

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(normalized))
}

watch(
    () => props.options?.recorded_name,
    (newVal) => {
        recordedName.value = newVal
    },
    { immediate: true }
)

watch(
    () => props.options?.has_custom_recorded_name,
    (newVal) => {
        hasCustomRecordedName.value = Boolean(newVal)
    },
    { immediate: true }
)

watch(
    () => props.show,
    (newVal) => {
        if (newVal) {
            // Modal just opened
            sip_credentials.value = null;
            // Reset any other refs as needed
        }
    }
);

const submitForm = async (FormData, form$) => {
    Object.values(form$.elements$).forEach(clearErrorsRecursive)
    // Using form$.requestData will EXCLUDE conditional elements and it 
    // will submit the form as Content-Type: application/json . 
    const requestData = form$.requestData
    // console.log(requestData);

    if (!form$.el$('recording').value) {
        requestData['user_record'] = null;
    }

    return await form$.$vueform.services.axios.put(props.options.routes.update_route, requestData)
};

const saveExtensionBeforeMobileAppAction = async () => {
    try {
        const response = await submitForm(null, form$.value)
        handleResponse(response, form$.value)
        return response
    } catch (error) {
        if (error?.response && form$.value) {
            handleResponse(error.response, form$.value)
        }
        throw error
    }
}

function clearErrorsRecursive(el$) {
    // clear this element’s errors
    el$.messageBag?.clear()

    // if it has child elements, recurse into each
    if (el$.children$) {
        Object.values(el$.children$).forEach(childEl$ => {
            clearErrorsRecursive(childEl$)
        })
    }
}

const fetchGreetings = async () => {
    const route = props.options?.routes?.get_greetings_route;

    if (!route) {
        availableGreetings.value = [
            { value: '0', label: trans('None') },
            { value: '-1', label: trans('System Default') }
        ];
        return availableGreetings.value;
    }

    try {
        const response = await axios.get(route);
        availableGreetings.value = response.data;
        return response.data;
    } catch (error) {
        console.error("Failed to load greetings async", error);
        availableGreetings.value = [
            { value: '0', label: trans('None') },
            { value: '-1', label: trans('System Default') }
        ];
        return availableGreetings.value;
    }
};

const availableDestinations = computed(() => {
    const membersField = form$.value?.el$('follow_me_destinations');
    const currentMembers = membersField?.value || [];

    const selectedDestinations = currentMembers.map(m => m.destination);

    return props.options.follow_me_destination_options.map(group => ({
        label: group.groupLabel,
        items: group.groupOptions.filter(opt =>
            !selectedDestinations.includes(opt.destination)
        ),
    }));
});

const formatTarget = (name, value) => {
    return { [name]: value?.extension ?? null } // must return an object
}


const addSelectedDestinations = () => {
    // console.log(form$.value.el$('selectedDestinations').value);
    const selectedItems = form$.value.el$('selectedDestinations').value.map(item => {
        return {
            uuid: item.destination ? item.value : null,              // if a destination exists, use the item.value as uuid; otherwise, uuid is null
            destination: item.destination ? item.destination : item.label,  // if item.destination exists, use it; otherwise, use the label
            type: item.type ? item.type : "other",                     // if type exists, use it; else default to "other"
            delay: "0",
            timeout: "30",
            prompt: false,
        }
    });

    const currentMembers = form$.value.el$('follow_me_destinations').value

    form$.value.update({
        follow_me_destinations: [...currentMembers, ...selectedItems]
    })

    form$.value.el$('selectedDestinations').update([]); // clear selection
};

function getDestinationLabel(destination) {
    // console.log(destination);
    // Find the member option based on the extension number.
    const allFollowMeDestinationOptions = props.options?.follow_me_destination_options?.flatMap(group => group.groupOptions);
    const dest = allFollowMeDestinationOptions.find(opt => opt.destination === destination);
    // If found, return the full label; otherwise, return the extension.
    return dest ? dest.label : destination;
};

const handleDeviceEditButtonClick = (itemUuid) => {
    showDeviceUpdateModal.value = true
    getDeviceItemOptions(itemUuid);
}

const getDeviceItemOptions = (itemUuid = null) => {
    const payload = itemUuid ? { 'itemUuid': itemUuid } : {}; // Conditionally add itemUuid to payload
    isModalLoading.value = true
    axios.post(props.options.routes.device_item_options, payload)
        .then((response) => {
            deviceItemOptions.value = response.data;
            // console.log(deviceItemOptions.value);

        }).catch((error) => {
            emit('error', error)
        }).finally(() => {
            isModalLoading.value = false
        })
}


const handleAddDeviceButtonClick = () => {
    showDeviceCreateModal.value = true
    getDeviceItemOptions();
}

const handleAssignDeviceButtonClick = () => {
    showDeviceAssignModal.value = true
    getDeviceItemOptions();
}

const handleUnassignDeviceButtonClick = (uuid) => {
    showUnassignConfirmationModal.value = true;
    confirmUnassignAction.value = () => executeBulkUnassign([uuid]);
};

const executeBulkUnassign = async (items) => {
    isUnassignDeviceLoading.value = true;

    const extension_uuid = props.options.item.extension_uuid;

    try {
        const response = await axios.post(
            props.options.routes.device_bulk_unassign,
            {
                items,              // array of device UUIDs
                extension_uuid      // the extension UUID to unassign
            }
        );
        emit('success', 'success', response.data.messages);
        getDevices();
    } catch (error) {
        emit('error', error);
    } finally {
        // hide both the delete and the confirmation modals
        handleModalClose();
        isUnassignDeviceLoading.value = false;
    }
};

const handleTabSelected = (activeTab, previousTab) => {
    if (activeTab.name == 'devices') {
        getDevices()
    }
    if (activeTab.name == 'mobile_app') {
        mobileAppOptions.value = null
        showMobileAppStateMenu.value = false
        creatingInitiated.value = false
        mobileApp.value = null
        getMobileAppOptions()
    }

}

const getDevices = async () => {
    isDevicesLoading.value = true
    axios.get(props.options.routes.devices)
        .then((response) => {
            devices.value = response.data.data;
            // console.log(devices.value);

        }).catch((error) => {
            emit('error', error)
        }).finally(() => {
            isDevicesLoading.value = false
        });
}

const getMobileAppOptions = async () => {
    isMobileAppOptionsLoading.value = true
    mobileAppError.value = false
    showMobileAppStateMenu.value = false
    return axios.post(props.options.routes.mobile_app_options,
        {
            extension_uuid: props.options.item.extension_uuid,
        }
    )
        .then((response) => {
            mobileAppOptions.value = response.data;
            // console.log(mobileAppOptions.value);
            form$.value.el$('mobile_app_connection')?.update(mobileAppOptions.value.connections?.[0]?.id ?? null)

        }).catch((error) => {
            emit('error', error)
            mobileAppOptions.value = null
            mobileAppError.value = Object.values(error.response?.data?.errors ?? {}).flat()[0] ?? error.response?.data?.message ?? trans('Unable to load mobile app settings.')
        }).finally(() => {
            isMobileAppOptionsLoading.value = false
        });
}

const handleRingotelStateOptionClick = async (dnd) => {
    showMobileAppStateMenu.value = false

    if (!ringotelUser.value) {
        return
    }

    if ((dnd && isMobileAppDndState(ringotelUser.value)) || (!dnd && isMobileAppAvailableState(ringotelUser.value))) {
        return
    }

    isMobileAppLoading.state = true

    try {
        const response = await axios.post(mobileAppOptions.value.routes.set_user_state, {
            mobile_app_user_uuid: mobileAppOptions.value.mobile_app.mobile_app_user_uuid,
            dnd,
        })

        mobileAppOptions.value.ringotel_user = response.data.ringotel_user
        emit('success', 'success', response.data.messages)
        emit('refresh-data')
    } catch (error) {
        emit('error', error)
    } finally {
        isMobileAppLoading.state = false
    }
}

const canDeleteMobileAppDevice = (device) => {
    return device?.source === 'device' && !!device?.id
}

const handleMobileAppDeviceDeleteClick = async (device) => {
    if (!canDeleteMobileAppDevice(device) || isMobileAppLoading.device) {
        return
    }

    isMobileAppLoading.device = true

    try {
        const response = await axios.post(mobileAppOptions.value.routes.delete_device, {
            mobile_app_user_uuid: mobileAppOptions.value.mobile_app.mobile_app_user_uuid,
            termid: device.id,
        })

        mobileAppOptions.value.ringotel_user = response.data.ringotel_user
        emit('success', 'success', response.data.messages)
        emit('refresh-data')
    } catch (error) {
        emit('error', error)
    } finally {
        isMobileAppLoading.device = false
    }
}

const handleMobileAppEnableButtonClick = async () => {
    mobileAppContactOnly.value = false
    if (hasAppCapability('connections')) {
        creatingInitiated.value = true
        return
    }

    await handleMobileAppSubmitButtonClick()
}

const handleMobileAppContactButtonClick = async () => {
    creatingInitiated.value = true
    mobileAppContactOnly.value = true
}

const handleMobileAppSubmitButtonClick = async () => {
    if (isMobileAppLoading.submit || !mobileAppOptions.value || mobileAppOptions.value.mobile_app) return

    const provider = mobileAppOptions.value.provider
    const contactOnly = mobileAppContactOnly.value
    const connection = hasAppCapability('connections') ? form$.value.el$('mobile_app_connection')?.value : null
    form$.value.el$('mobile_app_connection')?.messageBag.clear()
    mobileAppError.value = false
    isMobileAppLoading.submit = true
    try {
        await saveExtensionBeforeMobileAppAction()

        const response = await axios.post(props.options.routes.create_mobile_app, {
            extension_uuid: props.options.item.extension_uuid,
            ...(connection ? { connection } : {}),
            provider,
            status: contactOnly ? -1 : 1,
        })

        if (!contactOnly) {
            mobileApp.value = response.data;
        }

        emit('success', 'success', response.data.messages)
        await getMobileAppOptions()
        creatingInitiated.value = false
        emit('refresh-data')
    } catch (error) {
        const errors = error.response?.data?.errors ?? {}
        if (error.response?.data?.errors && form$.value) handleResponse(error.response, form$.value)
        if (errors.connection) form$.value?.el$('mobile_app_connection')?.messageBag.append(errors.connection[0])
        mobileAppError.value = Object.values(errors).flat()[0] ?? error.response?.data?.message
        emit('error', error)
    } finally {
        isMobileAppLoading.submit = false
    }
}

const handleMobileAppRemoveButtonClick = async () => {
    isMobileAppLoading.remove = true
    try {
        const response = await axios.post(props.options.routes.delete_mobile_app, {
            mobile_app_user_uuid: mobileAppOptions.value.mobile_app.mobile_app_user_uuid,
        })

        emit('success', 'success', response.data.messages);


        getMobileAppOptions()
        emit('refresh-data')
    } catch (error) {
        emit('error', error)
    } finally {
        isMobileAppLoading.remove = false
        mobileApp.value = false
    }
}

const handleMobileAppResetButtonClick = async () => {
    isMobileAppLoading.reset = true
    try {
        await saveExtensionBeforeMobileAppAction()

        const response = await axios.post(props.options.routes.reset_mobile_app, {
            extension_uuid: props.options.item.extension_uuid,
            mobile_app_user_uuid: mobileAppOptions.value.mobile_app.mobile_app_user_uuid,
        })

        mobileApp.value = response.data;
        // console.log(mobileApp.value);

        emit('success', 'success', response.data.messages);

        getMobileAppOptions()
        emit('refresh-data')
    } catch (error) {
        emit('error', error)
    } finally {
        isMobileAppLoading.reset = false
    }
}

const handleMobileAppDeactivateButtonClick = async () => {
    isMobileAppLoading.deactivate = true
    try {
        const response = await axios.post(props.options.routes.deactivate_mobile_app, {
            mobile_app_user_uuid: mobileAppOptions?.value?.mobile_app?.mobile_app_user_uuid,

        })

        emit('success', 'success', response.data.messages);

        getMobileAppOptions()
        emit('refresh-data')

    } catch (error) {
        emit('error', error)
    } finally {
        isMobileAppLoading.deactivate = false
        mobileApp.value = null
    }
}

const handleMobileAppActivateButtonClick = async () => {
    mobileApp.value = null
    isMobileAppLoading.activate = true
    try {
        await saveExtensionBeforeMobileAppAction()

        const response = await axios.post(props.options.routes.activate_mobile_app, {
            extension_uuid: props.options.item.extension_uuid,
            mobile_app_user_uuid: mobileAppOptions.value.mobile_app.mobile_app_user_uuid,
        })

        mobileApp.value = response.data;
        // console.log(mobileApp.value);

        emit('success', 'success', response.data.messages);

        getMobileAppOptions()
        emit('refresh-data')
    } catch (error) {
        emit('error', error)
    } finally {
        isMobileAppLoading.activate = false
    }
}


const handleSipCredentialsButtonClick = async () => {
    sip_credentials.value = null
    isSipCredentialsLoading.value = true
    axios.get(props.options.routes.sip_credentials)
        .then((response) => {
            sip_credentials.value = response.data.data;
            // console.log(sip_credentials.value);

        }).catch((error) => {
            emit('error', error)
        }).finally(() => {
            isSipCredentialsLoading.value = false
        });
}

const handleSipCredentialsRegenerateClick = async () => {
    isSipCredentialsRegenerateLoading.value = true
    axios.post(props.options.routes.regenerate_sip_credentials)
        .then((response) => {
            sip_credentials.value = response.data.data;
            // console.log(sip_credentials.value);

        }).catch((error) => {
            emit('error', error)
        }).finally(() => {
            isSipCredentialsRegenerateLoading.value = false
        });
}

const handleSipCredentialsEditClick = () => {
    showUpdatePasswordModal.value = true
}

const handleCopyToClipboard = (text) => {
    navigator.clipboard.writeText(text).then(() => {
        emit('success', 'success', { message: [trans('Copied to clipboard.')] });
    }).catch((error) => {
        // Handle the error case
        emit('error', { response: { data: { errors: { request: [trans('Failed to copy to clipboard.')] } } } });
    });
}



const emitErrorToParentFromChild = (error) => {
    emit('error', error);
}

const emitSuccessToParentFromChild = (message) => {
    emit('success', 'success', message);
}

const delayOptions = Array.from({ length: 21 }, (_, i) => {
    const seconds = i * 5; // 0, 5, 10, ..., 100
    const rings = Math.round(seconds / 5); // 1 ring = ~5 seconds
    return {
        value: String(seconds),
        label: trans(':count Ring(s) (:seconds s)', { count: rings, seconds })
    };
});

const timeoutOptions = Array.from({ length: 21 }, (_, i) => {
    const seconds = i * 5; // 0, 5, 10, ..., 100
    const rings = Math.round(seconds / 5);
    return {
        value: String(seconds),
        label: trans(':count Ring(s) (:seconds s)', { count: rings, seconds })
    };
});

const handleNewGreetingButtonClick = () => {
    stopGreetingAudio();
    showNewGreetingModal.value = true;
};

const handleNewNameGreetingButtonClick = () => {
    stopRecordedNameAudio();
    showNewNameGreetingModal.value = true;
};

const greetingTranscription = computed(() => {
    const selectedId = form$.value?.data?.greeting_id ?? null;
    if (!selectedId || !availableGreetings.value) return null;

    const selectedItem = availableGreetings.value.find(
        (item) => String(item.value) === String(selectedId)
    );

    return selectedItem?.description || null;
});

// Handler for the greeting-saved event
const handleNewGreetingAdded = async (greeting_id) => {
    stopGreetingAudio();
    await form$.value.el$('greeting_id').updateItems();
    form$.value.update({
        greeting_id: greeting_id,
    });
};


const currentAudio = ref(null);
const isAudioPlaying = ref(false);
const currentAudioGreeting = ref(null);

const playGreeting = () => {
    const greeting = getSelectedGreetingId();
    if (!greeting) return;

    if (currentAudio.value && currentAudioGreeting.value === greeting) {
        if (currentAudio.value.paused) {
            currentAudio.value.play();
            isAudioPlaying.value = true;
        }
        return;
    }

    if (currentAudio.value) {
        currentAudio.value.pause();
        currentAudio.value.currentTime = 0;
        currentAudio.value = null;
    }

    isAudioPlaying.value = false;

    axios.post(props.options.routes.greeting_route, { greeting_id: greeting })
        .then((response) => {
            if (response.data.success) {
                isAudioPlaying.value = true;

                currentAudio.value = new Audio(response.data.file_url);
                currentAudioGreeting.value = greeting;

                currentAudio.value.play().catch(() => {
                    isAudioPlaying.value = false;
                    emit('error', { message: trans('Audio playback failed') });
                });

                currentAudio.value.addEventListener('ended', () => {
                    isAudioPlaying.value = false;
                });
            }
        })
        .catch((error) => {
            emit('error', error);
        });
};

const downloadGreeting = () => {
    isDownloading.value = true;

    const greeting = getSelectedGreetingId();

    if (!greeting) {
        isDownloading.value = false;
        return;
    }

    axios.post(props.options.routes.greeting_route, { greeting_id: greeting })
        .then((response) => {
            if (response.data.success) {
                const downloadUrl = `${response.data.file_url}?download=true`;

                const link = document.createElement('a');
                link.href = downloadUrl;
                link.download = response.data.file_name || 'greeting.wav';

                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }
        })
        .catch((error) => {
            emit('error', error);
        })
        .finally(() => {
            isDownloading.value = false;
        });
};

const pauseGreeting = () => {
    if (currentAudio.value) {
        currentAudio.value.pause();
        isAudioPlaying.value = false;
    }
};

const editGreeting = () => {
    if (form$.value.data.greeting_id) {
        greetingLabel.value = form$.value.data.greeting_id;
        showEditModal.value = true;
    }
};


const deleteGreeting = () => {
    stopGreetingAudio();
    showDeleteConfirmationModal.value = true;
};

const confirmGreetingDeleteAction = async () => {
    const greetingId = getSelectedGreetingId();

    if (!greetingId) {
        showDeleteConfirmationModal.value = false;
        return;
    }

    axios
        .post(props.options.routes.delete_greeting_route, { greeting_id: greetingId })
        .then(async (response) => {
            if (response.data.success) {
                if (availableGreetings.value) {
                    availableGreetings.value = availableGreetings.value.filter(
                        (greeting) => String(greeting.value) !== String(greetingId)
                    );
                }

                await form$.value.el$('greeting_id').clear();
                await form$.value.el$('greeting_id').updateItems();

                form$.value.update({
                    greeting_id: '-1',
                });

                emit('success', 'success', response.data.messages);
            }
        })
        .catch((error) => {
            emit('error', error);
        })
        .finally(() => {
            showDeleteConfirmationModal.value = false;
        });
};


// Handler for the greeting-saved event
const handleNewNameAdded = async () => {
    stopRecordedNameAudio();
    recordedName.value = trans('Custom recording');
    hasCustomRecordedName.value = true;
};

// Methods for recorded name
const playRecordedName = () => {
    if (currentNameAudio.value && currentNameAudio.value.paused) {
        currentNameAudio.value.play();
        isNameAudioPlaying.value = true;
        return;
    }

    axios.post(props.options.routes.recorded_name_route, { voicemail_id: form$.value.data.voicemail_id })
        .then((response) => {
            if (currentNameAudio.value) {
                currentNameAudio.value.pause();
                currentNameAudio.value.currentTime = 0;
            }
            if (response.data.success) {
                isNameAudioPlaying.value = true;

                // Add a cache-busting query parameter to the file URL
                const fileUrlWithCacheBuster = `${response.data.file_url}?t=${new Date().getTime()}`;

                currentNameAudio.value = new Audio(fileUrlWithCacheBuster);
                currentNameAudio.value.play();

                currentNameAudio.value.addEventListener("ended", () => {
                    isNameAudioPlaying.value = false;
                });
            }
        }).catch((error) => {
            emit('error', error);
        });
};

const pauseRecordedName = () => {
    if (currentNameAudio.value) {
        currentNameAudio.value.pause();
        isNameAudioPlaying.value = false;
    }
};

const downloadRecordedName = () => {
    isNameDownloading.value = true;

    axios.post(props.options.routes.recorded_name_route, { voicemail_id: form$.value.data.voicemail_id })
        .then((response) => {
            if (response.data.success) {
                const downloadUrl = `${response.data.file_url}?download=true`;

                const link = document.createElement('a');
                link.href = downloadUrl;
                link.download = response.data.file_name || 'recorded_name.wav';

                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }
        })
        .catch((error) => {
            emit('error', error);
        })
        .finally(() => {
            isNameDownloading.value = false;
        });
};

const deleteRecordedName = () => {
    stopRecordedNameAudio();
    showDeleteNameConfirmationModal.value = true;
};

const confirmDeleteNameAction = () => {
    stopRecordedNameAudio();

    axios
        .post(props.options.routes.delete_recorded_name_route, { voicemail_id: form$.value.data.voicemail_id })
        .then((response) => {
            if (response.data.success) {
                recordedName.value = trans('System Default');
                hasCustomRecordedName.value = false;
                emit('success', 'success', response.data.messages);
            }
        })
        .catch((error) => {
            emit('error', error);
        })
        .finally(() => {
            showDeleteNameConfirmationModal.value = false;
        });
};


// Computed property or method to dynamically set routes based on the form type
const getRoutesForGreetingForm = computed(() => {
    const routes = props.options?.routes ?? {}

    return {
        ...routes,
        text_to_speech_route: routes.text_to_speech_route ?? null,
        upload_greeting_route: routes.upload_greeting_route ?? null,
    }
})

const getRoutesForNameForm = computed(() => {
    const routes = props.options?.routes ?? {}

    return {
        ...routes,
        text_to_speech_route: routes.text_to_speech_route_for_name ?? null,
        upload_greeting_route: routes.upload_greeting_route_for_name ?? null,
    }
})

const getSelectedGreetingId = () => {
    return form$.value?.data?.greeting_id ?? null;
};

const hasPlayableGreeting = (form$) => {
    const val = form$?.el$('greeting_id')?.value ?? null;
    return val !== '0' && val !== '-1' && val !== null;
};

const stopGreetingAudio = () => {
    if (currentAudio.value) {
        currentAudio.value.pause();
        currentAudio.value.currentTime = 0;
        currentAudio.value = null;
    }

    isAudioPlaying.value = false;
    currentAudioGreeting.value = null;
};

const stopRecordedNameAudio = () => {
    if (currentNameAudio.value) {
        currentNameAudio.value.pause();
        currentNameAudio.value.currentTime = 0;
        currentNameAudio.value = null;
    }

    isNameAudioPlaying.value = false;
};

const handleModalClose = () => {
    showResetConfirmationModal.value = false;
    showApiTokenModal.value = false
    showDeleteConfirmationModal.value = false;
    showNewGreetingModal.value = false
    showNewNameGreetingModal.value = false
    showDeleteNameConfirmationModal.value = false;
    showUnassignConfirmationModal.value = false
}

const handleClose = () => {
    stopGreetingAudio();
    stopRecordedNameAudio();
    emit('close');
};

onBeforeUnmount(() => {
    stopGreetingAudio();
    stopRecordedNameAudio();
});

const handleResponse = (response, form$) => {
    // Clear form including nested elements 
    Object.values(form$.elements$).forEach(el$ => {
        clearErrorsRecursive(el$)
    })

    // Display custom errors for elements
    if (response.data.errors) {
        Object.keys(response.data.errors).forEach((elName) => {
            if (form$.el$(elName)) {
                form$.el$(elName).messageBag.append(response.data.errors[elName][0])
            }
        })
    }
}

const handleSuccess = (response, form$) => {
    // console.log(response) // axios response
    // console.log(response.status) // HTTP status code
    // console.log(response.data) // response data

    emit('success', 'success', response.data.messages);
    emit('close');
    emit('refresh-data');
}

const handleError = (error, details, form$) => {
    form$.messageBag.clear() // clear message bag

    switch (details.type) {
        // Error occured while preparing elements (no submit happened)
        case 'prepare':
            console.log(error) // Error object

            form$.messageBag.append(trans('Could not prepare form'))
            break

        // Error occured because response status is outside of 2xx
        case 'submit':
            emit('error', error);
            console.log(error) // AxiosError object
            // console.log(error.response) // axios response
            // console.log(error.response.status) // HTTP status code
            // console.log(error.response.data) // response data

            // console.log(error.response.data.errors)


            break

        // Request cancelled (no response object)
        case 'cancel':
            console.log(error) // Error object

            form$.messageBag.append(trans('Request cancelled'))
            break

        // Some other errors happened (no response object)
        case 'other':
            console.log(error) // Error object

            form$.messageBag.append(trans('Couldn\'t submit form'))
            break
    }
}

</script>

<style>
div[data-lastpass-icon-root] {
    display: none !important
}

div[data-lastpass-root] {
    display: none !important
}
</style>
