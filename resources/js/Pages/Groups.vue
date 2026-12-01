<template>
    <MainLayout />

    <div class="m-3">
        <DataTable @search-action="handleSearchButtonClick" @reset-filters="handleFiltersReset">
            <template #title>{{ $t('Group Manager') }}</template>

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
            </template>

            <template #action>
                <button v-if="permissions.create" type="button" @click.prevent="handleCreateButtonClick()"
                    class="rounded-md bg-indigo-600 px-2.5 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">
                    {{ $t('Create') }}
                </button>

                <a v-if="permissions.domain_groups_view" type="button" href="/domain-groups"
                    class="rounded-md bg-white px-2.5 py-1.5 ml-2 sm:ml-4 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                    {{ $t('Domain Groups') }}
                </a>


            </template>

            <template #navigation>
                <Paginator :previous="data.prev_page_url" :next="data.next_page_url" :from="data.from" :to="data.to"
                    :total="data.total" :currentPage="data.current_page" :lastPage="data.last_page" :links="data.links"
                    @pagination-change-page="renderRequestedPage" :bulk-actions="bulkActions"
                    @bulk-action="handleBulkActionRequest" :has-selected-items="selectedItems.length > 0" />
            </template>
            <template #table-header>

                <TableColumnHeader
                    class="flex whitespace-nowrap px-4 py-3.5 text-left text-sm font-semibold text-gray-900 items-center justify-start"
                    field="group_name" :sort-order="sortData.order" :sorted-field="sortData.name"
                    @sort="handleSortRequest">
                    <input v-if="permissions.destroy" type="checkbox" v-model="selectPageItems" @change="handleSelectPageItems" @click.stop
                        class="h-4 w-4 rounded border-gray-300 text-indigo-600">
                    <span class="pl-4">{{ $t('Name') }}</span>
                </TableColumnHeader>

                <TableColumnHeader :header="$t('Level')" class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900"
                    field="group_level" :sort-order="sortData.order" :sorted-field="sortData.name"
                    @sort="handleSortRequest" />
                <TableColumnHeader :header="$t('Permissions')" class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900"
                    field="permissions_count" :sort-order="sortData.order" :sorted-field="sortData.name"
                    @sort="handleSortRequest" />
                <TableColumnHeader :header="$t('Members')" class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900"
                    field="user_groups_count" :sort-order="sortData.order" :sorted-field="sortData.name"
                    @sort="handleSortRequest" />
                <TableColumnHeader :header="$t('Description')" class="px-2 py-3.5 text-left text-sm font-semibold text-gray-900"
                    field="group_description" :sort-order="sortData.order" :sorted-field="sortData.name"
                    @sort="handleSortRequest" />
                <TableColumnHeader header="" class="px-2 py-3.5 text-right text-sm font-semibold text-gray-900"
                    :sortable="false" />
            </template>

            <template v-if="selectPageItems" v-slot:current-selection>
                <td colspan="6">
                    <div class="text-sm text-center m-2">
                        <span class="font-semibold ">{{ $t(':count selected', { count: selectedItems.length }) }}</span>
                        <button v-if="!selectAll && selectedItems.length != data.total"
                            class="text-blue-500 rounded py-2 px-2 hover:bg-blue-200  hover:text-blue-500 focus:outline-none focus:ring-1 focus:bg-blue-200 focus:ring-blue-300 transition duration-500 ease-in-out"
                            @click="handleSelectAll">
                            {{ $t('Select all') }}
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
                <tr v-for="row in data.data" :key="row.group_uuid">
                    <TableField class="whitespace-nowrap px-4 py-2 text-sm text-gray-500" :text="row.group_uuid">
                        <div class="flex items-center">
                            <input v-if="(permissions.destroy && row.can_manage) || (permissions.create && row.can_clone)" v-model="selectedItems" type="checkbox" name="action_box[]"
                                :value="row.group_uuid" class="h-4 w-4 rounded border-gray-300 text-indigo-600">
                            <div class="ml-9"
                                :class="{ 'cursor-pointer hover:text-gray-900': permissions.update && row.can_manage }"
                                @click="permissions.update && row.can_manage && handleEditButtonClick(row.group_uuid)">
                                <span class="flex items-center">
                                    {{ row.group_name }}
                                </span>
                            </div>
                        </div>
                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-500">
                        <Badge :text="row.group_level" backgroundColor="bg-indigo-100" textColor="text-indigo-700"
                            ringColor="ring-indigo-400/20" class="px-2 py-1 text-xs font-semibold" />
                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-500">
                        <a v-if="permissions.view_permissions" :href="`/groups/${row.group_uuid}/permissions`"
                            class="inline-block rounded bg-white px-2 py-1 text-sm text-gray-600 shadow-sm hover:text-gray-900">
                            {{ $t('Permissions (:count)', { count: row.permissions_count }) }}
                        </a>
                        <span v-else>{{ row.permissions_count }}</span>

                    </TableField>

                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-500">
                        <button v-if="permissions.members" type="button"
                            @click="handleMembersButtonClick(row)"
                            class="inline-block rounded bg-white px-2 py-1 text-sm text-gray-600 shadow-sm hover:text-gray-900">
                            {{ $t('Members (:count)', { count: row.user_groups_count }) }}
                        </button>
                        <span v-else>
                            {{ row.user_groups_count }}
                        </span>

                    </TableField>


                    <TableField class="whitespace-nowrap px-2 py-2 text-sm text-gray-500" :text="row.group_description" />


                    <TableField class="whitespace-nowrap px-2 py-1 text-sm text-gray-500">
                        <template #action-buttons>
                            <div class="flex items-center whitespace-nowrap justify-end">
                                <ejs-tooltip v-if="permissions.update && row.can_manage" :content="$t('Edit')" position='TopCenter'
                                    target="#destination_tooltip_target">
                                    <div id="destination_tooltip_target">
                                        <PencilSquareIcon @click="handleEditButtonClick(row.group_uuid)"
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />

                                    </div>
                                </ejs-tooltip>

                                <ejs-tooltip v-if="permissions.create && row.can_clone" :content="$t('Clone')" position='TopCenter'
                                    target="#clone_tooltip_target">
                                    <div id="clone_tooltip_target">
                                        <DocumentDuplicateIcon @click="handleSingleItemCloneRequest(row.group_uuid)"
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />
                                    </div>
                                </ejs-tooltip>

                                <ejs-tooltip v-if="permissions.destroy && row.can_manage" :content="$t('Delete')"
                                    position='TopCenter' target="#delete_tooltip_target">
                                    <div id="delete_tooltip_target">
                                        <TrashIcon @click="handleSingleItemDeleteRequest(row.group_uuid)"
                                            class="h-9 w-9 transition duration-500 ease-in-out py-2 rounded-full text-gray-400 hover:bg-gray-200 hover:text-gray-600 active:bg-gray-300 active:duration-150 cursor-pointer" />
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

    <CreatePermissionGroupForm :show="showCreateModal" :options="itemOptions" :loading="isModalLoading"
        @close="showCreateModal = false" @error="handleErrorResponse" @success="showNotification"
        @refresh-data="refreshCurrentPage" />

    <UpdatePermissionGroupForm :show="showUpdateModal" :options="itemOptions" :loading="isModalLoading"
        @close="showUpdateModal = false" @error="handleErrorResponse" @success="showNotification"
        @refresh-data="refreshCurrentPage" />

    <GroupMembersModal :show="showMembersModal" :group="selectedMembersGroup" :routes="routes"
        @close="handleMembersModalClose" @error="handleErrorResponse" @success="showNotification"
        @count-changed="handleMemberCountChanged" />

    <ConfirmationModal :show="showConfirmationModal" @close="handleModalClose"
        @confirm="confirmAction" :header="confirmationHeader"
        :text="confirmationText"
        :confirm-button-label="confirmationButtonLabel" :cancel-button-label="$t('Cancel')" />

    <Notification :show="notificationShow" :type="notificationType" :messages="notificationMessages"
        @update:show="hideNotification" />
</template>

<script setup>
import { trans } from '@i18n';
import { computed, onMounted, ref } from "vue";
import axios from 'axios';
import DataTable from "./components/general/DataTable.vue";
import TableColumnHeader from "./components/general/TableColumnHeader.vue";
import TableField from "./components/general/TableField.vue";
import Paginator from "./components/general/Paginator.vue";
import ConfirmationModal from "./components/modal/ConfirmationModal.vue";
import Loading from "./components/general/Loading.vue";
import { registerLicense } from '@syncfusion/ej2-base';
import { MagnifyingGlassIcon, TrashIcon, PencilSquareIcon } from "@heroicons/vue/24/solid";
import { DocumentDuplicateIcon } from "@heroicons/vue/24/outline";
import { TooltipComponent as EjsTooltip } from "@syncfusion/ej2-vue-popups";
import MainLayout from "../Layouts/MainLayout.vue";
import UpdatePermissionGroupForm from "./components/forms/UpdatePermissionGroupForm.vue"
import CreatePermissionGroupForm from "./components/forms/CreatePermissionGroupForm.vue"
import GroupMembersModal from "./components/modal/GroupMembersModal.vue";
import Notification from "./components/notifications/Notification.vue";
import Badge from "@generalComponents/Badge.vue";



const loading = ref(false)
const isModalLoading = ref(false)
const currentPage = ref(1);
const selectAll = ref(false);
const selectedItems = ref([]);
const selectPageItems = ref(false);
const showCreateModal = ref(false);
const showUpdateModal = ref(false);
const showMembersModal = ref(false);
const selectedMembersGroup = ref(null);
const showConfirmationModal = ref(false);
const confirmAction = ref(null);
const confirmationHeader = ref(trans('Are you sure?'));
const confirmationText = ref('');
const confirmationButtonLabel = ref(trans('Continue'));
const notificationType = ref(null);
const notificationMessages = ref(null);
const notificationShow = ref(false);

const props = defineProps({
    routes: Object,
    pagination: Object,
    permissions: Object,
});

const routes = props.routes;
const permissions = props.permissions;
const perPage = ref(props.pagination?.per_page);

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
    search: null,
});

const sortData = ref({
    name: 'group_name',
    order: 'asc',
});

const itemOptions = ref({})

const bulkActions = computed(() => {
    const actions = [];

    if (permissions.create) {
        actions.push({
            id: 'clone',
            label: trans('Clone'),
            icon: 'DocumentDuplicateIcon',
        });
    }

    if (permissions.destroy) {
        actions.push({
            id: 'bulk_delete',
            label: trans('Delete'),
            icon: 'TrashIcon'
        });
    }

    return actions;
});

onMounted(() => getData());


const handleEditButtonClick = (itemUuid) => {
    showUpdateModal.value = true
    getItemOptions(itemUuid);
}

const handleMembersButtonClick = (group) => {
    selectedMembersGroup.value = group;
    showMembersModal.value = true;
};

const handleMembersModalClose = () => {
    showMembersModal.value = false;
    selectedMembersGroup.value = null;
};

const handleMemberCountChanged = ({ group_uuid, count }) => {
    data.value.data = data.value.data.map(group => {
        if (group.group_uuid !== group_uuid) return group;

        return {
            ...group,
            user_groups_count: count,
        };
    });
};

const handleSingleItemDeleteRequest = (uuid) => {
    showConfirmation({
        header: trans('Confirm Deletion'),
        text: trans('This action will permanently delete the selected group. Are you sure you want to proceed?'),
        button: trans('Delete'),
        action: () => executeBulkDelete([uuid]),
    });
};

const handleSingleItemCloneRequest = (uuid) => {
    showConfirmation({
        header: trans('Clone Group'),
        text: trans('Clone this group and all of its permissions?'),
        button: trans('Clone'),
        action: () => executeClone([uuid]),
    });
};

const executeBulkDelete = (items = selectedItems.value) => {
    axios.post(routes.bulk_delete, { items })
        .then((response) => {
            handleModalClose();
            showNotification('success', response.data.messages);
            refreshCurrentPage();
        })
        .catch((error) => {
            handleModalClose();
            handleErrorResponse(error);
        });
}

const handleBulkActionRequest = (action) => {
    if (action === 'bulk_delete') {
        showConfirmation({
            header: trans('Confirm Deletion'),
            text: trans('This action will permanently delete the selected group(s). Are you sure you want to proceed?'),
            button: trans('Delete'),
            action: () => executeBulkDelete(),
        });
    }

    if (action === 'clone') {
        if (selectedItems.value.length !== 1) {
            showNotification('error', { clone: [trans('Select exactly one group to clone.')] });
            return;
        }

        showConfirmation({
            header: trans('Clone Group'),
            text: trans('Clone the selected group and all of its permissions?'),
            button: trans('Clone'),
            action: () => executeClone(),
        });
    }

}

const showConfirmation = ({ header, text, button, action }) => {
    confirmationHeader.value = header;
    confirmationText.value = text;
    confirmationButtonLabel.value = button;
    confirmAction.value = action;
    showConfirmationModal.value = true;
};

const executeClone = (items = selectedItems.value) => {
    axios.post(routes.clone, { items })
        .then((response) => {
            handleModalClose();
            showNotification('success', response.data.messages);
            refreshCurrentPage();
        })
        .catch((error) => {
            handleModalClose();
            handleErrorResponse(error);
        });
};

const handleCreateButtonClick = () => {
    showCreateModal.value = true
    isModalLoading.value = true
    getItemOptions();
}

const handleSelectAll = () => {
    axios.post(routes.select_all, { filter: filterData.value, action: 'delete' })
        .then((response) => {
            selectedItems.value = response.data.items;
            selectAll.value = true;
            showNotification('success', response.data.messages);

        }).catch((error) => {
            handleClearSelection();
            handleErrorResponse(error);
        });

};



const getData = (page = 1) => {
    loading.value = true;
    currentPage.value = Number(page) || 1;

    const sort = sortData.value.order === 'desc' ? `-${sortData.value.name}` : sortData.value.name;

    axios.get(routes.data_route, {
        params: {
            filter: filterData.value,
            page: currentPage.value,
            per_page: perPage.value,
            sort,
        }
    })
        .then((response) => {
            data.value = response.data;
            currentPage.value = response.data.current_page ?? currentPage.value;
            handleClearSelection();
        })
        .catch(handleErrorResponse)
        .finally(() => {
            loading.value = false;
        });
};

const handleSearchButtonClick = () => {
    getData(1);
};

const refreshCurrentPage = () => {
    getData(currentPage.value);
};

const handleSortRequest = ({ field, order }) => {
    sortData.value.name = field;
    sortData.value.order = order;
    getData(currentPage.value);
};

const handleFiltersReset = () => {
    filterData.value.search = null;
    getData(1);
}


const handlePageSizeChange = (newPerPage) => {
    perPage.value = newPerPage;
    getData(1);
};

const renderRequestedPage = (url) => {
    if (!url) return;
    const urlObj = new URL(url, window.location.origin);
    getData(urlObj.searchParams.get("page") ?? 1);
};


const getItemOptions = (itemUuid = null) => {
    const payload = itemUuid ? { item_uuid: itemUuid } : {}; // Conditionally add itemUuid to payload
    isModalLoading.value = true
    axios.post(routes.item_options, payload)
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
        // The request was made and the server responded with a status code
        // that falls out of the range of 2xx
        // console.log(error.response.data);
        showNotification('error', error.response.data.errors || error.response.data.messages || { request: [error.message] });
    } else if (error.request) {
        // The request was made but no response was received
        // `error.request` is an instance of XMLHttpRequest in the browser and an instance of
        // http.ClientRequest in node.js
        showNotification('error', { request: [error.request] });
        console.log(error.request);
    } else {
        // Something happened in setting up the request that triggered an Error
        showNotification('error', { request: [error.message] });
        console.log(error.message);
    }
}

const handleSelectPageItems = () => {
    selectedItems.value = selectPageItems.value
        ? data.value.data.filter(item => item.can_manage).map(item => item.group_uuid)
        : [];
};



const handleClearSelection = () => {
    selectedItems.value = [];
    selectPageItems.value = false;
    selectAll.value = false;
}

const handleModalClose = () => {
    showCreateModal.value = false;
    showUpdateModal.value = false;
    showConfirmationModal.value = false;
    confirmAction.value = null;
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


registerLicense('Ngo9BigBOggjHTQxAR8/V1NAaF5cWWdCf1FpRmJGdld5fUVHYVZUTXxaS00DNHVRdkdnWX5eeHVSQ2hYUkB3WEI=');

</script>

<style>
@import "@syncfusion/ej2-base/styles/tailwind.css";
@import "@syncfusion/ej2-vue-popups/styles/tailwind.css";
</style>
