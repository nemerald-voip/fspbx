<template>
    <Vueform ref="form$" :endpoint="false" @submit="save" @mounted="form => form.disableValidation()"
        :display-errors="false" :default="defaults">
        <StaticElement name="header" tag="h4" :content="$t('Create a Ringotel organization')"
            :description="$t('You add a connection next.')" />
        <TextElement name="organization_name" :label="$t('Organization Name')" :floating="false" :columns="half" />
        <TextElement name="organization_domain" :label="$t('Unique Organization Domain')" :floating="false"
            :columns="half" />
        <SelectElement name="region" :label="$t('Region')" :items="options.regions" value-prop="value"
            label-prop="name" :native="false" :search="true" :can-clear="false" :can-deselect="false" :strict="false"
            :placeholder="$t('Select region')" :columns="half"
            :description="$t('Choose the region closest to your users location. You won\'t be able to change it later.')" />
        <SelectElement name="package" :label="$t('Package')" :items="options.packages" value-prop="value"
            label-prop="name" :native="false" :can-clear="false" :can-deselect="false" :strict="false"
            :placeholder="$t('Select package')" :columns="half"
            :description="$t('Choose a package to set available features.')" />
        <ToggleElement name="dont_send_user_credentials" :text="$t('Secure User Credentials')"
            :description="$t('When enabled, users will receive a one-time link to access their app password instead of plain text.')" />

        <GroupElement name="button_container" />
        <ButtonElement name="cancel" :button-label="$t('Back')" :secondary="true" :disabled="busy"
            @click="emit('cancel')" :columns="{ container: 6 }" />
        <ButtonElement name="submit" :button-label="$t('Create organization')" :submits="true" :loading="busy"
            align="right" :columns="{ container: 6 }" />
    </Vueform>
</template>

<script setup>
import { ref } from 'vue'
import axios from 'axios'
import { clearServerFormErrors, showServerFormErrors } from '../../../composables/serverFormErrors.js'

const props = defineProps({ options: Object, url: String })
const emit = defineEmits(['saved', 'cancel', 'error'])
const form$ = ref(null)
const busy = ref(false)
const half = { sm: { container: 6 } }

const settings = props.options.settings
const defaults = {
    organization_name: props.options.model.domain_description ?? '',
    organization_domain: settings.suggested_ringotel_domain ?? '',
    region: settings.organization_region ?? null,
    package: settings.package ?? null,
    dont_send_user_credentials: [true, 'true', 't', 1, '1'].includes(settings.dont_send_user_credentials),
}

const save = async () => {
    const form = form$.value
    clearServerFormErrors(form)
    busy.value = true
    try {
        const response = await axios.post(props.url, {
            ...form.data,
            domain_uuid: props.options.model.domain_uuid,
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
