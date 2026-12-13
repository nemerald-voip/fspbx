<template>
    <section class="overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <!-- Server identity -->
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-gray-100 px-5 py-3">
            <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                <h2 class="font-semibold text-gray-950">{{ $t('Global Info') }}</h2>
                <span class="inline-flex items-center gap-1 rounded-md bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-600">
                    <ShieldCheckIcon class="h-3.5 w-3.5" aria-hidden="true" />
                    {{ $t('Superadmin only') }}
                </span>
                <template v-for="(item, index) in identityDetails" :key="index">
                    <span v-if="index" class="text-gray-300" aria-hidden="true">&middot;</span>
                    <span :class="index ? 'text-gray-500' : 'ml-1 font-medium text-gray-700'">{{ item }}</span>
                </template>
            </div>

            <div class="flex items-center gap-3">
                <span v-if="data.version"
                    class="whitespace-nowrap rounded-md bg-gray-50 px-1.5 py-0.5 text-xs font-medium text-gray-600 ring-1 ring-inset ring-gray-200">
                    {{ $t('Version') }} <span class="font-semibold tabular-nums text-gray-900">{{ data.version }}</span>
                </span>
                <a v-if="data.system_page" :href="data.system_page"
                    class="whitespace-nowrap text-sm font-semibold text-cyan-700 hover:text-cyan-900">{{ $t('System details') }}</a>
            </div>
        </div>

        <!-- Three columns on wide screens; Overview and Software side by side with Resources below on medium screens -->
        <div class="grid grid-cols-1 gap-px bg-gray-100 sm:grid-cols-2 2xl:grid-cols-3">
            <dl class="bg-white px-5 py-3">
                <div class="flex h-8 items-center justify-between gap-3 text-sm">
                    <dt class="text-gray-500">{{ $t('Domains') }}</dt>
                    <dd class="font-semibold tabular-nums text-gray-900">{{ data.domain_count ?? '—' }}</dd>
                </div>
                <div class="flex h-8 items-center justify-between gap-3 text-sm">
                    <dt class="text-gray-500">{{ $t('Extensions online') }}</dt>
                    <dd class="tabular-nums">
                        <span class="font-semibold text-gray-900">{{ onlineExtensions }}</span>
                        <span class="text-gray-400"> / {{ data.extension_count ?? 0 }}</span>
                    </dd>
                </div>
                <div class="flex h-8 items-center justify-between gap-3 text-sm">
                    <dt class="text-gray-500">{{ $t('Active Calls') }}</dt>
                    <dd class="font-semibold tabular-nums text-gray-900">{{ freeswitch?.active_calls ?? '—' }}</dd>
                </div>
            </dl>

            <div class="bg-white px-5 py-3 sm:order-last sm:col-span-2 2xl:order-none 2xl:col-span-1">
                <div class="grid gap-x-8 sm:grid-cols-2 2xl:grid-cols-1">
                    <div v-for="meter in meters" :key="meter.key" class="flex h-8 flex-col justify-center">
                        <div class="flex items-baseline justify-between gap-2 text-sm leading-5">
                            <span class="text-gray-500">{{ meter.label }}</span>
                            <span class="flex items-baseline gap-2 tabular-nums">
                                <span class="text-xs text-gray-400">{{ meter.detail }}</span>
                                <span :class="['w-9 text-right font-semibold', levelText(meter.percent)]">{{ meter.percent }}%</span>
                            </span>
                        </div>
                        <div class="mt-1 h-1 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                            <div :class="['h-full rounded-full', levelBar(meter.percent)]"
                                :style="{ width: Math.min(meter.percent, 100) + '%' }"></div>
                        </div>
                    </div>
                </div>
            </div>

            <dl class="bg-white px-5 py-3">
                <div class="flex h-8 items-center justify-between gap-3 text-sm">
                    <dt class="flex items-center gap-2 text-gray-500">
                        <span :class="['h-2 w-2 flex-none rounded-full', freeswitch ? 'bg-emerald-500' : 'bg-rose-500']" aria-hidden="true"></span>
                        FreeSWITCH
                    </dt>
                    <dd v-if="freeswitch" class="flex min-w-0 items-baseline gap-2" :title="freeswitch.version_full">
                        <span v-if="freeswitch.uptime" class="truncate text-xs text-gray-400">{{ $t('Up :time', { time: freeswitch.uptime }) }}</span>
                        <span class="font-medium tabular-nums text-gray-900">{{ freeswitch.version || $t('Running') }}</span>
                    </dd>
                    <dd v-else class="font-medium text-rose-600">{{ $t('Unreachable') }}</dd>
                </div>

                <div v-for="row in softwareRows" :key="row.label" class="flex h-8 items-center justify-between gap-3 text-sm">
                    <dt class="pl-4 text-gray-500">{{ row.label }}</dt>
                    <dd class="font-medium tabular-nums text-gray-900">{{ row.value }}</dd>
                </div>

                <div class="flex h-8 items-center justify-between gap-3 text-sm">
                    <dt class="flex items-center gap-2 text-gray-500">
                        <span :class="['h-2 w-2 flex-none rounded-full', horizon.dot]" aria-hidden="true"></span>
                        {{ $t('Horizon Status') }}
                    </dt>
                    <dd :class="['font-medium', horizon.text]">{{ horizon.label }}</dd>
                </div>
            </dl>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue';
import { trans } from '@i18n';
import { ShieldCheckIcon } from '@heroicons/vue/20/solid';

const props = defineProps({
    data: { type: Object, default: () => ({}) },
    counts: { type: Object, default: () => ({}) },
});

const freeswitch = computed(() => props.data.freeswitch || null);

const identityDetails = computed(() => [
    props.data.hostname,
    props.data.os,
    props.data.uptime ? trans('Up :time', { time: props.data.uptime }) : null,
].filter(Boolean));

const onlineExtensions = computed(() => Number(props.counts.global_reg_count) || 0);

const gb = (usage) => `${usage.used} / ${usage.total} GB`;

const meters = computed(() => {
    const rows = [];
    const cores = Number(props.data.core_count) || 0;

    // Load average relative to the core count, so 100% means every core is busy.
    if (props.data.load !== null && props.data.load !== undefined && cores) {
        rows.push({
            key: 'cpu',
            label: trans('CPU'),
            detail: trans(':cores cores · load :load', { cores, load: Number(props.data.load).toFixed(2) }),
            percent: Math.round((props.data.load / cores) * 100),
        });
    }
    if (props.data.memory) {
        rows.push({ key: 'memory', label: trans('Memory'), detail: gb(props.data.memory), percent: props.data.memory.percent });
    }
    if (props.data.swap) {
        rows.push({ key: 'swap', label: trans('Swap'), detail: gb(props.data.swap), percent: props.data.swap.percent });
    }
    if (props.data.disk) {
        rows.push({ key: 'disk', label: trans('Disk'), detail: gb(props.data.disk), percent: props.data.disk.percent });
    }

    return rows;
});

const softwareRows = computed(() => [
    { label: 'PHP', value: props.data.php_version },
    { label: 'PostgreSQL', value: props.data.database_version },
].filter((row) => row.value));

const horizon = computed(() => {
    switch (props.data.horizonStatus) {
        case 'running':
            return { label: trans('Running'), dot: 'bg-emerald-500', text: 'text-gray-900' };
        case 'paused':
            return { label: trans('Paused'), dot: 'bg-amber-500', text: 'text-amber-700' };
        default:
            return { label: trans('Stopped'), dot: 'bg-rose-500', text: 'text-rose-600' };
    }
});

// Same thresholds the panel has always used: up to 60% is healthy, above 75% needs attention.
const level = (percent) => (percent > 75 ? 'high' : percent > 60 ? 'medium' : 'low');

const levelText = (percent) => ({
    low: 'text-gray-900',
    medium: 'text-amber-600',
    high: 'text-rose-600',
}[level(percent)]);

const levelBar = (percent) => ({
    low: 'bg-emerald-500',
    medium: 'bg-amber-500',
    high: 'bg-rose-500',
}[level(percent)]);
</script>
