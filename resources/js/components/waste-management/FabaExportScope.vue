<script setup lang="ts">
import { Button } from '@/components/ui/button';

interface Props {
    pending: boolean;
    applying: boolean;
}
defineProps<Props>();
defineEmits<{ apply: [] }>();
</script>
<template>
    <div class="w-full space-y-2">
        <p class="text-sm font-medium"><slot /></p>
        <Button
            v-if="pending || applying"
            type="button"
            variant="outline"
            class="h-auto min-h-11 whitespace-normal"
            :disabled="applying"
            @click="$emit('apply')"
        >
            {{
                applying ? 'Memperbarui…' : 'Terapkan filter sebelum mengunduh'
            }}
        </Button>
    </div>
</template>
