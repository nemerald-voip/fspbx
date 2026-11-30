<template>
    <div class="mt-4 flex flex-col">
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
            <div class="relative lg:col-span-3">
                <input
                    v-model="filterData.seed_uuid"
                    type="search"
                    class="block w-full rounded-md border-0 py-2 pl-3 pr-3 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                    :placeholder="$t('Call ID, UUID, or SIP Call-ID')"
                    :title="$t('Find log lines for a specific call identifier.')"
                    :aria-label="$t('Call ID, UUID, or SIP Call-ID')"
                    @keydown.enter="handleSearchButtonClick"
                />
            </div>

            <div class="relative lg:col-span-3">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <MagnifyingGlassIcon class="h-5 w-5 text-gray-400" aria-hidden="true" />
                </div>
                <input
                    v-model="filterData.search"
                    type="search"
                    class="block w-full rounded-md border-0 py-2 pl-10 pr-3 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                    :placeholder="$t('Text contains')"
                    :title="$t('Only show log lines containing this text.')"
                    :aria-label="$t('Text contains')"
                    @keydown.enter="handleSearchButtonClick"
                />
            </div>

            <div class="relative lg:col-span-2">
                <select
                    v-model="filterData.log_file"
                    class="block w-full rounded-md border-0 py-2 pl-3 pr-10 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                >
                    <option v-for="file in availableFileOptions" :key="file.value" :value="file.value">
                        {{ file.label }}
                    </option>
                </select>
            </div>

            <div class="relative lg:col-span-2">
                <select
                    v-model="filterData.level"
                    class="block w-full rounded-md border-0 py-2 pl-3 pr-10 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                >
                    <option value="all">{{ $t('All levels') }}</option>
                    <option value="debug">{{ $t('Debug') }}</option>
                    <option value="info">{{ $t('Info') }}</option>
                    <option value="notice">{{ $t('Notice') }}</option>
                    <option value="warning">{{ $t('Warning') }}</option>
                    <option value="err">{{ $t('Error') }}</option>
                    <option value="crit">{{ $t('Critical') }}</option>
                    <option value="alert">{{ $t('Alert') }}</option>
                </select>
            </div>

            <div class="flex gap-2 lg:col-span-2">
                <button
                    type="button"
                    @click.prevent="handleSearchButtonClick"
                    class="inline-flex items-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                >
                    {{ $t('Search') }}
                </button>

                <button
                    type="button"
                    @click.prevent="handleFiltersReset"
                    class="inline-flex items-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
                >
                    {{ $t('Reset') }}
                </button>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-3">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <input
                    v-model="filterData.whole_call"
                    type="checkbox"
                    class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-600"
                />
                <span :title="$t('Use CDR links to include related call legs for the entered call identifier.')">{{ $t('Whole call from CDR') }}</span>
            </label>

            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <span :title="$t('Extra time added around the CDR call window when matching related log lines.')">{{ $t('CDR padding') }}</span>
                <select
                    v-model.number="filterData.correlation_padding_minutes"
                    :disabled="!filterData.whole_call"
                    class="block rounded-md border-0 py-1.5 pl-3 pr-8 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600 disabled:bg-gray-100 disabled:text-gray-400"
                >
                    <option :value="1">{{ $t(':count min', { count: 1 }) }}</option>
                    <option :value="5">{{ $t(':count min', { count: 5 }) }}</option>
                    <option :value="15">{{ $t(':count min', { count: 15 }) }}</option>
                    <option :value="30">{{ $t(':count min', { count: 30 }) }}</option>
                    <option :value="60">{{ $t(':count min', { count: 60 }) }}</option>
                </select>
            </label>

            <label v-if="!usingOpenSearch" class="inline-flex items-center gap-2 text-sm text-gray-700">
                <span :title="$t('How much of the end of each selected log file to scan.')">{{ $t('Read per file') }}</span>
                <input
                    v-model.number="filterData.read_size_mb"
                    type="number"
                    min="1"
                    :max="MAX_READ_SIZE_MB"
                    step="1"
                    class="block w-20 rounded-md border-0 py-1.5 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                />
                <span>MB</span>
            </label>

            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                <span :title="$t('Maximum matching log rows returned to the page.')">{{ $t('Show rows') }}</span>
                <input
                    v-model.number="filterData.max_lines"
                    type="number"
                    min="1"
                    max="5000"
                    class="block w-24 rounded-md border-0 py-1.5 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600"
                />
            </label>

            <select
                v-model="filterData.sort"
                :title="$t('Display order for the returned matching log rows.')"
                :aria-label="$t('Log row order')"
                class="block rounded-md border-0 py-1.5 pl-3 pr-10 text-sm text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-blue-600"
            >
                <option value="asc">{{ $t('Oldest first') }}</option>
                <option value="desc">{{ $t('Newest first') }}</option>
            </select>

            <div v-if="!usingOpenSearch && permissions?.log_view && routes?.freeswitch_sip_trace" class="ml-auto flex flex-wrap items-center gap-2">
                <span class="text-sm font-medium text-gray-700">{{ $t('SIP packets') }}</span>
                <button
                    type="button"
                    :disabled="isSipTraceLoading"
                    @click="setSipTrace(true)"
                    class="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50"
                    :class="{ 'bg-indigo-50 text-indigo-700 ring-indigo-200': sipTraceEnabled === true }"
                >
                    <SignalIcon class="h-4 w-4" aria-hidden="true" />
                    {{ $t('Enable') }}
                </button>
                <button
                    type="button"
                    :disabled="isSipTraceLoading"
                    @click="setSipTrace(false)"
                    class="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50"
                    :class="{ 'bg-gray-100 text-gray-900 ring-gray-300': sipTraceEnabled === false }"
                >
                    <NoSymbolIcon class="h-4 w-4" aria-hidden="true" />
                    {{ $t('Disable') }}
                </button>
            </div>
        </div>

        <div v-if="meta.errors?.length" class="mt-4 rounded-md bg-rose-50 p-4 text-sm text-rose-700 ring-1 ring-inset ring-rose-200">
            <div v-for="error in meta.errors" :key="error">{{ error }}</div>
        </div>

        <div v-if="hasCorrelation" class="mt-4 rounded-md bg-white p-4 ring-1 ring-gray-200">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-gray-900">{{ $t('Included identifiers') }}</p>
                    <p v-if="correlation.time_window" class="mt-1 text-sm text-gray-500">
                        {{ formatWindow(correlation.time_window) }}
                    </p>
                </div>
                <div class="text-sm text-gray-500">
                    {{ $tChoice('{1} :count related CDR|[0,*] :count related CDRs', correlation.cdrs?.length || 0) }}
                </div>
            </div>

            <div class="mt-3 flex flex-wrap gap-2">
                <button
                    v-for="id in correlationIdentifiers"
                    :key="id"
                    type="button"
                    @click="copyToClipboard(id)"
                    class="max-w-full truncate rounded-md bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 ring-1 ring-inset ring-gray-200 hover:bg-gray-200"
                >
                    {{ id }}
                </button>
            </div>
        </div>

        <div class="mt-4 overflow-hidden rounded-md bg-white ring-1 ring-gray-200">
            <div class="flex flex-col gap-3 border-b border-gray-200 px-4 py-3 text-sm text-gray-500 sm:flex-row sm:items-center sm:justify-between">
                <div v-if="!usingOpenSearch">
                    <template v-if="meta.recent_only">
                        {{ $t('Showing latest :count lines', { count: lines.length }) }}
                    </template>
                    <template v-else>
                        {{ $tChoice('{1} :count matched line|[0,*] :count matched lines', meta.matched_lines || 0) }}
                        <span v-if="meta.truncated_matches">{{ $t(', showing latest :count', { count: filterData.max_lines }) }}</span>
                    </template>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <div v-if="!usingOpenSearch">
                        {{ meta.log_dir
                            ? $t(':size read from :path', { size: formatBytes(meta.bytes_read || 0), path: meta.log_dir })
                            : $t(':size read', { size: formatBytes(meta.bytes_read || 0) }) }}
                    </div>
                    <div v-else>
                        {{ meta.took_ms || 0 }} ms
                        <span v-if="meta.index"> {{ $t('across :index', { index: meta.index }) }}</span>
                        <span v-if="meta.timed_out" class="text-amber-600"> {{ $t('(timed out)') }}</span>
                    </div>
                    <button
                        type="button"
                        :disabled="isDataLoading || lines.length === 0"
                        :title="$t('Copy shown log')"
                        @click="copyVisibleLog"
                        class="inline-flex items-center gap-1.5 rounded-md bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <ClipboardDocumentIcon class="h-4 w-4" aria-hidden="true" />
                        {{ copiedLog ? $t('Copied') : $t('Copy shown log') }}
                    </button>
                </div>
            </div>

            <div v-if="isDataLoading" class="p-6">
                <div class="animate-pulse space-y-3">
                    <div class="h-2 rounded bg-slate-200"></div>
                    <div class="h-2 rounded bg-slate-200"></div>
                    <div class="h-2 rounded bg-slate-200"></div>
                    <div class="h-2 rounded bg-slate-200"></div>
                </div>
            </div>

            <div v-else-if="lines.length === 0" class="p-8 text-center">
                <MagnifyingGlassIcon class="mx-auto h-12 w-12 text-gray-400" />
                <h3 class="mt-2 text-sm font-semibold text-gray-900">{{ $t('No results found') }}</h3>
            </div>

            <div v-else class="max-h-[68vh] overflow-auto bg-gray-950">
                <div
                    v-for="(line, index) in lines"
                    :key="`${line.file}-${line.line_number}-${index}`"
                    :class="lineTextClass(line.level)"
                    class="grid grid-cols-[5.5rem_minmax(40rem,1fr)] gap-3 border-b border-white/5 px-4 py-2 font-mono text-xs leading-5"
                >
                    <div>
                        <span :class="levelBadgeClass(line.level)" class="rounded px-1.5 py-0.5 uppercase">
                            {{ line.level || 'log' }}
                        </span>
                    </div>
                    <pre class="whitespace-pre-wrap break-words text-inherit">{{ line.message }}</pre>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { trans } from '@i18n';
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { MagnifyingGlassIcon } from '@heroicons/vue/24/solid';
import { ClipboardDocumentIcon, NoSymbolIcon, SignalIcon } from '@heroicons/vue/24/outline';

const emit = defineEmits(['success', 'error'])

const props = defineProps({
    routes: Object,
    trigger: Boolean,
    permissions: Object,
    features: {
        type: Object,
        default: () => ({}),
    },
})

const KB_PER_MB = 1024
const DEFAULT_READ_SIZE_MB = 100
const MAX_READ_SIZE_MB = 100

const isDataLoading = ref(false)
let searchRequestSequence = 0
const isSipTraceLoading = ref(false)
const hasLoaded = ref(false)
const lines = ref([])
const copiedLog = ref(false)
const sipTraceEnabled = ref(null)
const fileOptions = ref([{ value: 'all', label: trans('All local logs') }])
const correlation = ref({
    seed: null,
    whole_call: true,
    uuids: [],
    sip_call_ids: [],
    cdrs: [],
    time_window: null,
})
const meta = ref({
    bytes_read: 0,
    matched_lines: 0,
    truncated_matches: false,
    errors: [],
})

const emptyCorrelation = () => ({
    seed: null,
    whole_call: true,
    uuids: [],
    sip_call_ids: [],
    cdrs: [],
    time_window: null,
})

const emptyMeta = () => ({
    bytes_read: 0,
    matched_lines: 0,
    truncated_matches: false,
    took_ms: 0,
    timed_out: false,
    index: null,
    errors: [],
})

const filterData = ref({
    seed_uuid: '',
    whole_call: true,
    search: '',
    log_file: 'all',
    level: 'all',
    read_size_mb: DEFAULT_READ_SIZE_MB,
    max_lines: 3000,
    sort: 'asc',
    correlation_padding_minutes: 5,
})

const hasCorrelation = computed(() => Boolean(
    correlation.value.seed
    || correlation.value.uuids?.length
    || correlation.value.sip_call_ids?.length
))

const correlationIdentifiers = computed(() => [
    ...(correlation.value.uuids || []),
    ...(correlation.value.sip_call_ids || []),
])

const usingOpenSearch = computed(() => filterData.value.log_file === 'opensearch')

const availableFileOptions = computed(() => {
    const options = [...fileOptions.value]

    if (props.routes?.external_freeswitch_logs) {
        options.push({ value: 'opensearch', label: trans('OpenSearch (External)') })
    }

    return options
})

const requestParams = computed(() => {
    const readSizeMb = Number(filterData.value.read_size_mb)
    const normalizedReadSizeMb = Number.isFinite(readSizeMb)
        ? Math.max(1, Math.min(Math.round(readSizeMb), MAX_READ_SIZE_MB))
        : DEFAULT_READ_SIZE_MB

    const params = {
        seed_uuid: filterData.value.seed_uuid,
        whole_call: filterData.value.whole_call,
        search: filterData.value.search,
        level: filterData.value.level,
        max_lines: filterData.value.max_lines,
        sort: filterData.value.sort,
        correlation_padding_minutes: filterData.value.correlation_padding_minutes,
    }

    if (!usingOpenSearch.value) {
        params.log_file = filterData.value.log_file
        params.size_kb = normalizedReadSizeMb * KB_PER_MB
    }

    return params
})

watch(() => props.trigger, () => {
    fetchData()
})

watch(() => filterData.value.log_file, () => {
    searchRequestSequence++
    isDataLoading.value = false
    lines.value = []
    correlation.value = emptyCorrelation()
    meta.value = emptyMeta()

    if (usingOpenSearch.value && !props.features?.opensearch_logs) {
        meta.value.errors = [trans('OpenSearch external log search is not configured.')]
    }
})

const fetchData = async () => {
    const requestSequence = ++searchRequestSequence
    copiedLog.value = false
    lines.value = []
    correlation.value = emptyCorrelation()
    meta.value = emptyMeta()

    if (usingOpenSearch.value && !props.features?.opensearch_logs) {
        meta.value.errors = [trans('OpenSearch external log search is not configured.')]
        hasLoaded.value = true
        isDataLoading.value = false
        return
    }

    isDataLoading.value = true

    try {
        const route = usingOpenSearch.value
            ? props.routes.external_freeswitch_logs
            : props.routes.freeswitch_logs
        const response = await axios.get(route, {
            params: requestParams.value,
        })

        if (requestSequence !== searchRequestSequence) return

        lines.value = response.data.lines || []
        if (!usingOpenSearch.value) {
            fileOptions.value = response.data.files?.length ? response.data.files : fileOptions.value
        }
        correlation.value = response.data.correlation || correlation.value
        meta.value = response.data.meta || meta.value

        if (!usingOpenSearch.value && !fileOptions.value.some((file) => file.value === filterData.value.log_file)) {
            filterData.value.log_file = fileOptions.value[0]?.value || 'all'
        }
    } catch (error) {
        if (requestSequence !== searchRequestSequence) return

        const errors = Object.values(error.response?.data?.messages || error.response?.data?.errors || {})
            .flat()
            .filter(Boolean)
        meta.value = {
            ...meta.value,
            errors: errors.length ? errors : [trans('Unable to load FreeSWITCH logs. Please try again.')],
        }
    } finally {
        if (requestSequence !== searchRequestSequence) return

        hasLoaded.value = true
        isDataLoading.value = false
    }
}

const handleSearchButtonClick = () => {
    fetchData()
}

const handleFiltersReset = () => {
    filterData.value = {
        seed_uuid: '',
        whole_call: true,
        search: '',
        log_file: 'all',
        level: 'all',
        read_size_mb: DEFAULT_READ_SIZE_MB,
        max_lines: 3000,
        sort: 'asc',
        correlation_padding_minutes: 5,
    }
    fetchData()
}

const setSipTrace = async (enabled) => {
    if (isSipTraceLoading.value || !props.routes?.freeswitch_sip_trace) return

    isSipTraceLoading.value = true

    try {
        const response = await axios.post(props.routes.freeswitch_sip_trace, { enabled })
        sipTraceEnabled.value = response.data.enabled ?? enabled
        emit('success', response.data.messages || { success: [enabled ? trans('SIP packet logging enabled.') : trans('SIP packet logging disabled.')] })
    } catch (error) {
        emit('error', error.response?.data?.messages || error.response?.data?.errors || { error: [trans('Unable to update SIP packet logging.')] })
    } finally {
        isSipTraceLoading.value = false
    }
}

const lineTextClass = (level) => {
    const classes = {
        debug: 'text-sky-400/75',
        info: 'text-emerald-300/80',
        notice: 'text-cyan-300/80',
        warning: 'text-amber-300',
        err: 'text-red-300',
        crit: 'text-red-200',
        alert: 'text-red-200',
    }

    return classes[level] || 'text-gray-300'
}

const levelBadgeClass = (level) => {
    const classes = {
        debug: 'bg-sky-900/30 text-sky-300/80',
        info: 'bg-emerald-900/30 text-emerald-300/80',
        notice: 'bg-cyan-900/30 text-cyan-300/80',
        warning: 'bg-amber-900/35 text-amber-200',
        err: 'bg-red-900/40 text-red-200',
        crit: 'bg-red-900/50 text-red-100',
        alert: 'bg-red-900/50 text-red-100',
    }

    return classes[level] || 'bg-gray-800 text-gray-300'
}

const formatBytes = (bytes) => {
    const value = Number(bytes || 0)
    if (value < 1024) return `${value} B`
    if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} KB`
    return `${(value / 1024 / 1024).toFixed(1)} MB`
}

const formatWindow = (window) => {
    if (!window?.start || !window?.end) return ''
    return trans(':start to :end', { start: window.start, end: window.end })
}

const copyToClipboard = async (value) => {
    if (!value) return
    await writeClipboardText(value)
}

const copyVisibleLog = async () => {
    if (!lines.value.length) return

    try {
        await writeClipboardText(lines.value.map((line) => line.message || '').join('\n'))
        copiedLog.value = true
        window.setTimeout(() => {
            copiedLog.value = false
        }, 1500)
    } catch (error) {
        copiedLog.value = false
        console.error('Failed to copy FreeSWITCH log:', error)
    }
}

const writeClipboardText = async (text) => {
    if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(text)
        return
    }

    const textarea = document.createElement('textarea')
    textarea.value = text
    textarea.setAttribute('readonly', '')
    textarea.style.position = 'fixed'
    textarea.style.left = '-9999px'
    document.body.appendChild(textarea)
    textarea.select()

    const copied = document.execCommand('copy')
    document.body.removeChild(textarea)

    if (!copied) throw new Error('Copy failed')
}
</script>
