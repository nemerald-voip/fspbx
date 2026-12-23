<template>
    <Vueform ref="form$" :endpoint="false" @submit="save" @mounted="form => form.disableValidation()"
        :display-errors="false" :default="defaults">
        <StaticElement name="header" tag="h4" :content="$t('Organization')" />
        <TextElement name="organization_name" :label="$t('Organization Name')" :floating="false" :columns="half" />
        <SelectElement name="package" :label="$t('Package')" :items="options.packages" value-prop="value"
            label-prop="name" :native="false" :can-clear="false" :can-deselect="false" :strict="false"
            :description="$t('Choose a package to set available features.')" :columns="half" />
        <ToggleElement name="dont_send_user_credentials" :text="$t('Secure User Credentials')"
            :description="$t('When enabled, users will receive a one-time link to access their app password instead of plain text.')" />

        <StaticElement name="fixed_details">
            <div class="space-y-3 border-y border-gray-200 py-4 text-sm">
                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                    <div>
                        <dt class="text-gray-500">{{ $t('Organization domain') }}</dt>
                        <dd class="font-medium text-gray-900">{{ options.organization.domain }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">{{ $t('Region') }}</dt>
                        <dd class="font-medium text-gray-900">{{ region }}</dd>
                    </div>
                </dl>
                <p class="text-gray-500">{{ $t('The domain and region can’t be changed after setup.') }}</p>
            </div>
        </StaticElement>

        <GroupElement name="button_container" />
        <ButtonElement name="remove" :button-label="$t('Remove Ringotel')" :secondary="true"
            button-class="!text-red-700" :disabled="busy" @click="emit('remove')" :columns="{ container: 6 }" />
        <ButtonElement name="submit" :button-label="$t('Save')" :submits="true" :loading="busy" align="right"
            :columns="{ container: 6 }" />
    </Vueform>
</template>

<script setup>
import { computed, ref } from 'vue'
import axios from 'axios'
import { clearServerFormErrors, showServerFormErrors } from '../../../composables/serverFormErrors.js'

const props = defineProps({ options: Object, url: String })
const emit = defineEmits(['saved', 'remove', 'error'])
const form$ = ref(null)
const busy = ref(false)
const half = { sm: { container: 6 } }

const organization = props.options.organization
const defaults = {
    organization_name: organization.name,
    package: String(organization.packageid),
    dont_send_user_credentials: organization.params?.hidePassInEmail === 'true',
}

const region = computed(() => props.options.regions
    .find(item => String(item.value) === String(props.options.organization.region))?.name
    ?? props.options.organization.region)

const save = async () => {
    const form = form$.value
    clearServerFormErrors(form)
    busy.value = true
    try {
        const response = await axios.put(props.url, {
            ...form.data,
            organization_id: organization.id,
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
