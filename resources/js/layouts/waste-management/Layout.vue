<script setup lang="ts">
import WorkflowNavigation from '@/components/waste-management/WorkflowNavigation.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItem[];
    title: string;
}

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppLayout :breadcrumbs="props.breadcrumbs">
        <WorkflowNavigation />
        <slot />
    </AppLayout>
</template>
