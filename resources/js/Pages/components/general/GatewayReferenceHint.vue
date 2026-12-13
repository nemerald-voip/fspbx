<template>
    <div v-if="visible" class="mt-1.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 pl-0.5 text-[13px] leading-5"
        :class="toneText">
        <XCircleIcon v-if="tone === 'missing'" class="h-4 w-4 shrink-0 text-red-600" aria-hidden="true" />
        <ExclamationTriangleIcon v-else-if="tone === 'disabled'" class="h-4 w-4 shrink-0 text-amber-600"
            aria-hidden="true" />
        <ServerStackIcon v-else class="h-4 w-4 shrink-0 text-gray-500" aria-hidden="true" />

        <!-- Empty bridge step: offer a gateway to bridge to. -->
        <GatewayPickerMenu v-if="!parts.length" :options="options"
            button-class="font-semibold text-indigo-600 hover:text-indigo-500" @pick="addGateway">
            {{ $t("Choose a gateway") }}
        </GatewayPickerMenu>

        <template v-else>
            <span v-if="!(single && parts[0].missing)">{{ parts.length > 1 ? $t("Gateways:") : $t("Gateway:") }}</span>

            <template v-for="(part, index) in parts" :key="part.uuid">
                <span v-if="index > 0" class="text-gray-500" aria-hidden="true">{{ part.joiner }}</span>

                <!-- Click a gateway name to point this step at another gateway. -->
                <GatewayPickerMenu v-if="canPick" :options="options" :current="part.uuid"
                    :title="$t('Change gateway')" :button-class="nameClass(part)"
                    @pick="(uuid) => changeGateway(part.uuid, uuid)">
                    {{ part.missing ? $t("Unknown gateway") : part.name }}
                </GatewayPickerMenu>
                <span v-else :class="nameClass(part)" :title="part.missing ? part.uuid : undefined">
                    {{ part.missing ? $t("Unknown gateway") : part.name }}
                </span>

                <template v-if="!part.missing">
                    <span v-if="part.enabled" class="rounded-full bg-gray-200 px-2 text-xs text-gray-700">
                        {{ part.account || $t("Global") }}
                    </span>
                    <span v-else class="rounded-full border border-amber-300 bg-amber-100 px-2 text-xs text-amber-800">
                        {{ $t("Disabled") }}
                    </span>
                </template>
            </template>

            <span v-if="message">{{ message }}</span>
        </template>
    </div>
</template>

<script setup>
import { computed } from "vue";
import { trans } from "@i18n";
import { ExclamationTriangleIcon, ServerStackIcon, XCircleIcon } from "@heroicons/vue/24/outline";
import { GATEWAY_UUID_PATTERN, gatewayLeg, replaceGateway } from "../../../composables/gatewayReferences.js";
import GatewayPickerMenu from "./GatewayPickerMenu.vue";

const props = defineProps({
    // Bridge arguments as typed, e.g. sofia/gateway/{uuid}/1$1|sofia/gateway/{uuid}/$1
    value: {
        type: String,
        default: "",
    },
    // Keyed by lowercase gateway UUID: { name, account, enabled, missing }
    labels: {
        type: Object,
        default: () => ({}),
    },
    // Gateways that can be picked, grouped by account:
    // [{ label, items: [{ value, label, disabled }] }]
    options: {
        type: Array,
        default: () => [],
    },
    // Offer "Choose a gateway" while the field is empty (bridge steps).
    canAdd: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["update:value"]);

const parts = computed(() => {
    const value = typeof props.value === "string" ? props.value : "";

    if (!/sofia\/gateway\//i.test(value)) {
        return [];
    }

    const result = [];
    const seen = new Set();
    let previousEnd = null;

    for (const match of value.matchAll(GATEWAY_UUID_PATTERN)) {
        const uuid = match[1].toLowerCase();
        const between = previousEnd === null ? "" : value.slice(previousEnd, match.index);
        previousEnd = match.index + match[0].length;

        // Skip repeats and UUIDs the server did not describe (for example a
        // gateway outside this user's scope typed in after the form loaded).
        const label = props.labels?.[uuid];
        if (seen.has(uuid) || !label) {
            continue;
        }
        seen.add(uuid);

        result.push({
            uuid,
            name: label.name,
            account: label.account,
            enabled: Boolean(label.enabled),
            missing: Boolean(label.missing),
            // "|" is a failover to the next endpoint; anything else rings together.
            joiner: between.includes("|") ? "→" : "+",
        });
    }

    return result;
});

const single = computed(() => parts.value.length === 1);

const tone = computed(() => {
    if (parts.value.some((part) => part.missing)) {
        return "missing";
    }

    return parts.value.some((part) => !part.enabled) ? "disabled" : "ok";
});

const canPick = computed(() => props.options.some((group) => (group.items ?? []).some((item) => !item.disabled)));

const isBlank = computed(() => !(typeof props.value === "string" && props.value.trim()));

const visible = computed(() => parts.value.length > 0 || (props.canAdd && isBlank.value && canPick.value));

const nameClass = (part) => {
    if (part.missing) {
        return "font-semibold text-red-700";
    }

    return part.enabled ? "font-semibold text-gray-900" : "font-semibold text-amber-800";
};

const addGateway = (uuid) => emit("update:value", gatewayLeg(uuid));

const changeGateway = (fromUuid, toUuid) => emit("update:value", replaceGateway(props.value, fromUuid, toUuid));

const toneText = computed(() => ({ missing: "text-red-700", disabled: "text-amber-800", ok: "text-gray-600" }[tone.value]));

const message = computed(() => {
    if (!single.value) {
        return "";
    }

    if (parts.value[0].missing) {
        return trans("No gateway has this ID. It may have been deleted.");
    }

    return parts.value[0].enabled ? "" : trans("Calls on this step will fail.");
});
</script>
