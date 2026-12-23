<template>
    <MainLayout />

    <div class="m-3">
        <DataTable @search-action="handleSearchButtonClick" @reset-filters="handleFiltersReset">
            <template #title>{{ $t('Users') }}</template>

            <template #filters>
                <div class="relative min-w-64 focus-within:z-10 mb-2 sm:mr-4">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                        <MagnifyingGlassIcon class="h-5 w-5 text-gray-400" aria-hidden="true" />
                    </div>
                    <input type="text" v-model="filterData.search" name="mobile-search-candidate"
                        id="mobile-search-candidate"
                        class="block w-full rounded-md border-0 py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:hidden"
                        :placeholder="$t('Search')" @keydown.enter="handleSearchButtonClick" />
                    <input type="text" v-model="filterData.search" name="desktop-search-candidate"
                        id="desktop-search-candidate"
                        class="hidden w-full rounded-md border-0 py-1.5 pl-10 text-sm leading-6 text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600 sm:block"
                        :placeholder="$t('Search')" @keydown.enter="handleSearchButtonClick" />
                </div>

                <div v-if="permissions.location_view && locations.length" class="relative z-[1] mb-2 w-full sm:mr-4 sm:w-72">
                    <Vueform :key="locationFilterKey" size="sm" :endpoint="false" :display-errors="false"
                        validate-on="" @mounted="form => form.disableValidation()">
                        <MultiselectElement name="locations" :items="locations" label-prop="name" value-prop="location_uuid"
                            track-by="name" :native="false" :search="true" input-type="search" autocomplete="off"
                            :close-on-select="false" :hide-selected="false" :floating="false"
                            :attrs="{ 'aria-label': $t('Locations') }" :placeholder="$t('All locations')"
                            @change="handleLocationChange" />
                    </Vueform>
                </div>

                <select
                    v-if="hasDirectories"
                    v-model="filterData.source"
                    class="mb-2 min-w-44 rounded-md border-0 py-1.5 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:mr-4"
                    :aria-label="$t('User source')"
                    @change="handleSearchButtonClick"
                >
                    <option :value="null">{{ $t('All sources') }}</option>
                    <option value="local">{{ $t('Local') }}</option>
                    <option value="directory">{{ $t('Directory Service') }}</option>
                </select>
            </template>

            <template #action>
                <button v-if="permissions.user_create" type="button"
                    @click.prevent="handleCreateButtonClick()"
                    class="rounded-md bg-indigo-600 px-2.5 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
                    {{ $t('Create') }}
                </button>


            </template>

            <template #navigation>
                <Paginator :previous="data.prev_page_url" :next="data.next_page_url" :from="data.from" :to="data.to"
                    :total="data.total" :currentPage="data.current_page" :lastPage="data.last_page" :links="data.links"
                    @pagination-change-page="renderRequestedPage" :bulk-actions="bulkActions"
                    @bulk-action="handleBulkActionRequest" :has-selected-items="selectedItems.length > 0" />
            </template>


            <template #table-header>
                <!-- Checkbox + Name column -->
                <TableColumnHeader
                    class="flex whitespace-nowrap px-4 py-1.5 text-left text-sm font-semibold text-gray-900 items-center justify-start">
                    <input v-if="bulkActions.length && selectableTotal > 0" type="checkbox" v-model="selectPageItems"
                        @change="handleSelectPageItems" @click.stop
                        class="h-4 w-4 rounded border-gray-300 text-indigo-600">
                    <div class="pl-4 flex items-center cursor-pointer select-none" @click="handleSortRequest('username')">
                        <span class="mr-2">{{ $t('Name') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'username' && sortData.order === 'asc'" class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'username' && sortData.order === 'desc'" class="h-4 w-4 text-gray-500" />
                    </div>
                </TableColumnHeader>

                <TableColumnHeader class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900">
                    <div class="flex items-center cursor-pointer select-none" @click="handleSortRequest('user_email')">
                        <span class="mr-2">{{ $t('Email') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'user_email' && sortData.order === 'asc'" class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'user_email' && sortData.order === 'desc'" class="h-4 w-4 text-gray-500" />
                    </div>
                </TableColumnHeader>

                <TableColumnHeader :header="$t('Assigned Extension')" class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900" />

                <!-- Roles -->
                <TableColumnHeader :header="$t('Roles')" class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900" />

                <TableColumnHeader v-if="permissions.location_view" :header="$t('Locations')" :sortable="false"
                    class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900" />

                <!-- Enabled column -->
                <TableColumnHeader class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900">
                    <div class="flex items-center cursor-pointer select-none" @click="handleSortRequest('user_enabled')">
                        <span class="mr-2">{{ $t('Status') }}</span>
                        <ChevronUpIcon v-if="sortData.name === 'user_enabled' && sortData.order === 'asc'" class="h-4 w-4 text-gray-500" />
                        <ChevronDownIcon v-else-if="sortData.name === 'user_enabled' && sortData.order === 'desc'" class="h-4 w-4 text-gray-500" />
                    </div>
                </TableColumnHeader>

                <!-- Actions column -->
                <TableColumnHeader header="" class="px-2 py-3.5 text-right text-sm font-semibold text-gray-900" />
            </template>

            <template v-if="selectPageItems" v-slot:current-selection>
                <td :colspan="permissions.location_view ? 7 : 6">
                    <div class="text-sm text-center m-2">
                        {{ $t(':count items are selected.', { count: selectedItems.length }) }}
                        <button v-if="!selectAll && selectedItems.length != selectableTotal"
                            class="text-blue-500 rounded py-2 px-2 hover:bg-blue-200  hover:text-blue-500 focus:outline-none focus:ring-1 focus:bg-blue-200 focus:ring-blue-300 transition duration-500 ease-in-out"
                            @click="handleSelectAll">
                            {{ $t('Select all :total items', { total: selectableTotal }) }}
                        </button>
                        <button v-if="selectAll"
                            class="text-blue-500 rounded py-2 px-2 hover:bg-blue-200  hover:text-blue-500 focus:outline-none focus:ring-1 focus:bg-blue-200 focus:ring-blue-300 transition duration-500 ease-in-out"
                            @click="handleClearSelection">
                            {{ $t('Clear selection') }}
                        </button>
                    </div>
                </td>
            </template>



            <template #table-body>
                <tr v-for="row in data.data" :key="row.user_uuid">
                    <!-- Checkbox + Name -->
                    <TableField class="whitespace-nowrap px-4 py-2 text-sm text-gray-500" :text="row.ring_group_extension">
                        <div class="flex items-center">
                            <template v-if="bulkActions.length">
                                <!-- The slot is held open even for users the actor
                                     cannot delete, so names stay in one column. -->
                                <div class="flex h-4 w-4 shrink-0 items-center justify-center">
                                    <input
                                        v-if="row.user_uuid && row.can_delete_target"
                                        v-model="selectedItems"
                                        type="checkbox"
                                        name="action_box[]"
                                        :value="row.user_uuid"
                                        class="h-4 w-4 rounded border-gray-300 text-indigo-600"
                                    />
                                </div>
                            </template>
                            <div class="ml-4 flex items-center gap-1.5">
                                <span
                                    class="flex items-center"
                                    :class="{ 'cursor-pointer hover:text-gray-900': row.can_manage_target }"
                                    @click="row.can_manage_target && handleEditButtonClick(row.user_uuid)"
                                >
                                    {{ row.name_formatted }}
                                </span>

                                <ejs-tooltip
                                    v-if="hasDirectories && row.ldap_directory_name"
                                    :content="$t('Directory service: :directory', { directory: row.ldap_directory_name })"
                                    position="TopCenter"
                                    :target="'#user_source_tooltip_target_' + row.user_uuid"
                                >
                                    <div :id="'user_source_tooltip_target_' + row.user_uuid" class="flex items-center">
                                        <BuildingOffice2Icon class="h-4 w-4 shrink-0 text-indigo-500" />
                                        <span class="sr-only">{{ $t('Managed by a directory service') }}</span>
                                    </div>
                                </ejs-tooltip>
                            </div>
                        </div>
                    </TableField>

                    <!-- Email -->
                    <TableField class="px-2 py-2 text-sm text-gray-500" :text="row.user_email" />

                    <TableField class="px-2 py-2 text-sm text-gray-500" :text="row.extension?.name_formatted" />

                    <!-- Groups badges -->
                    <TableField class="px-2 py-2 text-sm">
                        <div class="flex flex-wrap gap-1">
                            <Badge v-for="group in row.user_groups" :key="group.user_group_uuid" :text="group.group_name"
                                backgroundColor="bg-blue-100" textColor="text-blue-700" ringColor="ring-blue-400/20"
                                class="px-2 py-1 text-xs " />
                        </div>
                    </TableField>

                    <TableField v-if="permissions.location_view" class="px-2 py-2 text-sm text-gray-500"
                        :text="row.locations?.map(location => location.name).join(', ')" />

                    <!-- Enabled badge -->
                    <TableField class="px-2 py-2 text-sm">
                        <Badge :text="row.user_enabled == 'true' ? $t('Enabled') : $t('Disabled')"
                            :backgroundColor="row.user_enabled == 'true' ? 'bg-green-100' : 'bg-red-100'"
                            :textColor="row.user_enabled == 'true' ? 'text-green-800' : 'text-red-800'" class="px-2 py-1 text-xs " />
                    </TableField>

                    <!-- Action buttons -->
                    <TableField class="whitespace-nowrap px-2 py-1 text-sm text-gray-500">

                        <template #action-buttons>
                            <div class="flex items-center whitespace-nowrap justify-end">
                                <ejs-tooltip
                                    v-if="row.can_manage_target"
                                    :content="$t('Edit')"
                                    position="TopCenter"
                                    target="#destination_tooltip_target"
                                >
                                    <div id="destination_tooltip_target">
                                        <PencilSquareIcon
                                            @click="handleEditButtonClick(row.user_uuid)"
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer"
                                        />
                                    </div>
                                </ejs-tooltip>

                               <ejs-tooltip
                                    v-if="row.can_delete_target"
                                    :content="$t('Delete')"
                                    position="TopCenter"
                                    target="#delete_tooltip_target"
                                >
                                    <div id="delete_tooltip_target">
                                        <TrashIcon
                                            @click="handleSingleItemDeleteRequest(row.user_uuid)"
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer"
                                        />
                                    </div>
                                </ejs-tooltip>
                            </div>
                        </template>


                    </TableField>
                </tr>
            </template>

            <template #empty>
                <!-- Conditional rendering for 'no records' message -->
                <div v-if="data.data.length === 0" class="text-center my-5 ">
                    <MagnifyingGlassIcon class="mx-auto h-12 w-12 text-gray-400" />
                    <h3 class="mt-2 text-sm font-semibold text-gray-900">{{ $t('No results found') }}</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        {{ $t('Adjust your search and try again.') }}
                    </p>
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
        <div class="px-4 sm:px-6 lg:px-8"></div>
    </div>

    <UpdateUserForm :show="showUpdateModal" :options="itemOptions" :loading="isModalLoading" :header="$t('Update User')"
        @close="showUpdateModal = false" @error="handleErrorResponse" @success="showNotification"
        @refresh-data="refreshData" />

    <CreateUserForm :show="showCreateModal" :options="itemOptions" :loading="isModalLoading" :header="$t('Create User')"
        @close="showCreateModal = false" @error="handleErrorResponse" @success="showNotification" @open-edit-form="handleEditButtonClick"
        @refresh-data="refreshData" />


    <ConfirmationModal :show="showDeleteConfirmationModal" @close="showDeleteConfirmationModal = false"
        @confirm="confirmDeleteAction" :header="$t('Confirm Deletion')"
        :text="$t('This action will permanently delete the selected user(s). Are you sure you want to proceed?')"
        :confirm-button-label="$t('Delete')" :cancel-button-label="$t('Cancel')" />

    <Notification :show="notificationShow" :type="notificationType" :messages="notificationMessages"
        @update:show="hideNotification" />
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from "vue";
import axios from 'axios';
import DataTable from "./components/general/DataTable.vue";
import TableColumnHeader from "./components/general/TableColumnHeader.vue";
import TableField from "./components/general/TableField.vue";
import Paginator from "./components/general/Paginator.vue";
import ConfirmationModal from "./components/modal/ConfirmationModal.vue";
import Loading from "./components/general/Loading.vue";
import { registerLicense } from '@syncfusion/ej2-base';
import { ChevronDownIcon, ChevronUpIcon, MagnifyingGlassIcon, TrashIcon, PencilSquareIcon } from "@heroicons/vue/24/solid";
import { BuildingOffice2Icon } from "@heroicons/vue/24/outline";
import { TooltipComponent as EjsTooltip } from "@syncfusion/ej2-vue-popups";
import MainLayout from "../Layouts/MainLayout.vue";
import CreateUserForm from "./components/forms/CreateUserForm.vue";
import UpdateUserForm from "./components/forms/UpdateUserForm.vue";
import Notification from "./components/notifications/Notification.vue";
import Badge from "@generalComponents/Badge.vue";
import { trans } from "@i18n";



const loading = ref(true)
const isModalLoading = ref(false)
const selectAll = ref(false);
const selectedItems = ref([]);
const selectPageItems = ref(false);
const showCreateModal = ref(false);
const showUpdateModal = ref(false);
const bulkUpdateModalTrigger = ref(false);
const confirmDeleteAction = ref(null);
const notificationType = ref(null);
const notificationMessages = ref(null);
const notificationShow = ref(null);
const showDeleteConfirmationModal = ref(false);

const props = defineProps({
    routes: Object,
    permissions: Object,
    pagination: Object,
});

const perPage = ref(props.pagination?.per_page ?? 50);

const data = ref({
    data: [],
    prev_page_url: null,
    next_page_url: null,
    from: null,
    to: null,
    total: 0,
    current_page: 1,
    last_page: 1,
    links: [],
});
const currentPage = ref(1);
let activeRequest = null;
let requestSequence = 0;
let isUnmounted = false;

const filterData = ref({
    search: null,
    source: null,
    locations: [],
});
const locations = ref([]);
const locationFilterKey = ref(0);

// Nothing about directory provenance is shown unless this account has a
// directory configured -- accounts that never use Active Directory get the
// plain user list, with no extra column, filter or marker.
const hasDirectories = computed(() => data.value.has_directories === true);
const selectableTotal = computed(() => data.value.selectable_total ?? 0);

const sortData = ref({
    name: 'username',
    order: 'asc',
});

const itemOptions = ref({})

// Computed property for bulk actions based on permissions
const bulkActions = computed(() => {
    const actions = [
        // {
        //     id: 'bulk_update',
        //     label: 'Edit',
        //     icon: 'PencilSquareIcon'
        // }
    ];

    // Conditionally add the delete action if permission is granted
    if (props.permissions?.user_delete) {
        actions.push({
            id: 'bulk_delete',
            label: trans('Delete'),
            icon: 'TrashIcon'
        });
    }

    return actions;
});



const handleEditButtonClick = (itemUuid) => {
    showUpdateModal.value = true
    getItemOptions(itemUuid);
}

const handleSingleItemDeleteRequest = (uuid) => {
    showDeleteConfirmationModal.value = true;
    confirmDeleteAction.value = () => executeBulkDelete([uuid]);
};

const executeBulkDelete = (items = selectedItems.value) => {
    axios.post(props.routes.bulk_delete, { items })
        .then((response) => {
            handleModalClose();
            showNotification('success', response.data.messages);
            refreshData();
        })
        .catch((error) => {
            handleModalClose();
            handleErrorResponse(error);
        });
}

const handleBulkActionRequest = (action) => {
    if (action === 'bulk_delete') {
        showDeleteConfirmationModal.value = true;
        confirmDeleteAction.value = () => executeBulkDelete();
    }
    if (action === 'bulk_update') {
        formErrors.value = [];
        getItemOptions();
        loadingModal.value = true
        bulkUpdateModalTrigger.value = true;
    }

}


const handleCreateButtonClick = () => {
    showCreateModal.value = true
    getItemOptions();
}

const handleSelectAll = () => {
    const sequence = requestSequence;
    axios.post(props.routes.select_all, filterData.value)
        .then((response) => {
            if (isUnmounted || sequence !== requestSequence) return;
            selectedItems.value = response.data.items;
            selectAll.value = true;
            showNotification('success', response.data.messages);

        }).catch((error) => {
            handleClearSelection();
            handleErrorResponse(error);
        });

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
            params: {
                filter: { ...filterData.value },
                page: currentPage.value,
                per_page: perPage.value,
                sort,
            },
            signal: controller.signal,
        });

        if (isUnmounted || sequence !== requestSequence) return;

        // A deletion may have removed the last row on this page.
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

const handleSearchButtonClick = () => {
    getData(1);
};

const handleLocationChange = (value) => {
    filterData.value.locations = value;
    handleClearSelection();
    getData(1);
};

const refreshData = () => {
    getData(currentPage.value);
};

const handleFiltersReset = () => {
    filterData.value.search = null;
    filterData.value.source = null;
    filterData.value.locations = [];
    locationFilterKey.value++;
    handleClearSelection();
    handleSearchButtonClick();
}


const handlePageSizeChange = (newPerPage) => {
    perPage.value = newPerPage;
    handleSearchButtonClick();
};

const renderRequestedPage = (url) => {
    if (!url) return;

    const urlObj = new URL(url, window.location.origin);
    getData(urlObj.searchParams.get('page') ?? 1);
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


const getItemOptions = (itemUuid = null) => {
    const payload = itemUuid ? { item_uuid: itemUuid } : {}; // Conditionally add itemUuid to payload
    isModalLoading.value = true
    axios.post(props.routes.item_options, payload)
        .then((response) => {
            itemOptions.value = response.data;
            // console.log(itemOptions.value);

        }).catch((error) => {
            handleModalClose();
            handleErrorResponse(error);
        }).finally(() => {
            isModalLoading.value = false
        })
}


const handleErrorResponse = (error) => {
    if (error.response) {
        console.log(error.response.data);

        const data = error.response.data;

        // Prefer the same structure the success flow already uses
        if (data.messages) {
            const messages = { ...data.messages };

            // In local/dev, optionally append debug details
            if (data.debug?.message) {
                messages.error = [
                    ...(messages.error || []),
                    data.debug.message,
                ];
            }

            showNotification('error', messages);
            return;
        }

        // Validation-style fallback
        if (data.errors) {
            showNotification('error', { error: Object.values(data.errors).flat() });
            return;
        }

        showNotification('error', { error: [error.message] });
    } else if (error.request) {
        showNotification('error', { error: [trans('No response received from the server.')] });
        console.log(error.request);
    } else {
        showNotification('error', { error: [error.message] });
        console.log(error.message);
    }
};

const handleSelectPageItems = () => {
    if (selectPageItems.value) {
        selectedItems.value = data.value.data
            .filter(item => item.can_delete_target)
            .map(item => item.user_uuid);
    } else {
        selectedItems.value = [];
    }
};



const handleClearSelection = () => {
    selectedItems.value = [],
        selectPageItems.value = false;
    selectAll.value = false;
}

const handleModalClose = () => {
    showCreateModal.value = false;
    showUpdateModal.value = false;
    showDeleteConfirmationModal.value = false;
    bulkUpdateModalTrigger.value = false;
}

const hideNotification = () => {
    notificationShow.value = false;
    notificationType.value = null;
    notificationMessages.value = null;
}

const showNotification = (type, messages = null) => {
    notificationType.value = type;
    notificationMessages.value = messages;
    notificationShow.value = true;
}


onMounted(async () => {
    getData();
    if (props.permissions.location_view) {
        try {
            const response = await axios.get(props.routes.locations);
            locations.value = response.data;
        } catch (error) {
            if (!isUnmounted) handleErrorResponse(error);
        }
    }
});

onUnmounted(() => {
    isUnmounted = true;
    activeRequest?.abort();
});

registerLicense('Ngo9BigBOggjHTQxAR8/V1NAaF5cWWdCf1FpRmJGdld5fUVHYVZUTXxaS00DNHVRdkdnWX5eeHVSQ2hYUkB3WEI=');

</script>

<style>
@import "@syncfusion/ej2-base/styles/tailwind.css";
@import "@syncfusion/ej2-vue-popups/styles/tailwind.css";
</style>
