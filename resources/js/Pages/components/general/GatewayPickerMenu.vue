<template>
    <Menu as="div" class="relative inline-flex">
        <MenuButton ref="trigger" :title="title"
            class="inline-flex items-center gap-0.5 rounded hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
            :class="buttonClass">
            <slot />
            <ChevronDownIcon class="h-3.5 w-3.5 shrink-0 opacity-60" aria-hidden="true" />
        </MenuButton>

        <MenuItems ref="container"
            class="absolute z-30 max-h-72 w-64 overflow-y-auto rounded-md bg-white py-1 text-sm shadow-lg ring-1 ring-gray-900/10 focus:outline-none">
            <template v-for="group in options" :key="group.label">
                <div class="px-3 pb-1 pt-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                    {{ group.label }}
                </div>
                <MenuItem v-for="item in group.items" :key="item.value" :disabled="item.disabled"
                    v-slot="{ active, disabled }">
                    <button type="button" :disabled="disabled"
                        class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left"
                        :class="disabled ? 'cursor-not-allowed text-gray-400' : active ? 'bg-indigo-50 text-indigo-700' : 'text-gray-900'"
                        @click="pick(item)">
                        <span class="truncate">{{ item.label }}</span>
                        <CheckIcon v-if="item.value === current" class="h-4 w-4 shrink-0 text-indigo-600"
                            aria-hidden="true" />
                    </button>
                </MenuItem>
            </template>
        </MenuItems>
    </Menu>
</template>

<script setup>
import { Menu, MenuButton, MenuItem, MenuItems } from "@headlessui/vue";
import { CheckIcon, ChevronDownIcon } from "@heroicons/vue/20/solid";
import { usePopper } from "../../../composables/usePopper";

const props = defineProps({
    // Grouped like a VueForm select: [{ label, items: [{ value, label, disabled }] }]
    options: {
        type: Array,
        default: () => [],
    },
    // UUID of the gateway the button stands for, if any.
    current: {
        type: String,
        default: null,
    },
    title: {
        type: String,
        default: "",
    },
    buttonClass: {
        type: [String, Array, Object],
        default: "",
    },
});

const emit = defineEmits(["pick"]);

// Opens below the name, or above it near the bottom of the window.
const [trigger, container] = usePopper({
    placement: "bottom-start",
    modifiers: [{ name: "offset", options: { offset: [0, 4] } }],
});

const pick = (item) => {
    if (item.disabled || item.value === props.current) {
        return;
    }

    emit("pick", item.value);
};
</script>
