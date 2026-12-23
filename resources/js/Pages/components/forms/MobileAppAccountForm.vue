<template>
    <Vueform ref="form$" :endpoint="false" @submit="save" @mounted="form => form.disableValidation()"
        :display-errors="false" :default="defaults">
        <StaticElement name="shared_header" tag="h4" :content="$t('Shared settings for this account')"
            :description="$t('Leave a field on the system default to follow Shared settings.')" />
        <SelectElement name="provider" :label="$t('App for new users')" :items="providerItems" value-prop="value"
            label-prop="label" :native="false" :can-clear="false" :can-deselect="false"
            :description="$t('Existing users keep their app.')" :columns="{ sm: { container: 6 } }" />
        <TextElement name="user_limit" input-type="number" :label="$t('Active app users limit')"
            :placeholder="limitPlaceholder" :floating="false" :columns="{ sm: { container: 6 } }"
            :description="$t(':count active user(s) now.', { count: details.active_users })" />

        <StaticElement name="apps_header" tag="h4" :content="$t('Apps in this account')" />
        <StaticElement name="apps">
            <div v-if="apps.length" class="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-4 py-2 text-left font-semibold text-gray-900">{{ $t('App') }}</th>
                            <th scope="col" class="whitespace-nowrap px-2 py-2 text-left font-semibold text-gray-900">{{ $t('New users') }}</th>
                            <th scope="col" class="whitespace-nowrap px-2 py-2 text-right font-semibold text-gray-900">{{ $t('App users') }}</th>
                            <th scope="col" class="py-2 pl-6 pr-2 text-left font-semibold text-gray-900">{{ $t('Details') }}</th>
                            <th scope="col" class="px-4 py-2"><span class="sr-only">{{ $t('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <tr v-for="app in apps" :key="app.key">
                            <th scope="row" class="whitespace-nowrap px-4 py-2 text-left font-medium text-gray-900">
                                {{ app.label }}
                            </th>
                            <td class="whitespace-nowrap px-2 py-2">
                                <Badge v-if="app.key === newUsersApp" :text="$t('Default')" backgroundColor="bg-indigo-50"
                                    textColor="text-indigo-700" ringColor="ring-indigo-600/20" />
                                <button v-else type="button" :disabled="defaulting || busy" @click="makeDefault(app)"
                                    class="rounded-md bg-white px-2.5 py-1 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50">
                                    {{ $t('Make default') }}
                                </button>
                            </td>
                            <td class="px-2 py-2 text-right text-gray-900">{{ app.users }}</td>
                            <td class="py-2 pl-6 pr-2 text-gray-900">
                                <div v-for="detail in app.details" :key="detail.label" class="whitespace-nowrap">
                                    <span class="text-gray-500">{{ detail.label }}:</span> {{ detail.value }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                <button type="button" @click="emit('open', app.key)"
                                    class="rounded-md bg-white px-2.5 py-1 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                                    {{ $t('Open') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-gray-600">{{ $t('No apps are set up for this account.') }}</p>
            <p v-if="apps.length" class="mt-3 text-sm text-gray-500">
                {{ $t('To move a user to another app, remove the app user from the extension, then enable the app again.') }}
            </p>
        </StaticElement>

        <GroupElement name="button_container" />
        <ButtonElement name="submit" :button-label="$t('Save')" :submits="true" :loading="busy" align="right" />
    </Vueform>
</template>

<script setup>
import { computed, ref } from 'vue'
import axios from 'axios'
import { trans } from '@i18n'
import Badge from '@generalComponents/Badge.vue'
import { clearServerFormErrors, showServerFormErrors } from '../../../composables/serverFormErrors.js'

// apps: the ones the modal lists, set up here or connected.
const props = defineProps({
    details: Object,
    apps: { type: Array, default: () => [] },
    url: String,
    providerUrl: String,
})
const emit = defineEmits(['saved', 'default-saved', 'open', 'error'])
const form$ = ref(null)
const busy = ref(false)
const defaulting = ref(false)

const appLabel = (key) => props.details.apps.find(app => app.key === key)?.label ?? key
const newUsersApp = computed(() => props.details.provider_override ?? props.details.default_provider)

const defaults = {
    provider: props.details.provider_override ?? 'inherit',
    user_limit: props.details.user_limit ?? '',
}

// Apps that are not set up stay visible but cannot be chosen; the current override always stays selectable.
const providerItems = computed(() => [
    { value: 'inherit', label: trans('System default (:app)', { app: appLabel(props.details.default_provider) }) },
    ...props.details.apps.map(app => ({
        value: app.key,
        label: app.set_up ? app.label : trans(':app (set up first)', { app: app.label }),
        disabled: !app.set_up && app.key !== props.details.provider_override,
    })),
])

const limitPlaceholder = computed(() => props.details.default_user_limit === null
    ? trans('System default: no limit')
    : trans('System default: :count', { count: props.details.default_user_limit }))

// Saves only the app for new users, so an unsaved limit stays in the form.
const makeDefault = async (app) => {
    clearServerFormErrors(form$.value)
    defaulting.value = true
    try {
        await axios.put(props.providerUrl, { domain_uuids: [props.details.account.domain_uuid], provider: app.key })
        form$.value?.el$('provider')?.update(app.key)
        emit('default-saved', {
            success: [trans(':app is now the default for new app users in this account.', { app: app.label })],
        })
    } catch (error) {
        if (form$.value) showServerFormErrors(error.response, form$.value)
        emit('error', error)
    } finally {
        defaulting.value = false
    }
}

const save = async () => {
    const form = form$.value
    clearServerFormErrors(form)
    busy.value = true
    const provider = form.data.provider === 'inherit' ? null : form.data.provider
    const limit = form.data.user_limit === '' || form.data.user_limit === null ? null : form.data.user_limit
    try {
        const response = await axios.put(props.url, { provider, user_limit: limit })
        emit('saved', response.data.messages)
    } catch (error) {
        showServerFormErrors(error.response, form)
        emit('error', error)
    } finally {
        busy.value = false
    }
}
</script>
