<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import WorkflowNavigation from '@/components/waste-management/WorkflowNavigation.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItem[];
    title: string;
}

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
const page = usePage();
const returnUrl = computed(() => {
    const from = new URL(page.url, 'https://localhost').searchParams;
    const review = from.get('review');
    if (!review || !['all', 'b3', 'hauling', 'faba'].includes(review))
        return null;
    return (
        dashboard.url({
            query: {
                review,
                review_page: from.get('review_page') || 1,
                month: from.get('report') || undefined,
            },
        }) + '#decisions'
    );
});
</script>

<template>
    <AppLayout :breadcrumbs="props.breadcrumbs">
        <WorkflowNavigation />
        <Link
            v-if="returnUrl"
            :href="returnUrl"
            class="mx-4 inline-flex min-h-11 items-center text-sm font-medium underline"
            >Kembali ke antrean</Link
        ><slot />
    </AppLayout>
</template>
