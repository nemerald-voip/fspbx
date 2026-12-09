<template>
    <MainLayout />
    <div class="m-3">
        <DataTable @search-action="load()" @reset-filters="resetSearch">
            <template #title>{{ $t('Dialplan Templates') }}</template>
            <template #subtitle>{{ $t('Templates used when creating an account. Custom templates take precedence over matching defaults.') }}</template>
            <template #action>
                <button v-if="permissions.manage" class="primary" @click="openEditor('create')">{{ $t('Create custom template') }}</button>
            </template>
            <template #filters>
                <input v-model="search" type="search" :aria-label="$t('Template Name')" :placeholder="$t('Template Name')"
                    class="mr-3 rounded-md border-gray-300 text-sm" @keyup.enter="load()" />
            </template>
            <template #navigation>
                <Paginator v-if="page" :previous="page.prev_page_url" :next="page.next_page_url" :from="page.from"
                    :to="page.to" :total="page.total" :current-page="page.current_page" :last-page="page.last_page"
                    :links="page.links" @pagination-change-page="load" />
            </template>
            <template #table-header>
                <th scope="col">{{ $t('Order') }}</th><th scope="col">{{ $t('Template Name') }}</th><th scope="col">{{ $t('Type') }}</th>
                <th scope="col"><span class="sr-only">{{ $t('Actions') }}</span></th>
            </template>
            <template #table-body>
                <tr v-for="row in page?.data" :key="row.uuid">
                    <td>{{ row.dialplan_order }}</td>
                    <td><button class="link" @click="openEditor(row.type === 'default' ? 'view' : 'edit', row)">{{ row.name }}</button></td>
                    <td>{{ row.type === 'default' ? $t('Default') : $t('Custom') }}</td>
                    <td class="text-right">
                        <button v-if="row.type === 'default'" class="link" @click="openEditor('create', row)">{{ $t('Customize') }}</button>
                        <button v-else class="font-medium text-red-700" @click="deleting = row">{{ $t('Delete') }}</button>
                    </td>
                </tr>
            </template>
            <template #empty><p v-if="page?.total === 0" class="p-4 text-sm">{{ $t('No templates found.') }}</p></template>
        </DataTable>
        <p v-if="error && !editor" role="alert" class="px-6 text-sm text-red-700">{{ error }}</p>
    </div>

    <Dialog v-if="editor" :open="true" class="relative z-50" @close="close">
        <div class="fixed inset-0 bg-gray-500/75" aria-hidden="true" />
        <div class="fixed inset-0 overflow-y-auto p-4 sm:p-8">
            <DialogPanel class="mx-auto max-w-4xl rounded-lg bg-white p-6 shadow-xl">
                <DialogTitle class="mb-4 font-semibold">{{ title }}</DialogTitle>
                <Vueform ref="form" :default="editor.values" :endpoint="false" :display-errors="false"
                    @mounted="instance => instance.disableValidation()" @submit="save">
                    <TextElement name="name" :label="$t('Template Name')" :readonly="editor.mode === 'view'" />
                    <TextElement name="dialplan_order" input-type="number" :label="$t('Order')" :readonly="editor.mode === 'view'" />
                    <TextareaElement name="content" :label="$t('Dialplan XML')" :rows="18"
                        :readonly="editor.mode === 'view'" :add-class="{ input: 'font-mono text-sm' }" />
                    <div class="col-span-12 flex justify-end gap-4">
                        <button type="button" class="link" @click="close">{{ $t('Close') }}</button>
                        <button v-if="editor.mode !== 'view'" class="primary" type="submit" :disabled="busy">{{ $t('Save') }}</button>
                    </div>
                </Vueform>
                <p v-if="error" role="alert" class="mt-2 text-sm text-red-700">{{ error }}</p>
            </DialogPanel>
        </div>
    </Dialog>
    <ConfirmationModal :show="!!deleting" :header="$t('Delete custom template')" :text="deleting?.name"
        :confirm-button-label="$t('Delete')" :cancel-button-label="$t('Cancel')" @close="deleting = null" @confirm="remove" />
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { trans } from '@i18n';
import axios from 'axios';
import MainLayout from '../Layouts/MainLayout.vue';
import DataTable from './components/general/DataTable.vue';
import Paginator from './components/general/Paginator.vue';
import ConfirmationModal from './components/modal/ConfirmationModal.vue';

const props = defineProps({ routes: Object, permissions: Object });
const search = ref('');
const page = ref(null);
const editor = ref(null);
const deleting = ref(null);
const form = ref(null);
const busy = ref(false);
const error = ref('');
const title = computed(() => ({
    view: trans('Default template'), create: trans('Create custom template'), edit: trans('Edit custom template'),
})[editor.value?.mode]);

async function load(url = null) {
    error.value = '';
    try {
        const options = url ? {} : { params: { 'filter[name]': search.value || undefined } };
        page.value = (await axios.get(url || props.routes.data, options)).data;
    } catch (e) { error.value = e.response?.data?.message || trans('Unable to load templates.'); }
}

function resetSearch() {
    search.value = '';
    load();
}

function openEditor(mode, row = {}) {
    error.value = '';
    editor.value = {
        mode,
        url: row.url,
        baseKey: row.type === 'default' ? row.template_key : null,
        values: { name: row.name || '', dialplan_order: row.dialplan_order ?? null, content: row.content || '' },
    };
}

function close() {
    if (!busy.value) editor.value = null;
}

async function save(instance) {
    if (busy.value || editor.value.mode === 'view') return;
    busy.value = true;
    error.value = '';
    form.value.messageBag.clear();
    Object.values(form.value.elements$).forEach(el => el.messageBag?.clear());
    try {
        const data = { ...instance.requestData };
        if (editor.value.baseKey) data.base_template_key = editor.value.baseKey;
        if (editor.value.mode === 'edit') await axios.put(editor.value.url, data);
        else await axios.post(props.routes.store, data);
        editor.value = null;
        await load();
    } catch (e) {
        const errors = e.response?.data?.errors;
        if (errors) Object.entries(errors).forEach(([name, messages]) => form.value.el$(name)?.messageBag.append(messages[0]));
        else error.value = e.response?.data?.message || trans('Unable to save template.');
    } finally { busy.value = false; }
}

async function remove() {
    const row = deleting.value;
    deleting.value = null;
    if (!row) return;
    try { await axios.delete(row.url); await load(); }
    catch (e) { error.value = e.response?.data?.message || trans('Unable to delete template.'); }
}

onMounted(() => load());
</script>

<style scoped>
th, td { @apply px-4 py-3 text-sm; }
th { @apply text-left font-semibold text-gray-900; }
.link { @apply font-semibold text-indigo-600 hover:underline; }
.primary { @apply rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50; }
</style>
