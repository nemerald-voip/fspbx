<template>
    <MainLayout />

    <div class="m-3">
        <div class="px-4 sm:px-6 lg:px-8">
            <div class="sm:flex sm:items-center">
                <div class="sm:flex-auto">
                    <h1 class="mt-3 text-lg font-semibold leading-6 text-gray-600">{{ $t('Mobile App Settings') }}</h1>
                </div>
                <div v-if="permissions.global" class="mt-4 flex sm:ml-16 sm:mt-0 sm:flex-none">
                    <button type="button" @click="openSettings('shared')"
                        class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                        {{ $t('Shared settings') }}
                    </button>
                </div>
            </div>

            <!-- Accounts / Apps tabs, as on the Email Templates page -->
            <div class="mt-6">
                <div class="grid grid-cols-1 sm:hidden">
                    <select v-model="activeTab" :aria-label="$t('Select a section')"
                        class="col-start-1 row-start-1 w-full appearance-none rounded-md bg-white py-2 pl-3 pr-8 text-base text-gray-900 outline-1 -outline-offset-1 outline-gray-300 focus:outline-2 focus:-outline-offset-2 focus:outline-indigo-600">
                        <option v-for="tab in tabs" :key="tab.id" :value="tab.id">{{ tab.name }}</option>
                    </select>
                    <ChevronDownIcon
                        class="pointer-events-none col-start-1 row-start-1 mr-2 size-5 self-center justify-self-end fill-gray-500"
                        aria-hidden="true" />
                </div>
                <div class="hidden sm:block">
                    <div class="border-b border-gray-200">
                        <nav class="-mb-px flex space-x-8" :aria-label="$t('Tabs')">
                            <a v-for="tab in tabs" :key="tab.id" href="#"
                                :class="[activeTab === tab.id
                                    ? '!border-indigo-600 !text-indigo-600'
                                    : 'border-transparent !text-gray-500 hover:!border-gray-300 hover:!text-gray-700',
                                    'whitespace-nowrap border-b-2 px-1 py-4 text-sm font-medium']"
                                :aria-current="activeTab === tab.id ? 'page' : undefined"
                                @click.prevent="activeTab = tab.id">
                                {{ tab.name }}
                            </a>
                        </nav>
                    </div>
                </div>
            </div>
        </div>

        <DataTable v-if="activeTab === 'accounts'" @search-action="handleSearchButtonClick"
            @reset-filters="handleFiltersReset">
            <template #filters>
                <div class="relative min-w-64 focus-within:z-10 mb-2 sm:mr-4">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                        <MagnifyingGlassIcon class="h-5 w-5 text-gray-400" aria-hidden="true" />
                    </div>
                    <input type="text" v-model="filterData.search" name="mobile-search-candidate"
                        id="mobile-search-candidate" :aria-label="$t('Search')"
                        class="block w-full rounded-md border-0 py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:hidden"
                        :placeholder="$t('Search')" @keydown.enter="handleSearchButtonClick" />
                    <input type="text" v-model="filterData.search" name="desktop-search-candidate"
                        id="desktop-search-candidate" :aria-label="$t('Search')"
                        class="hidden w-full rounded-md border-0 py-1.5 pl-10 text-sm leading-6 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:block"
                        :placeholder="$t('Search')" @keydown.enter="handleSearchButtonClick" />
                </div>

                <select v-model="filterData.app" :aria-label="$t('Filter by app')"
                    class="mb-2 min-w-44 rounded-md border-0 py-1.5 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:mr-4"
                    @change="handleSearchButtonClick">
                    <option :value="null">{{ $t('Uses any app') }}</option>
                    <option v-for="app in filterApps" :key="app.key" :value="app.key">
                        {{ $t('Uses :app', { app: app.label }) }}
                    </option>
                </select>

                <select v-model="filterData.status" :aria-label="$t('Status')"
                    class="mb-2 min-w-44 rounded-md border-0 py-1.5 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:mr-4"
                    @change="handleSearchButtonClick">
                    <option :value="null">{{ $t('All statuses') }}</option>
                    <option value="needs_setup">{{ $t('Needs setup') }}</option>
                    <option value="has_users">{{ $t('Has app users') }}</option>
                    <option value="override">{{ $t('Account override') }}</option>
                </select>
            </template>

            <template #navigation>
                <Paginator :previous="data.prev_page_url" :next="data.next_page_url" :from="data.from" :to="data.to"
                    :total="data.total" :currentPage="data.current_page" :lastPage="data.last_page" :links="data.links"
                    @pagination-change-page="renderRequestedPage" :bulk-actions="permissions.accounts ? bulkActions : []"
                    @bulk-action="handleBulkActionRequest" :has-selected-items="selectedItems.length > 0" />
            </template>

            <template #table-header>
                <TableColumnHeader
                    class="flex whitespace-nowrap px-4 py-3.5 text-left text-sm font-semibold text-gray-900 items-center justify-start">
                    <input v-if="permissions.accounts" type="checkbox" v-model="selectPageItems"
                        @change="handleSelectPageItems" :aria-label="$t('Select all accounts on this page')"
                        class="h-4 w-4 rounded border-gray-300 text-indigo-600">
                    <button type="button" class="pl-4 flex items-center select-none"
                        @click="handleSortRequest('domain_description')">
                        <span class="mr-2">{{ $t('Account') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'domain_description' && sortData.order === 'asc'" class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'domain_description' && sortData.order === 'desc'" class="h-4 w-4 text-gray-500" />
                    </button>
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3 text-left text-sm font-semibold text-gray-900">
                    {{ $t('App for new users') }}
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3 text-left text-sm font-semibold text-gray-900">
                    {{ $t('Apps set up') }}
                </TableColumnHeader>
                <TableColumnHeader class="px-4 py-3 text-right text-sm font-semibold text-gray-900">
                    <span class="sr-only">{{ $t('Actions') }}</span>
                </TableColumnHeader>
            </template>

            <template v-if="selectPageItems" v-slot:current-selection>
                <td colspan="4">
                    <div class="text-sm text-center m-2">
                        {{ $t(':count items are selected.', { count: selectedItems.length }) }}
                        <button v-if="!selectAll && selectedItems.length != data.total"
                            class="text-blue-500 rounded py-2 px-2 hover:bg-blue-200 hover:text-blue-500 focus:outline-none focus:ring-1 focus:bg-blue-200 focus:ring-blue-300 transition duration-500 ease-in-out"
                            @click="handleSelectAll">
                            {{ $t('Select all :total items', { total: data.total }) }}
                        </button>
                        <button v-if="selectAll"
                            class="text-blue-500 rounded py-2 px-2 hover:bg-blue-200 hover:text-blue-500 focus:outline-none focus:ring-1 focus:bg-blue-200 focus:ring-blue-300 transition duration-500 ease-in-out"
                            @click="handleClearSelection">
                            {{ $t('Clear selection') }}
                        </button>
                    </div>
                </td>
            </template>

            <template #table-body>
                <tr v-for="row in data.data" :key="row.domain_uuid">
                    <TableField class="whitespace-nowrap px-4 py-2 text-sm text-gray-500">
                        <div class="flex items-center">
                            <input v-if="permissions.accounts" v-model="selectedItems" type="checkbox"
                                :value="row.domain_uuid" :aria-label="$t('Select :account', { account: accountName(row) })"
                                class="h-4 w-4 rounded border-gray-300 text-indigo-600">
                            <div :class="permissions.accounts ? 'ml-4' : ''">
                                <div class="font-medium text-gray-900">{{ accountName(row) }}</div>
                                <div class="text-gray-500">{{ row.domain_name }}</div>
                            </div>
                        </div>
                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium text-gray-900">{{ providerLabel(row.provider) }}</span>
                            <Badge v-if="row.provider_override" :text="$t('Account override')"
                                backgroundColor="bg-indigo-50" textColor="text-indigo-700"
                                ringColor="ring-indigo-600/20" />
                            <span v-else class="text-xs text-gray-500">{{ $t('System default') }}</span>
                        </div>
                        <div v-if="row.needs_setup"
                            class="mt-1 flex items-center gap-1 text-xs font-medium text-amber-800">
                            <ExclamationTriangleIcon class="h-4 w-4" aria-hidden="true" />
                            {{ $t(':app isn’t set up', { app: providerLabel(row.provider) }) }}
                        </div>
                    </TableField>

                    <!-- Only apps this account uses, so the column stays the same however many apps exist. -->
                    <TableField class="px-2 py-2 text-sm">
                        <div v-if="usedApps(row).length" class="flex flex-wrap gap-2">
                            <span v-for="app in usedApps(row)" :key="app.key"
                                :class="['inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset',
                                    app.set_up ? 'bg-white text-gray-900 ring-gray-300' : 'bg-amber-50 text-amber-800 ring-amber-600/20']"
                                :title="app.set_up ? '' : $t(':app isn’t set up', { app: app.label })">
                                {{ app.label }}
                                <span v-if="app.users" class="font-normal text-gray-600">
                                    · {{ $t(':count user(s)', { count: app.users }) }}
                                </span>
                            </span>
                        </div>
                        <span v-else class="text-gray-500">{{ $t('None') }}</span>
                    </TableField>

                    <TableField class="whitespace-nowrap px-4 py-2 text-right text-sm">
                        <button v-if="permissions.accounts && row.needs_setup" type="button"
                            @click="openAccount(row, row.provider)"
                            class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                            {{ $t('Set up') }}
                        </button>
                        <button v-else-if="permissions.accounts" type="button" @click="openAccount(row)"
                            class="rounded-md bg-white px-3 py-1.5 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                            {{ $t('Manage') }}
                        </button>
                    </TableField>
                </tr>
            </template>

            <template #empty>
                <div v-if="!loading && data.data.length === 0" class="text-center my-5">
                    <MagnifyingGlassIcon class="mx-auto h-12 w-12 text-gray-400" />
                    <h3 class="mt-2 text-sm font-semibold text-gray-900">{{ $t('No results found') }}</h3>
                    <p class="mt-1 text-sm text-gray-500">{{ $t('Adjust your search and try again.') }}</p>
                </div>
            </template>

            <template #loading>
                <Loading :show="loading" />
            </template>

            <template #footer>
                <Paginator :previous="data.prev_page_url" :next="data.next_page_url" :from="data.from" :to="data.to"
                    :total="data.total" :currentPage="data.current_page" :lastPage="data.last_page" :links="data.links"
                    :page-size="perPage" :page-size-options="props.pagination?.per_page_options ?? []"
                    :show-page-size-selector="true"
                    @pagination-change-page="renderRequestedPage" @page-size-change="handlePageSizeChange" />
            </template>
        </DataTable>

        <!-- One row per app: a new app adds a row, never a column or a card. -->
        <DataTable v-else>
            <template #table-header>
                <TableColumnHeader class="px-4 py-3.5 text-left text-sm font-semibold text-gray-900">
                    {{ $t('App') }}
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900">
                    {{ $t('Status') }}
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3.5 text-right text-sm font-semibold text-gray-900">
                    {{ $t('Accounts set up') }}
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3.5 text-right text-sm font-semibold text-gray-900">
                    {{ $t('App users') }}
                </TableColumnHeader>
                <TableColumnHeader class="py-3.5 pl-8 pr-2 text-left text-sm font-semibold text-gray-900">
                    {{ $t('New users') }}
                </TableColumnHeader>
                <TableColumnHeader class="px-4 py-3.5 text-right text-sm font-semibold text-gray-900">
                    <span class="sr-only">{{ $t('Actions') }}</span>
                </TableColumnHeader>
            </template>

            <template #table-body>
                <tr v-for="app in appRows" :key="app.key">
                    <TableField class="whitespace-nowrap px-4 py-3 text-sm font-medium text-gray-900">
                        {{ app.label }}
                    </TableField>
                    <TableField class="whitespace-nowrap px-2 py-3 text-sm text-gray-700">
                        <div class="flex items-center gap-2">
                            <span :class="['h-2 w-2 rounded-full', app.configured ? 'bg-green-600' : 'bg-gray-400']"
                                aria-hidden="true" />
                            {{ app.configured ? $t('Connected') : $t('Not connected') }}
                        </div>
                    </TableField>
                    <TableField class="whitespace-nowrap px-2 py-3 text-right text-sm text-gray-900">
                        {{ app.accounts }}
                    </TableField>
                    <TableField class="whitespace-nowrap px-2 py-3 text-right text-sm text-gray-900">
                        {{ app.users }}
                    </TableField>
                    <TableField class="whitespace-nowrap py-3 pl-8 pr-2 text-sm">
                        <Badge v-if="app.is_default" :text="$t('Default for new users')" backgroundColor="bg-indigo-50"
                            textColor="text-indigo-700" ringColor="ring-indigo-600/20" />
                        <button v-else-if="permissions.global && app.configured" type="button"
                            @click="defaultCandidate = app"
                            class="text-sm font-semibold text-indigo-600 hover:text-indigo-500">
                            {{ $t('Make default') }}
                        </button>
                    </TableField>
                    <TableField class="whitespace-nowrap px-4 py-3 text-right text-sm">
                        <button v-if="permissions.global" type="button" @click="openSettings(app.key)"
                            :class="['rounded-md px-3 py-1.5 text-sm font-semibold shadow-sm', app.configured
                                ? 'bg-white text-gray-900 ring-1 ring-inset ring-gray-300 hover:bg-gray-50'
                                : 'bg-indigo-600 text-white hover:bg-indigo-500']">
                            {{ app.configured ? $t('Settings') : $t('Connect') }}
                        </button>
                    </TableField>
                </tr>
            </template>

            <template #loading>
                <Loading :show="!summary" />
            </template>
        </DataTable>
    </div>

    <AddEditItemModal customClass="sm:max-w-6xl" :show="!!settingsDialog" :header="settingsDialog?.title ?? ''"
        :loading="!!settingsDialog && !settingsDialog.schema" @close="settingsDialog = null">
        <template #modal-body>
            <MobileAppSettingsForm v-if="settingsDialog?.schema" :key="settingsDialog.scope"
                :schema="settingsDialog.schema" :url="routes.settings[settingsDialog.scope]"
                @saved="settingsSaved" @error="handleErrorResponse" />
        </template>
    </AddEditItemModal>

    <MobileAppAccountModal :show="!!accountDialog" :account="accountDialog?.account"
        :initial-tab="accountDialog?.tab" :routes="routes" @close="accountDialog = null"
        @notify="showNotification" @changed="refreshAll" @error="handleErrorResponse" />

    <AddEditItemModal customClass="sm:max-w-lg" :show="showBulkProvider" :header="$t('Set app for new users')"
        @close="showBulkProvider = false">
        <template #modal-body>
            <MobileAppBulkProviderForm v-if="showBulkProvider" :domains="selectedItems" :providers="providers"
                :url="routes.accounts_provider" @saved="bulkSaved" @close="showBulkProvider = false"
                @error="handleErrorResponse" />
        </template>
    </AddEditItemModal>

    <ConfirmationModal :show="!!defaultCandidate" :header="$t('Make :app the default?', { app: defaultCandidate?.label ?? '' })"
        :text="$t('Accounts without an override will give new app users :app. Existing users keep their app.', { app: defaultCandidate?.label ?? '' })"
        :confirm-button-label="$t('Make default')" :cancel-button-label="$t('Cancel')" :loading="savingDefault"
        :color="'blue'" @close="defaultCandidate = null" @confirm="makeDefault" />

    <Notification :show="notificationShow" :type="notificationType" :messages="notificationMessages"
        @update:show="hideNotification" />
</template>

<script setup>
import { trans } from "@i18n";
import { computed, onMounted, onUnmounted, ref } from "vue";
import axios from 'axios';
import DataTable from "./components/general/DataTable.vue";
import TableColumnHeader from "./components/general/TableColumnHeader.vue";
import TableField from "./components/general/TableField.vue";
import Paginator from "./components/general/Paginator.vue";
import AddEditItemModal from "./components/modal/AddEditItemModal.vue";
import ConfirmationModal from "./components/modal/ConfirmationModal.vue";
import MobileAppAccountModal from "./components/modal/MobileAppAccountModal.vue";
import Loading from "./components/general/Loading.vue";
import { ChevronDownIcon, ChevronUpIcon, MagnifyingGlassIcon } from "@heroicons/vue/24/solid";
import { ExclamationTriangleIcon } from "@heroicons/vue/24/outline";
import MainLayout from "../Layouts/MainLayout.vue";
import MobileAppSettingsForm from "./components/forms/MobileAppSettingsForm.vue";
import MobileAppBulkProviderForm from "./components/forms/MobileAppBulkProviderForm.vue";
import Notification from "./components/notifications/Notification.vue";
import Badge from "@generalComponents/Badge.vue";

const props = defineProps({
    routes: Object,
    pagination: Object,
    permissions: Object,
    providers: Array,
});

const loading = ref(true);
const summary = ref(null);
const selectAll = ref(false);
const selectedItems = ref([]);
const selectPageItems = ref(false);
const settingsDialog = ref(null);
const accountDialog = ref(null);
const showBulkProvider = ref(false);
const defaultCandidate = ref(null);
const savingDefault = ref(false);
const notificationType = ref(null);
const notificationMessages = ref(null);
const notificationShow = ref(null);
const perPage = ref(props.pagination?.per_page ?? 50);
const currentPage = ref(1);
let activeRequest = null;
let requestSequence = 0;
let isUnmounted = false;

const data = ref({
    data: [], prev_page_url: null, next_page_url: null, from: null, to: null,
    total: 0, current_page: 1, last_page: 1, links: [],
});
const filterData = ref({ search: null, app: null, status: null });
const sortData = ref({ name: 'domain_description', order: 'asc' });

const bulkActions = computed(() => [
    { id: 'set_provider', label: trans('Set app for new users'), icon: 'PencilSquareIcon' },
]);

const providerLabel = (key) => props.providers.find(provider => provider.key === key)?.label ?? key;
const accountName = (row) => row.domain_description || row.domain_name;

const activeTab = ref('accounts');
const tabs = computed(() => [
    { id: 'accounts', name: trans('Accounts') },
    { id: 'apps', name: trans('Apps') },
]);

// Connected apps first; the sort keeps the registry order within each group.
const appRows = computed(() => [...(summary.value?.apps ?? [])]
    .sort((a, b) => Number(b.configured) - Number(a.configured)));

// Apps worth filtering by: connected, or still used somewhere.
const filterApps = computed(() => summary.value
    ? summary.value.apps.filter(app => app.configured || app.accounts || app.users)
    : props.providers);

// Apps set up in the account, plus any it still has users of.
const usedApps = (row) => props.providers
    .map(provider => ({ key: provider.key, label: provider.label, ...(row.apps?.[provider.key] ?? {}) }))
    .filter(app => app.set_up || app.users);

const scopeTitle = (scope) => scope === 'shared'
    ? trans('Shared settings')
    : trans(':app settings', { app: providerLabel(scope) });

const openSettings = async (scope) => {
    settingsDialog.value = { scope, title: scopeTitle(scope), schema: null };
    const dialog = settingsDialog.value;
    try {
        const schema = (await axios.get(props.routes.settings[scope])).data;
        if (settingsDialog.value === dialog) dialog.schema = schema;
    } catch (error) {
        if (settingsDialog.value === dialog) settingsDialog.value = null;
        handleErrorResponse(error);
    }
};

const settingsSaved = (messages) => {
    settingsDialog.value = null;
    showNotification('success', messages);
    refreshAll();
};

const openAccount = (row, tab = 'overview') => {
    accountDialog.value = { account: row, tab };
};

const makeDefault = async () => {
    savingDefault.value = true;
    try {
        const response = await axios.put(props.routes.default_provider, { provider: defaultCandidate.value.key });
        showNotification('success', response.data.messages);
        refreshAll();
    } catch (error) {
        handleErrorResponse(error);
    } finally {
        savingDefault.value = false;
        defaultCandidate.value = null;
    }
};

const bulkSaved = (messages) => {
    showBulkProvider.value = false;
    showNotification('success', messages);
    refreshAll();
};

const handleBulkActionRequest = (action) => {
    if (action === 'set_provider') showBulkProvider.value = true;
};

const getSummary = async () => {
    try {
        summary.value = (await axios.get(props.routes.summary)).data;
    } catch (error) {
        handleErrorResponse(error);
    }
};

const refreshAll = () => {
    getSummary();
    getData(currentPage.value, { background: true });
};

const handleSelectAll = () => {
    const sequence = requestSequence;
    axios.post(props.routes.select_all, { filter: { ...filterData.value } })
        .then((response) => {
            if (isUnmounted || sequence !== requestSequence) return;
            selectedItems.value = response.data.items;
            selectAll.value = true;
            showNotification('success', response.data.messages);
        }).catch((error) => {
            if (isUnmounted || sequence !== requestSequence) return;
            handleClearSelection();
            handleErrorResponse(error);
        });
};

const handleSortRequest = (column) => {
    if (sortData.value.name === column) {
        sortData.value.order = sortData.value.order === 'asc' ? 'desc' : 'asc';
    } else {
        sortData.value.name = column;
        sortData.value.order = 'asc';
    }
    handleSearchButtonClick();
};

const getData = async (page = currentPage.value, { background = false } = {}) => {
    if (isUnmounted) return;

    activeRequest?.abort();
    const controller = new AbortController();
    activeRequest = controller;
    const sequence = ++requestSequence;
    loading.value = !background;
    currentPage.value = Number(page) || 1;

    const sort = sortData.value.order === 'desc' ? `-${sortData.value.name}` : sortData.value.name;

    try {
        const response = await axios.get(props.routes.data_route, {
            params: { filter: { ...filterData.value }, page: currentPage.value, per_page: perPage.value, sort },
            signal: controller.signal,
        });

        if (isUnmounted || sequence !== requestSequence) return;

        // A change may have removed the last row on this page.
        if (response.data.last_page && currentPage.value > response.data.last_page) {
            return await getData(response.data.last_page, { background });
        }

        data.value = response.data;
        currentPage.value = response.data.current_page ?? currentPage.value;
        handleClearSelection();
    } catch (error) {
        if (!isUnmounted && sequence === requestSequence && !axios.isCancel(error)) {
            handleErrorResponse(error);
        }
    } finally {
        if (!isUnmounted && sequence === requestSequence) {
            activeRequest = null;
            loading.value = false;
        }
    }
};

const handleSearchButtonClick = () => getData(1);

const handleFiltersReset = () => {
    filterData.value = { search: null, app: null, status: null };
    handleSearchButtonClick();
};

const handlePageSizeChange = (newPerPage) => {
    perPage.value = newPerPage;
    handleSearchButtonClick();
};

const renderRequestedPage = (url) => {
    if (!url) return;
    const urlObj = new URL(url, window.location.origin);
    getData(urlObj.searchParams.get('page') ?? 1);
};

const handleErrorResponse = (error) => {
    if (error?.request?.status == 419) {
        showNotification('error', { request: [trans('Session expired. Reload the page')] });
    } else if (error?.response) {
        showNotification('error', error.response.data.errors || { request: [error.response.data.message || error.message] });
    } else {
        showNotification('error', { request: [error?.message ?? trans('Something went wrong.')] });
    }
};

const handleSelectPageItems = () => {
    selectedItems.value = selectPageItems.value ? data.value.data.map(item => item.domain_uuid) : [];
};

const handleClearSelection = () => {
    selectedItems.value = [];
    selectPageItems.value = false;
    selectAll.value = false;
};

const hideNotification = () => {
    notificationShow.value = false;
    notificationType.value = null;
    notificationMessages.value = null;
};

const showNotification = (type, messages = null) => {
    notificationType.value = type;
    notificationMessages.value = messages;
    notificationShow.value = true;
};

onMounted(() => {
    getSummary();
    getData();
});

onUnmounted(() => {
    isUnmounted = true;
    activeRequest?.abort();
});
</script>
