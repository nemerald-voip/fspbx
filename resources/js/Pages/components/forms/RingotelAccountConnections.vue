<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h4 class="font-bold form-text-h4-mobile md:form-text-h4">{{ $t('Connections') }}</h4>
            <button type="button" @click="openCreate"
                class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                {{ $t('Add connection') }}
            </button>
        </div>

        <div v-if="options.connections.length" class="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-4 py-2 text-left font-semibold text-gray-900">{{ $t('Name') }}</th>
                        <th scope="col" class="px-2 py-2 text-left font-semibold text-gray-900">{{ $t('Domain/Port') }}</th>
                        <th scope="col" class="px-4 py-2"><span class="sr-only">{{ $t('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <tr v-for="connection in options.connections" :key="connection.id">
                        <th scope="row" class="px-4 py-2 text-left font-medium text-gray-900">{{ connection.name }}</th>
                        <td class="px-2 py-2 text-gray-900">{{ connection.address }}</td>
                        <td class="whitespace-nowrap px-4 py-2 text-right">
                            <button type="button" @click="openEdit(connection)"
                                class="rounded-md bg-white px-2.5 py-1 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                                {{ $t('Edit') }}
                            </button>
                            <button type="button" @click="deleting = connection"
                                class="ml-2 rounded-md bg-white px-2.5 py-1 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">
                                {{ $t('Delete') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="text-sm text-gray-600">
            {{ $t('No connections yet. Add one so app users can reach the phone system.') }}
        </p>
    </div>

    <AddEditItemModal customClass="sm:max-w-3xl" :show="creating" :header="$t('Create a Connection')"
        @close="creating = false">
        <template #modal-body>
            <CreateRingotelConnectionForm :options="options" :errors="errors" :is-submitting="busy"
                @submit="createConnection" @cancel="creating = false" />
        </template>
    </AddEditItemModal>

    <AddEditItemModal customClass="sm:max-w-3xl" :show="!!editing" :header="$t('Edit Connection')"
        @close="editing = null">
        <template #modal-body>
            <UpdateRingotelConnectionForm v-if="editing" :options="options" :errors="errors"
                :selected-connection="editing" :is-submitting="busy" @submit="updateConnection"
                @cancel="editing = null" />
        </template>
    </AddEditItemModal>

    <ConfirmationModal :show="!!deleting" :header="$t('Delete connection')"
        :text="$t('Delete the connection :name from Ringotel?', { name: deleting?.name ?? '' })"
        :confirm-button-label="$t('Delete')" :cancel-button-label="$t('Cancel')" :loading="busy"
        @close="deleting = null" @confirm="deleteConnection" />
</template>

<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'
import AddEditItemModal from '../modal/AddEditItemModal.vue'
import ConfirmationModal from '../modal/ConfirmationModal.vue'
import CreateRingotelConnectionForm from './CreateRingotelConnectionForm.vue'
import UpdateRingotelConnectionForm from './UpdateRingotelConnectionForm.vue'

const props = defineProps({ options: Object })
const emit = defineEmits(['notify', 'error', 'refresh', 'deleted'])

const creating = ref(false)
const editing = ref(null)
const deleting = ref(null)
const createdId = ref(null)
const errors = ref(null)
const busy = ref(false)

const openCreate = () => {
    errors.value = null
    creating.value = true
}

const openEdit = (connection) => {
    errors.value = null
    editing.value = connection
}

// A new connection opens for editing once the refreshed list includes it.
watch(() => props.options.connections, (connections) => {
    const created = createdId.value && connections.find(connection => connection.id === createdId.value)
    if (created) {
        createdId.value = null
        openEdit(created)
    }
})

const request = async (method, url, data) => {
    if (busy.value) return null
    busy.value = true
    errors.value = null
    try {
        const response = await axios({ method, url, data })
        emit('notify', 'success', response.data.messages)
        return response
    } catch (error) {
        errors.value = error.response?.data?.errors ?? null
        emit('error', error)
        return null
    } finally {
        busy.value = false
    }
}

const createConnection = async (form) => {
    const response = await request('post', props.options.routes.create_connection, form)
    if (!response) return
    creating.value = false
    createdId.value = response.data.conn_id
    emit('refresh')
}

const updateConnection = async (form) => {
    if (!await request('put', props.options.routes.update_connection, form)) return
    editing.value = null
    emit('refresh')
}

const deleteConnection = async () => {
    const connection = deleting.value
    const response = await request('post', props.options.routes.delete_connection, {
        org_id: connection.accountId ?? props.options.orgId,
        conn_id: connection.id,
    })
    deleting.value = null
    if (response) emit('deleted', connection.id)
}
</script>
