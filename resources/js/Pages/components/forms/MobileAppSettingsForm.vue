<template>
    <Vueform ref="form$" :endpoint="false" @submit="save" @mounted="form => form.disableValidation()"
        :display-errors="false" :default="schema.values">
        <template #empty>
            <div class="lg:grid lg:grid-cols-12 lg:gap-x-5">
                <div class="px-2 py-6 sm:px-6 lg:col-span-3 lg:px-0 lg:py-0">
                    <FormTabs view="vertical">
                        <FormTab v-for="section in schema.sections" :key="section.name" :name="section.name"
                            :label="section.label" :elements="tabElements(section)" />
                    </FormTabs>
                </div>

                <div
                    class="sm:px-6 lg:col-span-9 shadow sm:rounded-md space-y-6 text-gray-600 bg-gray-50 px-4 py-6 sm:p-6">
                    <FormElements>
                        <template v-for="section in schema.sections" :key="section.name">
                            <StaticElement :name="`${section.name}_header`" tag="h4" :content="section.label"
                                :description="section.description" />

                            <template v-for="field in section.fields" :key="field.name">
                                <SelectElement v-if="field.type === 'select'" :name="field.name" :label="field.label"
                                    :items="field.items" value-prop="value" label-prop="label" :native="false"
                                    :can-clear="false" :can-deselect="false" :search="field.items.length > 8"
                                    :strict="false" :description="field.description" :disabled="field.disabled"
                                    :columns="columns(field)" />

                                <ToggleElement v-else-if="field.type === 'toggle'" :name="field.name"
                                    :text="field.label" :description="field.description"
                                    :disabled="field.disabled" :columns="columns(field)" />

                                <ListElement v-else-if="field.type === 'pages'" :name="field.name" :label="field.label"
                                    :description="field.description" :sort="true" :initial="0"
                                    :add-text="$t('Add page')">
                                    <template #default="{ index }">
                                        <ObjectElement :name="index">
                                            <TextElement name="title" :placeholder="$t('Title')" :floating="false"
                                                :columns="{ sm: { container: 4 } }" />
                                            <TextElement name="url" placeholder="https://" :floating="false"
                                                :columns="{ sm: { container: 8 } }" />
                                        </ObjectElement>
                                    </template>
                                </ListElement>

                                <ListElement v-else-if="field.type === 'codecs'" :name="field.name"
                                    :label="field.label" :description="field.description" :sort="true"
                                    :controls="{ add: false, remove: false }">
                                    <template #default="{ index }">
                                        <ObjectElement :name="index">
                                            <HiddenElement name="name" />
                                            <ToggleElement name="enabled" :text="codecName(field.name, index)" />
                                        </ObjectElement>
                                    </template>
                                </ListElement>

                                <TextElement v-else :name="field.name" :label="field.label"
                                    :input-type="inputType(field)" :placeholder="placeholder(field)"
                                    :description="field.description" :disabled="field.disabled" :floating="false"
                                    :autocomplete="field.type === 'secret' ? 'new-password' : 'off'"
                                    :columns="columns(field)" />
                            </template>

                            <GroupElement :name="`${section.name}_button_container`" />
                            <ButtonElement :name="`${section.name}_submit`" :button-label="$t('Save')"
                                :submits="true" :loading="busy" align="right" />
                        </template>
                    </FormElements>
                </div>
            </div>
        </template>
    </Vueform>
</template>

<script setup>
import { ref } from 'vue'
import axios from 'axios'
import { trans } from '@i18n'
import { clearServerFormErrors, showServerFormErrors } from '../../../composables/serverFormErrors.js'

const props = defineProps({
    schema: Object,
    url: String,
})
const emit = defineEmits(['saved', 'error'])
const form$ = ref(null)
const busy = ref(false)

// Like the other tabbed forms, every tab ends with a Save button. Each one saves the whole screen.
const tabElements = (section) => [
    `${section.name}_header`,
    ...section.fields.map(field => field.name),
    `${section.name}_button_container`,
    `${section.name}_submit`,
]

const columns = (field) => ({ sm: { container: field.columns ?? 12 } })
const inputType = (field) => ({ secret: 'password', number: 'number', url: 'url' }[field.type] ?? 'text')
const placeholder = (field) => field.type === 'secret' && field.saved
    ? trans('Leave blank to keep the current value')
    : field.placeholder
const codecName = (name, index) => form$.value?.el$(name)?.value?.[index]?.name ?? ''

const sectionOf = (key) => props.schema.sections.find(section =>
    section.fields.some(field => field.name === key.split('.')[0]))?.name

const save = async () => {
    const form = form$.value
    clearServerFormErrors(form)
    busy.value = true
    try {
        const response = await axios.put(props.url, form.data)
        emit('saved', response.data.messages)
    } catch (error) {
        showServerFormErrors(error.response, form)
        // Open the section that holds the first error so it is visible.
        const first = Object.keys(error.response?.data?.errors ?? {}).map(sectionOf).find(Boolean)
        if (first) form.tabs$?.goTo?.(first)
        emit('error', error)
    } finally {
        busy.value = false
    }
}
</script>
