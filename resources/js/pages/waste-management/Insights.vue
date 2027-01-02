<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { displayQuantity } from '@/lib/quantity';
import routes, { insights } from '@/routes/waste-management';
interface Props {
    filters: {
        from: string;
        to: string;
        unit: string | null;
        page: number;
        late: boolean;
    };
    due: number;
    late: number;
    onTime: number;
    percent: number | null;
    canExport: boolean;
    pages: number;
    rows: {
        id: string;
        number: string;
        date: string;
        last: string | null;
        unit: string;
        quantity: number;
        pending: number;
        remaining: number;
        approved: number;
        onTime: boolean;
        late: boolean;
        closed: boolean;
    }[];
    pending: {
        count: number;
        median: number | null;
        oldest: number | null;
        items: { id: string; number: string; hours: number }[];
    };
    returns: {
        count: number;
        unique: number;
        items: { id: string; number: string; reason: string | null }[];
    };
}
const props = defineProps<Props>();
const from = ref(props.filters.from),
    to = ref(props.filters.to);
function url(page = 1, late = props.filters.late, download = false) {
    return insights.url({
        query: {
            ...props.filters,
            page,
            late: Number(late),
            export: Number(download),
        },
    });
}
function apply() {
    router.get(insights.url(), {
        from: from.value,
        to: to.value,
        unit: props.filters.unit,
    });
}
</script>
<template>
    <WasteManagementLayout
        title="Analisis pengangkutan"
        :breadcrumbs="[
            { title: 'Analisis pengangkutan', href: insights.url() },
        ]"
    >
        <Head title="Analisis pengangkutan" />
        <main class="mx-auto max-w-5xl space-y-5 p-4 sm:p-6">
            <h1 class="text-xl font-semibold">
                Analisis pengangkutan
                {{ filters.unit ? '· ' + filters.unit : '' }}
            </h1>
            <form
                class="flex flex-wrap items-end gap-3 text-sm"
                @submit.prevent="apply"
            >
                <label class="grid gap-1"
                    >Dari<input
                        v-model="from"
                        required
                        type="date"
                        :max="to"
                        class="min-h-11 rounded-lg border bg-background px-3"
                /></label>
                <label class="grid gap-1"
                    >Sampai<input
                        v-model="to"
                        required
                        type="date"
                        :min="from"
                        class="min-h-11 rounded-lg border bg-background px-3"
                /></label>
                <button
                    class="min-h-11 rounded-lg bg-primary px-4 text-primary-foreground"
                >
                    Terapkan
                </button>
                <Link
                    v-if="filters.unit"
                    :href="
                        insights({
                            query: { from: filters.from, to: filters.to },
                        })
                    "
                    class="py-3 underline"
                    >Semua satuan</Link
                >
            </form>
            <div class="grid gap-3 sm:grid-cols-2">
                <Link
                    :href="url(1, false)"
                    class="rounded-xl border p-4"
                    :class="!filters.late ? 'border-primary bg-muted' : ''"
                    ><span class="text-sm">Ketepatan angkut</span
                    ><strong class="block text-xl">{{
                        percent === null
                            ? 'Belum ada rencana jatuh tempo'
                            : percent + '% · ' + onTime + ' dari ' + due
                    }}</strong></Link
                >
                <Link
                    :href="url(1, true)"
                    class="rounded-xl border p-4"
                    :class="filters.late ? 'border-primary bg-muted' : ''"
                    ><span class="text-sm"
                        >Terlambat dan masih bisa diangkut</span
                    ><strong class="block text-xl"
                        >{{ late }} rencana</strong
                    ></Link
                >
            </div>
            <p class="text-sm text-muted-foreground">
                Cara menghitung ketepatan waktu
                <InfoHint label="ketepatan waktu"
                    >Tepat waktu jika seluruh jumlah disetujui dengan tanggal
                    angkut paling lambat pada jadwal terakhir. Penutupan parsial
                    tetap dihitung sebagai rencana jatuh tempo. Jumlah dalam
                    pemeriksaan mengurangi sisa yang bisa diangkut.</InfoHint
                >
            </p>
            <div class="flex flex-wrap justify-between gap-2 text-sm">
                <Link
                    class="py-2 underline"
                    :href="
                        routes.haulingPlans.index({
                            query: { from: filters.from, to: filters.to },
                        })
                    "
                    >Kalender periode ini</Link
                >
                <a
                    v-if="canExport"
                    class="py-2 underline"
                    :href="url(1, filters.late, true)"
                    >Unduh daftar CSV</a
                >
            </div>
            <ul class="divide-y rounded-xl border px-4">
                <li v-if="!rows.length" class="py-4">
                    Tidak ada rencana dalam pilihan ini.
                </li>
                <li
                    v-for="row in rows"
                    :key="row.id"
                    class="flex flex-wrap justify-between gap-3 py-4 text-sm"
                >
                    <div>
                        <Link
                            class="font-semibold underline"
                            :href="routes.haulingPlans.show(row.id)"
                            >{{ row.number }} ·
                            {{ displayQuantity(row.quantity, row.unit) }}</Link
                        >
                        <p>
                            Jadwal {{ row.date }} · Angkut terakhir
                            {{ row.last ?? '—' }}
                        </p>
                        <p>
                            Disetujui {{ row.approved }} · Menunggu
                            {{ row.pending }} · Sisa {{ row.remaining }}
                            {{ row.unit }}
                        </p>
                    </div>
                    <strong>{{
                        row.onTime
                            ? 'Tepat waktu'
                            : row.closed
                              ? 'Ditutup sebagian'
                              : row.late
                                ? 'Terlambat'
                                : row.remaining === 0 && !row.pending
                                  ? 'Selesai terlambat'
                                  : 'Belum terpenuhi'
                    }}</strong>
                </li>
            </ul>
            <nav v-if="pages > 1" class="flex gap-4">
                <Link v-if="filters.page > 1" :href="url(filters.page - 1)"
                    >Sebelumnya</Link
                >{{ filters.page }} / {{ pages
                }}<Link
                    v-if="filters.page < pages"
                    :href="url(filters.page + 1)"
                    >Berikutnya</Link
                >
            </nav>
            <h2 class="font-semibold">
                Pemeriksaan catatan B3 pada periode ini
            </h2>
            <details class="rounded-lg border p-4 text-sm">
                <summary class="cursor-pointer">
                    Menunggu ({{ pending.count }})
                    <span v-if="pending.count"
                        >· Median {{ pending.median }} jam · Terlama
                        {{ pending.oldest }} jam</span
                    >
                </summary>
                <p class="py-2">Hingga 10 pengajuan terlama</p>
                <Link
                    v-for="item in pending.items"
                    :key="item.id"
                    class="block py-2 underline"
                    :href="routes.records.show(item.id)"
                    >{{ item.number }} · {{ item.hours }} jam</Link
                >
            </details>
            <details class="rounded-lg border p-4 text-sm">
                <summary class="cursor-pointer">
                    Pengembalian · {{ returns.count }} keputusan untuk
                    {{ returns.unique }} catatan
                </summary>
                <p class="py-2">
                    Belum diklasifikasikan · Hingga 10 keputusan terakhir
                </p>
                <Link
                    v-for="(item, i) in returns.items"
                    :key="i"
                    class="block py-2 wrap-anywhere underline"
                    :href="routes.records.show(item.id)"
                    >{{ item.number }} · {{ item.reason }}</Link
                >
            </details>
        </main></WasteManagementLayout
    >
</template>
