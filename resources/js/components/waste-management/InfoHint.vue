<script setup lang="ts">
import { Info } from 'lucide-vue-next';
import { onBeforeUnmount, ref, useId } from 'vue';

defineProps<{ label: string }>();
const id = useId();
const trigger = ref<HTMLButtonElement>();
const panel = ref<HTMLElement>();
let pinned = false;
let timer: ReturnType<typeof setTimeout> | undefined;

function cancelClose() {
    clearTimeout(timer);
}
onBeforeUnmount(cancelClose);

function show() {
    clearTimeout(timer);
    const box = panel.value;
    const button = trigger.value;
    if (!button || !box) return;
    if (!box.matches(':popover-open')) {
        pinned = false;
        box.showPopover();
    }
    const rect = button.getBoundingClientRect();
    const width = document.documentElement.clientWidth;
    box.style.left =
        Math.max(
            8,
            Math.min(
                rect.left + rect.width / 2 - box.offsetWidth / 2,
                width - box.offsetWidth - 8,
            ),
        ) + 'px';
    box.style.top =
        Math.max(
            8,
            rect.bottom + box.offsetHeight + 4 <= window.innerHeight
                ? rect.bottom + 4
                : rect.top - box.offsetHeight - 4,
        ) + 'px';
}
function close() {
    clearTimeout(timer);
    pinned = false;
    panel.value?.hidePopover();
}
function leave() {
    clearTimeout(timer);
    timer = setTimeout(() => {
        if (!pinned) close();
    }, 180);
}
function toggle() {
    if (pinned && panel.value?.matches(':popover-open')) {
        close();
        return;
    }
    show();
    pinned = true;
}
</script>
<template>
    <span class="inline-flex align-middle">
        <button
            ref="trigger"
            type="button"
            :aria-label="'Keterangan ' + label"
            :aria-describedby="id"
            class="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-sky-700 hover:bg-sky-100 focus-visible:ring-2 focus-visible:ring-ring dark:text-sky-300 dark:hover:bg-sky-950"
            @pointerenter="$event.pointerType === 'mouse' && show()"
            @pointerleave="leave"
            @focus="show"
            @blur="close"
            :popovertarget="id"
            @click.prevent.stop="toggle"
            @keydown.esc.stop="close"
        >
            <Info class="size-5" aria-hidden="true" />
        </button>
        <span
            ref="panel"
            :id="id"
            popover="auto"
            role="tooltip"
            class="fixed inset-auto m-0 max-h-[45dvh] w-80 max-w-[calc(100vw-1rem)] overflow-auto rounded-xl border bg-popover p-4 text-left text-sm leading-relaxed font-normal text-popover-foreground normal-case shadow-lg"
            @pointerenter="cancelClose"
            @pointerleave="leave"
            ><slot
        /></span>
    </span>
</template>
