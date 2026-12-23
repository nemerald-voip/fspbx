<template>
    <AddEditItemModal :show="show" :header="header" customClass="sm:max-w-6xl" :loading="show && !details"
        @close="emit('close')">
        <template #modal-body>
            <div v-if="details">
                <p class="-mt-3 mb-6 text-sm text-gray-500">{{ details.account.domain_name }}</p>
                <div class="lg:grid lg:grid-cols-12 lg:gap-x-5">
                    <!-- One menu for the whole modal: an open app lists its own sections here, so its panel needs no
                         menu of its own. Only apps set up here or connected are listed. -->
                    <nav class="px-2 pb-6 sm:px-6 lg:col-span-3 lg:px-0 lg:pb-0"
                        :aria-label="$t('Account mobile app sections')">
                        <button type="button" :class="tabClass(active === 'overview')"
                            :aria-current="active === 'overview' ? 'page' : undefined" @click="openApp('overview')">
                            {{ $t('Overview') }}
                        </button>
                        <template v-for="group in groups" :key="group.label">
                            <p class="px-4 pb-1 pt-4 text-xs font-semibold text-gray-500">{{ group.label }}</p>
                            <template v-for="item in group.apps" :key="item.key">
                                <button type="button" :class="tabClass(active === item.key && !sectionsOf(item).length)"
                                    :aria-current="active === item.key && !sectionsOf(item).length ? 'page' : undefined"
                                    :aria-expanded="sectionsOf(item).length ? active === item.key : undefined"
                                    @click="openApp(item.key)">
                                    <span :class="['mr-2 h-2 w-2 flex-none rounded-full', dot(item)]" aria-hidden="true" />
                                    <span class="flex-auto">{{ item.label }}</span>
                                    <component :is="active === item.key ? ChevronDownIcon : ChevronRightIcon"
                                        v-if="sectionsOf(item).length" class="h-4 w-4 flex-none text-gray-500"
                                        aria-hidden="true" />
                                </button>
                                <div v-if="active === item.key && sectionsOf(item).length"
                                    class="mb-1 ml-5 border-l border-gray-300 pl-3">
                                    <button v-for="entry in sectionsOf(item)" :key="entry.key" type="button"
                                        :class="tabClass(currentSection === entry.key)"
                                        :aria-current="currentSection === entry.key ? 'page' : undefined"
                                        @click="section = entry.key">
                                        <span class="flex-auto">{{ entry.label }}</span>
                                        <span v-if="Number.isInteger(entry.count)" class="text-xs text-gray-600">
                                            {{ entry.count }}
                                        </span>
                                    </button>
                                </div>
                            </template>
                        </template>
                        <p v-if="hiddenApps" class="px-4 pt-4 text-xs text-gray-500">
                            {{ $t('Other apps appear here once they’re connected on the Apps tab.') }}
                        </p>
                    </nav>

                    <div class="space-y-6 bg-gray-50 px-4 py-6 shadow sm:rounded-md sm:p-6 lg:col-span-9">
                        <MobileAppAccountForm v-if="active === 'overview'" :key="`overview-${version}`" :details="details"
                            :apps="accountApps" :url="accountUrl" :provider-url="routes.accounts_provider"
                            @saved="overviewSaved" @default-saved="defaultSaved" @open="openApp"
                            @error="emit('error', $event)" />

                        <RingotelAccountPanel v-else-if="active === 'ringotel'" :account="details.account"
                            :app="app('ringotel')" :routes="routes" :section="currentSection"
                            @update:section="section = $event" @connection-count="connectionCount = $event"
                            @notify="(type, messages) => emit('notify', type, messages)" @changed="reload"
                            @error="emit('error', $event)" />

                        <FonimoCustomerForm v-else-if="active === 'fonimo'" :key="`fonimo-${version}`"
                            :account="details.account" :routes="routes" :section="currentSection"
                            @update:section="section = $event" @saved="fonimoSaved" @error="emit('error', $event)" />

                        <p v-else class="text-sm text-gray-600">
                            {{ $t('Set up this app from its settings screen.') }}
                        </p>
                    </div>
                </div>
            </div>
        </template>
    </AddEditItemModal>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { trans } from '@i18n'
import { ChevronDownIcon, ChevronRightIcon } from '@heroicons/vue/20/solid'
import AddEditItemModal from './AddEditItemModal.vue'
import MobileAppAccountForm from '../forms/MobileAppAccountForm.vue'
import RingotelAccountPanel from '../forms/RingotelAccountPanel.vue'
import FonimoCustomerForm from '../forms/FonimoCustomerForm.vue'

const props = defineProps({ show: Boolean, account: Object, initialTab: String, routes: Object })
const emit = defineEmits(['close', 'notify', 'changed', 'error'])

const details = ref(null)
const active = ref('overview')
const section = ref(null)
const connectionCount = ref(null)
const version = ref(0)

const accountUrl = computed(() => props.routes.account.replace(':domain', props.account?.domain_uuid ?? ''))
const header = computed(() => details.value?.account.domain_description || details.value?.account.domain_name
    || props.account?.domain_description || props.account?.domain_name || '')
const app = (key) => details.value?.apps.find(item => item.key === key)
const newUsersApp = computed(() => details.value?.provider_override ?? details.value?.default_provider)

// Apps that aren't connected can't be set up, so they stay off this screen.
const visibleApps = computed(() => details.value?.apps.filter(item => item.set_up || item.configured) ?? [])
const accountApps = computed(() => visibleApps.value.filter(item => item.set_up))
const hiddenApps = computed(() => (details.value?.apps.length ?? 0) - visibleApps.value.length)
const groups = computed(() => [
    { label: trans('Set up in this account'), apps: accountApps.value },
    { label: trans('Available to set up'), apps: visibleApps.value.filter(item => !item.set_up) },
].filter(group => group.apps.length))

// An app without sections here is a single entry in the menu.
const appSections = computed(() => ({
    ringotel: [
        { key: 'organization', label: trans('Organization') },
        { key: 'connections', label: trans('Connections'), count: connectionCount.value },
        { key: 'users', label: trans('Users'), count: app('ringotel')?.users },
    ],
    fonimo: [
        { key: 'customer', label: trans('Customer') },
        { key: 'sip', label: trans('SIP connection') },
    ],
}))
const sectionsOf = (item) => (item?.set_up && appSections.value[item.key]) || []
const currentSection = computed(() => {
    const entries = sectionsOf(app(active.value))
    return (entries.find(entry => entry.key === section.value) ?? entries[0])?.key
})

const openApp = (key) => {
    if (active.value === key) return
    active.value = key
    section.value = null
}

const dot = (item) => item.set_up ? 'bg-green-600' : item.key === newUsersApp.value ? 'bg-amber-500' : 'bg-gray-400'
const tabClass = (selected) => ['mb-1 flex w-full items-center rounded-md px-4 py-2 text-left form-text', selected
    ? 'bg-gray-200 text-indigo-700 hover:bg-indigo-100'
    : 'text-gray-700 hover:bg-gray-200 hover:text-gray-900']

// Bumping the version remounts the forms, which discards unsaved edits.
const load = async (remount = true) => {
    try {
        details.value = (await axios.get(accountUrl.value)).data
        if (remount) version.value++
        // A Set up link can name an app that isn't connected yet; show the overview instead.
        if (active.value !== 'overview' && !visibleApps.value.some(item => item.key === active.value)) {
            openApp('overview')
        }
    } catch (error) {
        emit('error', error)
        emit('close')
    }
}

const reload = async () => {
    await load()
    emit('changed')
}

watch(() => [props.show, props.account?.domain_uuid], ([show]) => {
    details.value = null
    if (show && props.account) {
        active.value = props.initialTab || 'overview'
        section.value = null
        connectionCount.value = null
        load()
    }
}, { immediate: true })

const overviewSaved = (messages) => {
    emit('notify', 'success', messages)
    reload()
}

const defaultSaved = async (messages) => {
    emit('notify', 'success', messages)
    await load(false)
    emit('changed')
}

const fonimoSaved = (messages) => {
    emit('notify', 'success', messages)
    reload()
}
</script>
