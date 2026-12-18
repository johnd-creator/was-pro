<script setup lang="ts">
import Link from '@/components/OrganizationLink.vue';
interface Props {
    href?: string;
}
defineProps<Props>();
</script>
<template>
    <component
        :is="href ? Link : 'div'"
        :href="href"
        :class="{ 'pointer-events-none !no-underline': !href }"
        ><slot
    /></component>
</template>
