<template>
    <TransitionRoot as="div" :show="show">
        <Dialog as="div" class="relative z-10" @close="emit('close')">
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
                            class="relative transform rounded-lg bg-white px-4 pb-4 pt-5 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-7xl sm:p-6">
                            <DialogTitle as="h3" class="mb-4 pr-8 text-base font-semibold leading-6 text-gray-900">
                                {{ header }}
                            </DialogTitle>

                            <div class="absolute right-0 top-0 pr-4 pt-4 sm:block">
                                <button type="button"
                                    class="rounded-md bg-white text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                                    @click="emit('close')">
                                    <span class="sr-only">{{ $t('Close') }}</span>
                                    <XMarkIcon class="h-6 w-6" aria-hidden="true" />
                                </button>
                            </div>

                            <Vueform ref="form$" :locale="formLocale" :endpoint="submitForm"
                                @mounted="form => form.disableValidation()" @success="handleSuccess"
                                @error="handleError" @response="handleResponse" :display-errors="false"
                                :default="defaultValues">
                                <template #empty>
                                    <div class="lg:grid lg:grid-cols-12 lg:gap-x-5">
                                        <div class="px-2 py-6 sm:px-6 lg:col-span-3 lg:px-0 lg:py-0">
                                            <FormTabs view="vertical">
                                                <FormTab name="settings" :label="$t('Settings')" :elements="[
                                                    'settings_header',
                                                    'name',
                                                    'dialplan_order',
                                                    'settings_button_container',
                                                    'settings_submit',
                                                ]" />
                                                <FormTab name="xml" :label="$t('XML Editor')" :elements="[
                                                    'xml_header',
                                                    'xml_editor',
                                                    'xml_button_container',
                                                    'xml_submit',
                                                ]" />
                                            </FormTabs>
                                        </div>

                                        <div
                                            class="sm:px-6 lg:col-span-9 shadow sm:rounded-md space-y-6 text-gray-600 bg-gray-50 px-4 py-6 sm:p-6">
                                            <FormElements>
                                                <StaticElement name="settings_header" tag="h4"
                                                    :content="$t('Template Settings')"
                                                    :description="settingsDescription" />

                                                <TextElement name="name" :label="$t('Template Name')"
                                                    :floating="false" :disabled="readOnly"
                                                    :columns="{ sm: { container: 6 } }" />

                                                <TextElement name="dialplan_order" input-type="number"
                                                    :label="$t('Order')" :info="$t('Lower numbers are checked first.')"
                                                    :floating="false" :disabled="readOnly"
                                                    :columns="{ sm: { container: 6 } }" />

                                                <GroupElement name="settings_button_container" />

                                                <ButtonElement name="settings_submit" :button-label="$t('Save')"
                                                    :submits="true" align="right" :conditions="[() => !readOnly]" />

                                                <StaticElement name="xml_header" tag="h4" :content="$t('XML Editor')"
                                                    :description="xmlDescription" />

                                                <StaticElement name="xml_editor">
                                                    <div>
                                                        <div class="mb-2 flex items-center justify-between gap-3">
                                                            <div class="text-sm font-medium text-gray-700">
                                                                {{ $t('Dialplan XML') }}
                                                            </div>
                                                            <select v-model="xmlEditorTheme" :aria-label="$t('Editor theme')"
                                                                class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                                <option value="chrome">{{ $t('Light') }}</option>
                                                                <option value="one_dark">{{ $t('Dark') }}</option>
                                                            </select>
                                                        </div>

                                                        <div class="overflow-hidden rounded-lg border border-gray-200 shadow-sm">
                                                            <AceEditor v-model="xmlEditorContent" lang="xml"
                                                                :theme="xmlEditorTheme"
                                                                :options="{ fontSize: 12, tabSize: 4, showPrintMargin: false, readOnly: readOnly }"
                                                                height="60vh" />
                                                        </div>

                                                        <div v-if="xmlEditorError" class="mt-2 text-sm text-red-600">
                                                            {{ xmlEditorError }}
                                                        </div>
                                                    </div>
                                                </StaticElement>

                                                <GroupElement name="xml_button_container" />

                                                <ButtonElement name="xml_submit" :button-label="$t('Save')"
                                                    :submits="true" align="right" :conditions="[() => !readOnly]" />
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
</template>

<script setup>
import { trans } from "@i18n";
import { computed, ref, watch } from "vue";
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from "@headlessui/vue";
import { XMarkIcon } from "@heroicons/vue/24/solid";
import AceEditor from "@generalComponents/AceEditor.vue";
import { useVueformLocale } from "../../../composables/useVueformLocale.js";

const formLocale = useVueformLocale();

const props = defineProps({
    show: Boolean,
    // view: read-only default template; create: new custom template (optionally from a default); edit: existing custom template.
    mode: {
        type: String,
        default: "create",
    },
    item: {
        type: Object,
        default: () => ({}),
    },
    header: {
        type: String,
        default: "",
    },
    storeRoute: {
        type: String,
        default: "",
    },
});

const emit = defineEmits(["close", "error", "success", "refresh-data"]);

const form$ = ref(null);
const xmlEditorTheme = ref("chrome");
const xmlEditorContent = ref("");
const xmlEditorError = ref(null);

const readOnly = computed(() => props.mode === "view");

const defaultValues = computed(() => ({
    name: props.item?.name ?? null,
    dialplan_order: props.item?.dialplan_order ?? null,
}));

const settingsDescription = computed(() => {
    if (readOnly.value) {
        return trans("Default templates are read-only. Customize one to create an editable copy.");
    }

    if (props.item?.base_template_key) {
        return trans("This custom template replaces the default when new accounts are created.");
    }

    return trans("Custom templates are added to new accounts when they are created.");
});

const xmlDescription = computed(() => readOnly.value
    ? trans("The FreeSWITCH XML this template adds to new accounts.")
    : trans("Edit the FreeSWITCH XML this template adds to new accounts."));

watch(() => [props.show, props.item], () => {
    xmlEditorContent.value = props.item?.content ?? "";
    xmlEditorError.value = null;
}, { immediate: true });

const submitForm = async (FormData, form$) => {
    if (readOnly.value) {
        return;
    }

    form$.messageBag.clear();
    Object.values(form$.elements$).forEach(clearErrorsRecursive);
    xmlEditorError.value = null;

    const requestData = { ...form$.requestData, content: xmlEditorContent.value };

    if (props.item?.base_template_key) {
        requestData.base_template_key = props.item.base_template_key;
    }

    if (props.mode === "edit") {
        return await form$.$vueform.services.axios.put(props.item.url, requestData);
    }

    return await form$.$vueform.services.axios.post(props.storeRoute, requestData);
};

function clearErrorsRecursive(el$) {
    el$.messageBag?.clear();

    if (el$.children$) {
        Object.values(el$.children$).forEach((childEl$) => {
            clearErrorsRecursive(childEl$);
        });
    }
}

const handleResponse = (response, form$) => {
    xmlEditorError.value = null;

    Object.values(form$.elements$).forEach((el$) => {
        clearErrorsRecursive(el$);
    });

    if (response.data?.errors) {
        Object.keys(response.data.errors).forEach((elName) => {
            const message = response.data.errors[elName][0];

            if (elName === "content") {
                xmlEditorError.value = message;
                return;
            }

            form$.el$(elName)?.messageBag.append(message);
        });
    }
};

const handleSuccess = (response) => {
    emit("success", "success", response.data.messages);
    emit("refresh-data");
    emit("close");
};

const handleError = (error, details, form$) => {
    form$.messageBag.clear();

    if (details.type === "submit") {
        emit("error", error);
        return;
    }

    form$.messageBag.append(trans("Could not submit form"));
};
</script>
