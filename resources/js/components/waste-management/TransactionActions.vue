<script setup lang="ts">
import { LoaderCircle, Save } from 'lucide-vue-next';
import Link from '@/components/OrganizationLink.vue';
import { Button } from '@/components/ui/button';

interface Props {
    label: string;
    processing: boolean;
    submitting?: boolean;
    blocked?: boolean;
    errors: Record<string, string | undefined>;
    cancelHref?: string;
}
defineProps<Props>();
</script>
<template>
    <div class="space-y-3">
        <div
            v-if="Object.keys(errors).length"
            role="alert"
            class="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm"
        >
            <p class="font-semibold">Periksa isian berikut</p>
            <ul class="mt-1 list-disc space-y-1 pl-4">
                <li v-for="(message, field) in errors" :key="field">
                    {{ message }}
                </li>
            </ul>
        </div>
        <div class="flex flex-wrap gap-2">
            <Button
                type="submit"
                :disabled="processing || blocked"
                :aria-busy="processing"
                class="min-h-11 w-full sm:w-auto sm:flex-1"
            >
                <LoaderCircle
                    v-if="processing"
                    class="animate-spin"
                    aria-hidden="true"
                />
                <Save v-else aria-hidden="true" />
                {{
                    processing
                        ? submitting
                            ? 'Mengajukan…'
                            : 'Menyimpan…'
                        : label
                }}
            </Button>
            <Button
                v-if="cancelHref && !processing"
                as-child
                variant="outline"
                class="min-h-11 w-full sm:w-auto"
            >
                <Link :href="cancelHref">Batal</Link>
            </Button>
        </div>
    </div>
</template>
