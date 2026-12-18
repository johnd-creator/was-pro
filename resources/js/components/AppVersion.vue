<script setup lang="ts">
import version from '../../../VERSION?raw';
</script>
<template>
    <p data-testid="app-version" class="text-xs font-medium tabular-nums">
        WASPRO v{{ version.trim() }}
    </p>
</template>
