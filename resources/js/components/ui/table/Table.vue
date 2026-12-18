<script setup lang="ts">
import { useResizeObserver } from '@vueuse/core';
import { ref } from 'vue';
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

defineOptions({ inheritAttrs: false });
interface Props {
    class?: HTMLAttributes['class'];
    label?: string;
}
const props = defineProps<Props>();
const container = ref<HTMLDivElement>();
const table = ref<HTMLTableElement>();
const scrollable = ref(false);
useResizeObserver([container, table], () => {
    const el = container.value;
    scrollable.value = !!el && el.scrollWidth > el.clientWidth;
});
</script>
<template>
    <div class="min-w-0">
        <p
            v-if="scrollable"
            class="border-b bg-muted/50 px-3 py-2 text-xs text-muted-foreground"
        >
            Geser tabel ke samping untuk melihat kolom lainnya.
        </p>
        <div
            ref="container"
            :class="
                cn(
                    'relative w-full overflow-auto focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
                    props.class,
                )
            "
            :tabindex="scrollable ? 0 : undefined"
            :role="scrollable ? 'region' : undefined"
            :aria-label="scrollable ? (label ?? 'Tabel data') : undefined"
        >
            <table
                ref="table"
                v-bind="$attrs"
                :aria-label="
                    label ?? ($attrs['aria-label'] as string | undefined)
                "
                class="w-full caption-bottom text-sm"
            >
                <slot />
            </table>
        </div>
    </div>
</template>
