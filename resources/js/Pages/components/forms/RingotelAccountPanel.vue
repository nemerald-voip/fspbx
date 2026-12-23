<template>
    <div v-if="loading" class="py-10 text-center text-sm text-gray-500">{{ $t('Loading...') }}</div>

    <CreateRingotelOrgForm v-else-if="mode === 'create' && options" :options="options"
        :url="routes.create_organization" @saved="organizationCreated" @cancel="mode = null"
        @error="emit('error', $event)" />

    <PairRingotelOrganizationForm v-else-if="mode === 'connect' && organizations" :orgs="organizations"
        :selected-account="account.domain_uuid" :errors="errors" :is-submitting="submitting"
        @submit="pairOrganization" @cancel="mode = null" />

    <div v-else-if="app.set_up && options">
        <!-- Stays mounted so unsaved edits survive a look at another section. -->
        <div v-show="section === 'organization'">
            <UpdateRingotelOrgForm :options="options" :url="routes.update_organization" @saved="organizationSaved"
                @remove="confirmRemove = true" @error="emit('error', $event)" />
        </div>

        <RingotelAccountConnections v-if="section === 'connections'" :options="options" @refresh="loadOptions"
            @deleted="connectionDeleted" @notify="(type, messages) => emit('notify', type, messages)"
            @error="emit('error', $event)" />

        <div v-else-if="section === 'users'" class="space-y-4">
            <h4 class="font-bold form-text-h4-mobile md:form-text-h4">{{ $t('Users') }}</h4>
            <p class="text-sm text-gray-900">
                {{ $t('This account has :count Ringotel app user(s).', { count: app.users }) }}
            </p>
            <p class="text-sm text-gray-500">
                {{ $t('Syncing adds Ringotel users that aren’t in FS PBX yet, matched by extension number. Existing app users don’t change.') }}
            </p>
            <div class="flex justify-end">
                <button type="button" :disabled="submitting" @click="syncUsers"
                    class="inline-flex items-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 disabled:cursor-not-allowed disabled:opacity-50">
                    <Spinner :show="submitting" />
                    {{ $t('Sync Users') }}
                </button>
            </div>
        </div>
    </div>

    <div v-else-if="app.set_up" class="space-y-3">
        <h3 class="text-base font-semibold text-gray-900">{{ $t('Unable to load Ringotel') }}</h3>
        <p class="text-sm text-gray-600">{{ loadError || $t('Try loading the organization again.') }}</p>
        <button type="button" class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
            @click="withLoading(loadOptions)">
            {{ $t('Try again') }}
        </button>
    </div>

    <Vueform v-else :endpoint="false" @mounted="form => form.disableValidation()"
        :display-errors="false" @change="(value) => choice = value.mode">
        <StaticElement name="intro" tag="h4" :content="$t('Set up Ringotel for this account')" />
        <RadiogroupElement name="mode" :label="$t('How do you want to set up Ringotel?')" :default="choice"
            :items="[
                { value: 'create', label: $t('Create a new organization') },
                { value: 'connect', label: $t('Connect an existing organization') },
            ]" />
        <StaticElement name="mode_help">
            <p class="text-sm text-gray-500">
                {{ choice === 'connect'
                    ? $t('Link an organization that already exists in your Ringotel account.')
                    : $t('FS PBX creates it in Ringotel using your Ringotel settings. You add a connection next.') }}
            </p>
        </StaticElement>
        <ButtonElement name="continue" :button-label="$t('Continue')" align="right" @click="start" />
    </Vueform>

    <ConfirmationModal :show="confirmRemove" :header="$t('Remove Ringotel')"
        :text="$t('Delete this Ringotel organization, its connections and its :count app user(s)?', { count: app.users })"
        :confirm-button-label="$t('Remove')" :cancel-button-label="$t('Cancel')" :loading="submitting"
        @close="confirmRemove = false" @confirm="removeOrganization" />
</template>

<script setup>
import { onMounted, ref, watch } from 'vue'
import axios from 'axios'
import CreateRingotelOrgForm from './CreateRingotelOrgForm.vue'
import UpdateRingotelOrgForm from './UpdateRingotelOrgForm.vue'
import PairRingotelOrganizationForm from './PairRingotelOrganizationForm.vue'
import RingotelAccountConnections from './RingotelAccountConnections.vue'
import ConfirmationModal from '../modal/ConfirmationModal.vue'
import Spinner from '@generalComponents/Spinner.vue'

// section: the entry picked in the modal's menu. It is empty until Ringotel is set up for the account.
const props = defineProps({ account: Object, app: Object, routes: Object, section: String })
const emit = defineEmits(['notify', 'changed', 'error', 'update:section', 'connection-count'])

const mode = ref(null)
const choice = ref('create')
const options = ref(null)
const organizations = ref(null)
const errors = ref(null)
const loadError = ref(null)
const loading = ref(false)
const submitting = ref(false)
const confirmRemove = ref(false)

const loadOptions = async () => {
    loadError.value = null
    try {
        options.value = (await axios.post(props.routes.item_options, { item_uuid: props.account.domain_uuid })).data
    } catch (error) {
        loadError.value = error.response?.data?.errors?.organization?.[0]
        emit('error', error)
    }
}

const withLoading = async (callback) => {
    loading.value = true
    try {
        await callback()
    } finally {
        loading.value = false
    }
}

onMounted(() => {
    if (props.app.set_up) withLoading(loadOptions)
})

watch(() => options.value?.connections?.length, (count) => emit('connection-count', count ?? null))

// Setup and removal end here: the modal reloads the account, then the watcher below shows the result.
const refreshAccount = (section = null) => {
    mode.value = null
    options.value = null
    loading.value = true
    emit('update:section', section)
    emit('changed')
}

watch(() => props.app.set_up, (setUp) => {
    if (setUp) withLoading(loadOptions)
    else loading.value = false
})

const start = () => withLoading(async () => {
    errors.value = null
    if (choice.value === 'connect') {
        try {
            organizations.value = (await axios.post(props.routes.get_all_orgs, { item_uuid: props.account.domain_uuid })).data
            mode.value = 'connect'
        } catch (error) {
            emit('error', error)
        }
        return
    }
    await loadOptions()
    if (options.value) mode.value = 'create'
})

const request = async (method, url, data, onSuccess) => {
    submitting.value = true
    errors.value = null
    try {
        const response = await axios({ method, url, data })
        emit('notify', 'success', response.data.messages)
        onSuccess?.(response)
    } catch (error) {
        errors.value = error.response?.data?.errors ?? null
        emit('error', error)
    } finally {
        submitting.value = false
    }
}

// A new organization has no connection yet, so continue there.
const organizationCreated = (messages) => {
    emit('notify', 'success', messages)
    refreshAccount('connections')
}

const organizationSaved = (messages) => {
    emit('notify', 'success', messages)
    emit('changed')
}

const connectionDeleted = (id) => {
    options.value.connections = options.value.connections.filter(connection => connection.id !== id)
}

const pairOrganization = (form) => request('post', props.routes.pair_organization, form, () => refreshAccount())

const syncUsers = () => request('post', options.value.routes.sync_users, {
    org_id: options.value.organization.id,
    domain_uuid: props.account.domain_uuid,
}, () => emit('changed'))

const removeOrganization = () => request('post', props.routes.destroy_organization,
    { domain_uuid: props.account.domain_uuid }, () => {
        confirmRemove.value = false
        refreshAccount()
    })
</script>
