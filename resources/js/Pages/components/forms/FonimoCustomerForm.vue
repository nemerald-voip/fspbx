<template>
    <div v-if="!initial" class="py-10 text-center text-sm text-gray-500">{{ $t('Loading...') }}</div>
    <template v-else>
        <Vueform ref="form$" :endpoint="false" @submit="save(false)" @mounted="form => form.disableValidation()"
            :display-errors="false" :columns="{ container: 12 }">
            <StaticElement name="intro" tag="h4"
                :content="initial.configured ? $t('Customer') : $t('Set up Fonimo for this account')" :conditions="inCustomer"
                :description="initial.configured ? '' : $t('Creates a Fonimo customer using your Fonimo settings.')" />
            <TextElement name="company_name" :conditions="inCustomer" :label="$t('Company name')" :default="settings.company_name"
                input-type="search" autocomplete="off" :floating="false" />
            <TextElement name="first_name" :conditions="inCustomer" :label="$t('First name')" :default="settings.first_name"
                input-type="search" autocomplete="off" :columns="half" :floating="false" />
            <TextElement name="last_name" :conditions="inCustomer" :label="$t('Last name')" :default="settings.last_name"
                input-type="search" autocomplete="off" :columns="half" :floating="false" />
            <TextElement name="company_email" :conditions="inCustomer" :label="$t('Company email')" :default="settings.company_email"
                input-type="search" autocomplete="off" :floating="false" />
            <TextElement name="username" :conditions="inCustomer" id="fonimo-alias" :label="$t('Customer username')" :default="settings.username"
                input-type="search" autocomplete="off" :attrs="aliasAttrs" :readonly="focusedCredential !== 'username'"
                :columns="half" :floating="false" />
            <TextElement name="password" :conditions="inCustomer" id="fonimo-code" :label="$t('Customer password')"
                :input-type="focusedCredential === 'password' || edits.password ? 'password' : 'search'"
                :attrs="codeAttrs" :readonly="focusedCredential !== 'password'"
                autocomplete="off" :columns="half" :floating="false"
                :placeholder="initial.configured ? $t('Leave blank to keep the current value') : ''"
                :description="$t('Use at least 8 characters with uppercase, lowercase, a number and a symbol.')" />
            <TextElement name="domain" :conditions="inCustomer" :label="$t('Login domain')" :default="settings.domain" :floating="false"
                input-type="search" autocomplete="off"
                :disabled="initial.configured" :placeholder="initial.configured ? $t('Unavailable') : 'acme1234'"
                :description="initial.configured ? '' : $t('Use 6 to 30 lowercase letters or digits.')" />
            <StaticElement name="sip_header" tag="h4" :content="$t('SIP connection')" :conditions="inSip" />
            <TextElement name="sip_domain" :conditions="inSip" :label="$t('SIP domain')" :default="settings.sip_domain" :floating="false"
                :description="$t('FS PBX adds the port below unless you specify one here.')" />
            <TextElement name="port" :conditions="inSip" :label="$t('Port')" :default="settings.port" :columns="half" :floating="false" />
            <SelectElement name="protocol" :conditions="inSip" :label="$t('Transport')" :native="false" :columns="half" :can-clear="false"
                :can-deselect="false" :items="{ udp: 'UDP', tcp: 'TCP', tls: 'TLS' }" :default="settings.protocol" />
            <TextElement name="realm" :conditions="inSip" :label="$t('Realm')" :default="settings.realm" :columns="half" :floating="false" />
            <TextElement name="outbound_proxy" :conditions="inSip" :label="$t('Outbound proxy')" :default="settings.outbound_proxy"
                :columns="half" :floating="false" />
            <GroupElement name="button_container" />
            <!-- Like the other tabbed forms, each section ends with a Save button that saves the whole form. -->
            <ButtonElement v-if="initial.configured" name="delete" :button-label="$t('Delete customer')"
                :secondary="true" button-class="!text-red-700" :disabled="busy" @click="confirmDelete = true"
                :conditions="inCustomer" :columns="{ container: 6 }" />
            <ButtonElement name="submit" :button-label="initial.configured ? $t('Save') : $t('Create customer')"
                :submits="true" :loading="busy" align="right" :conditions="inCustomer"
                :columns="{ container: initial.configured ? 6 : 12 }" />
            <ButtonElement v-if="initial.configured" name="sip_submit" :button-label="$t('Save')" :submits="true"
                :loading="busy" align="right" :conditions="inSip" />
        </Vueform>
        <ConfirmationModal :show="confirmDelete" :header="$t('Delete Fonimo customer')"
            :text="initial.users
                ? $t('This account has :count Fonimo app user(s). Remove them from their extensions before deleting the customer.', { count: initial.users })
                : $t('This permanently deletes this customer in Fonimo.')"
            :confirm-button-label="$t('Delete customer')" :cancel-button-label="$t('Cancel')" :loading="busy"
            @close="confirmDelete = false" @confirm="save(true)" />
    </template>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import axios from 'axios'
import ConfirmationModal from '../modal/ConfirmationModal.vue'
import { clearServerFormErrors, showServerFormErrors } from '../../../composables/serverFormErrors.js'

// section: the entry picked in the modal's menu. A new customer is one form, without sections.
const props = defineProps({ account: Object, routes: Object, section: String })
const emit = defineEmits(['saved', 'error', 'update:section'])
const initial = ref(null)
const settings = computed(() => initial.value?.settings ?? {})
const half = { sm: { container: 6 } }
const form$ = ref(null)
const busy = ref(false)
const confirmDelete = ref(false)

const sectionFields = {
    customer: ['company_name', 'first_name', 'last_name', 'company_email', 'username', 'password', 'domain'],
    sip: ['sip_domain', 'port', 'protocol', 'realm', 'outbound_proxy'],
}
// Hidden fields keep their values, so one save covers both sections.
const showsSection = (name) => !initial.value?.configured || !props.section || props.section === name
const inCustomer = [() => showsSection('customer')]
const inSip = [() => showsSection('sip')]

const openSectionWithErrors = (errors) => {
    const fields = Object.keys(errors ?? {}).map(name => name.replace(/^settings\./, ''))
    const sections = Object.keys(sectionFields).filter(name => sectionFields[name].some(field => fields.includes(field)))
    if (props.section && sections.length && !sections.includes(props.section)) emit('update:section', sections[0])
}

// Keep VueForm's field names for Laravel errors, but don't present a login pair to password managers.
const edits = reactive({})
const focusedCredential = ref(null)
const credentialAttrs = (field, name) => {
    let pendingEdit
    const restore = ({ target }) => {
        const value = edits[field] ?? settings.value[field] ?? ''
        if (target.value !== value) target.value = value
    }
    return {
        name,
        'data-lpignore': 'true',
        'data-1p-ignore': 'true',
        'data-bwignore': 'true',
        autocapitalize: 'none',
        spellcheck: false,
        // Scripted replacements can fire a trusted input without a matching beforeinput.
        onBeforeinputCapture(event) {
            pendingEdit = event.isTrusted && event.target === document.activeElement
                && event.inputType !== 'insertReplacementText' ? event.inputType : null
        },
        onInputCapture(event) {
            const input = event.target
            const intentional = event.isTrusted && pendingEdit && pendingEdit === event.inputType
            pendingEdit = null
            if (intentional && !(CSS.supports('selector(:autofill)') && input.matches(':autofill'))) {
                edits[field] = input.value
                return
            }
            event.stopImmediatePropagation()
            restore(event)
        },
        onChangeCapture: restore,
        onSelectCapture: restore,
        onFocusCapture(event) {
            focusedCredential.value = field
            restore(event)
        },
        onBlurCapture(event) {
            focusedCredential.value = null
            pendingEdit = null
            restore(event)
        },
    }
}
const aliasAttrs = credentialAttrs('username', 'fonimo-alias')
const codeAttrs = credentialAttrs('password', 'fonimo-code')

onMounted(async () => {
    try {
        initial.value = (await axios.get(props.routes.customer_show, {
            params: { domain_uuid: props.account.domain_uuid },
        })).data
    } catch (error) {
        emit('error', error)
    }
})

const save = async (deleting) => {
    if (busy.value) return
    const form = form$.value
    clearServerFormErrors(form)
    busy.value = true
    const data = { ...(deleting ? {} : form.data), domain_uuid: props.account.domain_uuid }
    const method = deleting ? 'delete' : initial.value.configured ? 'put' : 'post'
    if (!deleting) {
        // A browser can also populate inputs without dispatching an input event.
        delete data.username
        delete data.password
        if (edits.username !== undefined && edits.username !== settings.value.username) data.username = edits.username
        if (edits.password) data.password = edits.password
        if (initial.value.configured) delete data.domain
    }
    try {
        const response = await axios({ method, url: props.routes.customer, data })
        emit('saved', response.data.messages)
    } catch (error) {
        if (!error.response?.data?.errors?.customer_setup) {
            showServerFormErrors(error.response, form)
            openSectionWithErrors(error.response?.data?.errors)
        }
        emit('error', error)
    } finally {
        confirmDelete.value = false
        busy.value = false
    }
}
</script>

<style scoped>
:global(div[data-lastpass-icon-root]),
:global(div[data-lastpass-root]) {
    overflow: hidden !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

div[data-lastpass-icon-root] {
    display: none !important;
}

div[data-lastpass-root] {
    display: none !important;
}
</style>
