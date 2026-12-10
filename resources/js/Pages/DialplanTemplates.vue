<template>
    <MainLayout />

    <div class="m-3">
        <DataTable @search-action="handleSearchButtonClick" @reset-filters="handleFiltersReset">
            <template #title>{{ $t('Dialplan Templates') }}</template>

            <template #subtitle>
                {{ $t('Enable a default template to add its dialplan to accounts created from now on. A matching custom template takes precedence.') }}
            </template>

            <template #filters>
                <div class="relative min-w-64 focus-within:z-10 mb-2 sm:mr-4">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                        <MagnifyingGlassIcon class="h-5 w-5 text-gray-400" aria-hidden="true" />
                    </div>
                    <input type="text" v-model="filterData.name" name="search-dialplan-templates"
                        id="search-dialplan-templates" :aria-label="$t('Search')"
                        class="block w-full rounded-md border-0 py-1.5 pl-10 text-sm leading-6 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                        :placeholder="$t('Search')" @keydown.enter="handleSearchButtonClick" />
                </div>
            </template>

            <template #action>
                <button v-if="permissions.manage" type="button" @click.prevent="handleCreateButtonClick"
                    class="rounded-md bg-indigo-600 px-2.5 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
                    {{ $t('Create') }}
                </button>
            </template>

            <template #navigation>
                <Paginator :previous="data.prev_page_url" :next="data.next_page_url" :from="data.from" :to="data.to"
                    :total="data.total" :currentPage="data.current_page" :lastPage="data.last_page" :links="data.links"
                    @pagination-change-page="renderRequestedPage" />
            </template>

            <template #table-header>
                <TableColumnHeader class="px-4 py-3.5 text-left text-sm font-semibold text-gray-900">
                    <div class="flex items-center cursor-pointer select-none" @click="handleSortRequest('name')">
                        <span class="mr-2">{{ $t('Template Name') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'name' && sortData.order === 'asc'"
                            class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'name' && sortData.order === 'desc'"
                            class="h-4 w-4 text-gray-500" />
                    </div>
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900">
                    <div class="flex items-center cursor-pointer select-none" @click="handleSortRequest('dialplan_order')">
                        <span class="mr-2">{{ $t('Order') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'dialplan_order' && sortData.order === 'asc'"
                            class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'dialplan_order' && sortData.order === 'desc'"
                            class="h-4 w-4 text-gray-500" />
                    </div>
                </TableColumnHeader>
                <TableColumnHeader class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900">
                    <div class="flex items-center cursor-pointer select-none" @click="handleSortRequest('type')">
                        <span class="mr-2">{{ $t('Type') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'type' && sortData.order === 'asc'"
                            class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'type' && sortData.order === 'desc'"
                            class="h-4 w-4 text-gray-500" />
                    </div>
                </TableColumnHeader>
                <TableColumnHeader :header="$t('Enable')" :sortable="false"
                    class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900" />
                <TableColumnHeader header="" class="px-2 py-3.5 text-right text-sm font-semibold text-gray-900" />
            </template>

            <template #table-body>
                <tr v-for="row in data.data" :key="row.uuid">
                    <TableField class="whitespace-nowrap px-4 py-2 text-sm text-gray-500">
                        <button type="button" class="cursor-pointer text-left hover:text-gray-900"
                            @click="handleRowClick(row)">
                            {{ row.name }}
                        </button>
                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-500"
                        :text="String(row.dialplan_order ?? '')" />

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-500">
                        <Badge :text="row.type === 'default' ? $t('Default') : $t('Custom')"
                            v-bind="typeBadgeProps(row.type)" />
                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-600">
                        <button v-if="permissions.manage && row.type === 'default'" type="button" role="switch"
                            :aria-checked="row.enabled" :disabled="row.savingStatus"
                            :aria-label="$t('Enable :name for new accounts', { name: row.name })"
                            class="rounded-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 disabled:opacity-50"
                            @click="toggleNewAccountStatus(row)">
                            <Badge :text="row.enabled ? $t('Enabled') : $t('Disabled')"
                                :background-color="row.enabled ? 'bg-green-50' : 'bg-gray-50'"
                                :text-color="row.enabled ? 'text-green-700' : 'text-gray-600'"
                                :ring-color="row.enabled ? 'ring-green-600/20' : 'ring-gray-500/20'" />
                        </button>
                        <span v-else>{{ row.enabled ? $t('Enabled') : $t('Disabled') }}</span>
                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-1 text-sm text-gray-500">
                        <template #action-buttons>
                            <div class="flex items-center whitespace-nowrap justify-end">
                                <template v-if="row.type === 'default'">
                                    <button type="button" class="rounded-full" :title="$t('View template')"
                                        :aria-label="$t('View template')" @click="openForm('view', row)">
                                        <EyeIcon
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />
                                    </button>
                                    <button v-if="permissions.manage" type="button" class="rounded-full"
                                        :title="$t('Customize')" :aria-label="$t('Customize')"
                                        @click="openForm('create', row)">
                                        <DocumentDuplicateIcon
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />
                                    </button>
                                </template>

                                <template v-else-if="permissions.manage">
                                    <button type="button" class="rounded-full" :title="$t('Edit')"
                                        :aria-label="$t('Edit')" @click="openForm('edit', row)">
                                        <PencilSquareIcon
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />
                                    </button>
                                    <button type="button" class="rounded-full" :title="$t('Delete')"
                                        :aria-label="$t('Delete')" @click="handleDeleteRequest(row)">
                                        <TrashIcon
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />
                                    </button>
                                </template>
                            </div>
                        </template>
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
                    :page-size="pagination.per_page" :page-size-options="pagination.per_page_options"
                    :show-page-size-selector="true"
                    @pagination-change-page="renderRequestedPage" @page-size-change="handlePageSizeChange" />
            </template>
        </DataTable>
    </div>

    <ConfirmationModal :show="confirmationModalTrigger" @close="handleModalClose" @confirm="confirmAction"
        :header="$t('Confirm Deletion')" :text="confirmationText" :confirm-button-label="$t('Delete')"
        :cancel-button-label="$t('Cancel')" />

    <DialplanTemplateForm :show="showForm" :mode="formMode" :item="formItem" :header="formHeader"
        :store-route="routes.store" @close="handleFormClose" @error="handleErrorResponse"
        @success="showNotification" @refresh-data="refreshCurrentPage" />

    <Notification :show="notificationShow" :type="notificationType" :messages="notificationMessages"
        @update:show="hideNotification" />
</template>

<script setup>
import { trans } from "@i18n";
import { computed, onMounted, ref } from "vue";
import axios from "axios";
import MainLayout from "../Layouts/MainLayout.vue";
import DataTable from "./components/general/DataTable.vue";
import TableColumnHeader from "./components/general/TableColumnHeader.vue";
import TableField from "./components/general/TableField.vue";
import Paginator from "./components/general/Paginator.vue";
import Loading from "./components/general/Loading.vue";
import ConfirmationModal from "./components/modal/ConfirmationModal.vue";
import Notification from "./components/notifications/Notification.vue";
import DialplanTemplateForm from "./components/forms/DialplanTemplateForm.vue";
import Badge from "@generalComponents/Badge.vue";
import {
    ChevronDownIcon,
    ChevronUpIcon,
    DocumentDuplicateIcon,
    EyeIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
    TrashIcon,
} from "@heroicons/vue/24/solid";

const props = defineProps({
    routes: Object,
    permissions: Object,
    pagination: Object,
});

const routes = props.routes;
const permissions = props.permissions;

const loading = ref(false);
const currentPage = ref(1);
const confirmationModalTrigger = ref(false);
const confirmAction = ref(null);
const confirmationText = ref("");
const notificationType = ref(null);
const notificationMessages = ref(null);
const notificationShow = ref(false);
const showForm = ref(false);
const formMode = ref("create");
const formItem = ref({});

const data = ref({
    data: [],
    prev_page_url: null,
    next_page_url: null,
    from: 0,
    to: 0,
    total: 0,
    current_page: 1,
    last_page: 1,
    links: [],
});

const filterData = ref({
    name: null,
});

const sortData = ref({
    name: "dialplan_order",
    order: "asc",
});

const pagination = ref({
    per_page: props.pagination?.per_page ?? 50,
    per_page_options: props.pagination?.per_page_options ?? [50, 100, 200, 500, 1000],
});

const formHeader = computed(() => {
    const name = formItem.value?.name;

    if (formMode.value === "view") {
        return trans("Default Template - :name", { name });
    }

    if (formMode.value === "edit") {
        return trans("Update Custom Template - :name", { name });
    }

    if (formItem.value?.base_template_key) {
        return trans("Customize Template - :name", { name });
    }

    return trans("Create Custom Template");
});

onMounted(() => {
    getData();
});

const getData = (page = 1) => {
    loading.value = true;
    currentPage.value = Number(page) || 1;

    let sort = sortData.value.name;
    if (sortData.value.order === "desc") {
        sort = `-${sort}`;
    }

    axios.get(routes.data, {
        params: {
            filter: filterData.value,
            page: currentPage.value,
            per_page: pagination.value.per_page,
            sort,
        },
    })
        .then((response) => {
            data.value = response.data;
            currentPage.value = response.data.current_page ?? currentPage.value;
        })
        .catch(handleErrorResponse)
        .finally(() => {
            loading.value = false;
        });
};

const handleSortRequest = (column) => {
    if (sortData.value.name === column) {
        sortData.value.order = sortData.value.order === "asc" ? "desc" : "asc";
    } else {
        sortData.value.name = column;
        sortData.value.order = "asc";
    }

    getData(currentPage.value);
};

const handleSearchButtonClick = () => {
    getData(1);
};

const refreshCurrentPage = () => {
    getData(currentPage.value);
};

const handleFiltersReset = () => {
    filterData.value.name = null;
    getData(1);
};

const renderRequestedPage = (url) => {
    if (!url) return;

    const urlObj = new URL(url, window.location.origin);
    const pageParam = urlObj.searchParams.get("page") ?? 1;
    getData(pageParam);
};

const handlePageSizeChange = (perPage) => {
    pagination.value.per_page = perPage;
    getData(1);
};

const handleCreateButtonClick = () => {
    openForm("create");
};

const handleRowClick = (row) => {
    if (row.type === "default") {
        openForm("view", row);
        return;
    }

    openForm(permissions.manage ? "edit" : "view", row);
};

const openForm = (mode, row = null) => {
    formMode.value = mode;
    formItem.value = row
        ? {
            name: row.name,
            dialplan_order: row.dialplan_order,
            content: row.content,
            url: row.url,
            // Customizing a default creates a custom copy tied to the default's template key.
            base_template_key: mode === "create" && row.type === "default" ? row.template_key : null,
        }
        : {};
    showForm.value = true;
};

const handleFormClose = () => {
    showForm.value = false;
};

const toggleNewAccountStatus = async (row) => {
    row.savingStatus = true;
    try {
        const response = await axios.patch(row.url, { enabled: !row.enabled });
        row.enabled = response.data.enabled;
    } catch (error) {
        handleErrorResponse(error);
    } finally {
        row.savingStatus = false;
    }
};

const handleDeleteRequest = (row) => {
    confirmationText.value = trans("This action will permanently delete the custom template \":name\".", { name: row.name });
    confirmAction.value = () => executeDelete(row);
    confirmationModalTrigger.value = true;
};

const executeDelete = (row) => {
    axios.delete(row.url)
        .then((response) => {
            handleModalClose();
            showNotification("success", response.data.messages);
            refreshCurrentPage();
        })
        .catch((error) => {
            handleModalClose();
            handleErrorResponse(error);
        });
};

const handleModalClose = () => {
    confirmationModalTrigger.value = false;
    confirmAction.value = null;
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

const handleErrorResponse = (error) => {
    if (error.response) {
        showNotification("error", error.response.data.errors || error.response.data.messages || { request: [error.response.data.message || error.message] });
    } else if (error.request) {
        showNotification("error", { request: [error.request] });
    } else {
        showNotification("error", { request: [error.message] });
    }
};

const typeBadgeProps = (type) => type === "custom"
    ? {
        backgroundColor: "bg-blue-50",
        textColor: "text-blue-700",
        ringColor: "ring-blue-600/20",
    }
    : {
        backgroundColor: "bg-gray-50",
        textColor: "text-gray-700",
        ringColor: "ring-gray-600/20",
    };
</script>
