<template>
    <Vueform ref="form$" :endpoint="false" @submit="save" @mounted="form => form.disableValidation()"
        :display-errors="false">
        <StaticElement name="intro">
            <p class="text-sm text-gray-600">
                {{ $t('Applies to :count selected account(s). Accounts that haven’t set up the chosen app are skipped. Existing users keep their app.', { count: domains.length }) }}
            </p>
        </StaticElement>
        <SelectElement name="provider" :label="$t('App for new users')" :items="items" value-prop="value"
            label-prop="label" default="inherit" :native="false" :can-clear="false" :can-deselect="false" />
        <GroupElement name="button_container" />
        <ButtonElement name="cancel" :button-label="$t('Cancel')" :secondary="true" :disabled="busy"
            @click="emit('close')" :columns="{ container: 6 }" />
        <ButtonElement name="submit" :button-label="$t('Apply')" :submits="true" :loading="busy" align="right"
            :columns="{ container: 6 }" />
    </Vueform>
</template>

<script setup>
import { computed, ref } from 'vue'
import axios from 'axios'
import { trans } from '@i18n'
import { clearServerFormErrors, showServerFormErrors } from '../../../composables/serverFormErrors.js'

const props = defineProps({ domains: Array, providers: Array, url: String })
const emit = defineEmits(['saved', 'close', 'error'])
const form$ = ref(null)
const busy = ref(false)

const items = computed(() => [
    { value: 'inherit', label: trans('System default') },
    ...props.providers.map(provider => ({ value: provider.key, label: provider.label })),
])

const save = async () => {
    const form = form$.value
    clearServerFormErrors(form)
    busy.value = true
    try {
        const response = await axios.put(props.url, {
            domain_uuids: props.domains,
            provider: form.data.provider === 'inherit' ? null : form.data.provider,
        })
        emit('saved', response.data.messages)
    } catch (error) {
        showServerFormErrors(error.response, form)
        emit('error', error)
    } finally {
        busy.value = false
    }
}
</script>
