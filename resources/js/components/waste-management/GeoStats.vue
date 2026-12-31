<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import GeoController from '@/actions/App/Http/Controllers/WasteManagement/GeoController';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
const { scopedUrl } = useOrganizationContext();
const indicators = {
    review: ['Median waktu tinjau', 'jam'],
    first: ['Rata-rata ke angkut pertama', 'hari'],
    completion: ['Rata-rata hingga saldo nol', 'hari'],
    active: ['Rata-rata umur saldo aktif', 'hari'],
} as const;
type Metric = { value: number | null; count: number };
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
                  timing?: Record<keyof typeof indicators, Metric> | null;
                  areas: { name: string; count: number }[];
              }
            | undefined,
);
function duration(metric: Metric, unit: string): string {
    if (metric.value === null) return '—';
    return metric.value.toLocaleString('id-ID') + ' ' + unit;
}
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
                class="inline-flex min-h-11 items-center underline"
                :href="scopedUrl(GeoController.settings.url())"
                >Pengaturan lokasi</Link
            >
        </div>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div
                v-for="(v, k) in {
                    'Dengan lokasi': stats.located + ' / ' + stats.total,
                    'Di luar area': stats.outside,
                    'Akurasi rendah': stats.low,
                    'GPS terkendala': stats.exceptions,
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
        <div v-if="stats.timing" class="space-y-3 border-t pt-4">
            <h3 class="font-semibold">Waktu proses B3</h3>
            <p class="text-muted-foreground">
                <InfoHint label="waktu proses B3"
                    >Catatan masuk pada periode terpilih, dipantau hingga hari
                    ini. Waktu tinjau dihitung dari pengajuan hingga keputusan.
                    Umur saldo aktif dihitung dari tanggal masuk.</InfoHint
                >
            </p>
            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div
                    v-for="([title, unit], key) in indicators"
                    :key="key"
                    class="flex flex-col rounded-lg border p-3"
                >
                    <dt class="mb-2 grow text-muted-foreground">{{ title }}</dt>
                    <dd class="text-xl font-semibold tabular-nums">
                        {{ duration(stats.timing[key], unit) }}
                    </dd>
                    <dd class="mt-1 text-xs text-muted-foreground">
                        {{ stats.timing[key].count.toLocaleString('id-ID') }}
                        catatan
                    </dd>
                </div>
            </dl>
        </div>
    </section>
</template>
