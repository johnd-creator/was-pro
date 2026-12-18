<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import GeoController from '@/actions/App/Http/Controllers/WasteManagement/GeoController';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
const { scopedUrl } = useOrganizationContext();
const stats = computed(
    () =>
        usePage().props.geoStats as
            | {
                  located: number;
                  total: number;
                  outside: number;
                  exceptions: number;
                  low: number;
                  admin: boolean;
                  days: number | null;
                  areas: { name: string; count: number }[];
              }
            | undefined,
);
</script>
<template>
    <section
        v-if="stats"
        class="mx-4 my-5 space-y-4 rounded-xl border bg-card p-5 text-sm"
    >
        <div class="flex flex-wrap justify-between gap-2">
            <h2 class="text-base font-semibold">
                Sebaran lokasi pencatatan B3
            </h2>
            <Link
                v-if="stats.admin"
                class="underline"
                :href="scopedUrl(GeoController.settings.url())"
                >Pengaturan lokasi</Link
            >
        </div>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div
                v-for="(v, k) in {
                    'Dengan lokasi': stats.located + ' / ' + stats.total,
                    'Di luar area': stats.outside,
                    'Akurasi rendah': stats.low,
                    'GPS terkendala': stats.exceptions,
                    'Rata-rata ke angkut pertama':
                        stats.days === null ? '—' : stats.days + ' hari',
                }"
                :key="k"
                class="rounded-lg bg-muted/60 p-3"
            >
                <span class="text-muted-foreground">{{ k }}</span
                ><strong class="block text-xl">{{ v }}</strong>
            </div>
        </div>
        <div
            v-for="area in stats.areas"
            :key="area.name"
            class="grid grid-cols-[minmax(90px,1fr)_3fr_auto] items-center gap-3"
        >
            <span>{{ area.name }}</span>
            <div class="h-2 rounded-full bg-muted">
                <div
                    class="h-full rounded-full bg-teal-600"
                    :style="{ width: (area.count / stats.located) * 100 + '%' }"
                ></div>
            </div>
            {{ area.count }}
        </div>
    </section>
</template>
