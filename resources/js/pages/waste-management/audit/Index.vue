<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { index } from '@/actions/App/Http/Controllers/WasteManagement/OperationalAuditController';
import { show as plan } from '@/actions/App/Http/Controllers/WasteManagement/WasteHaulingPlansController';
import { show as hauling } from '@/actions/App/Http/Controllers/WasteManagement/WasteHaulingsController';
import { show as record } from '@/actions/App/Http/Controllers/WasteManagement/WasteRecordsController';
import Link from '@/components/OrganizationLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { activityTime, eventTitle, statuses } from '@/lib/activity';
import type { Activity } from '@/lib/activity';
interface Entry extends Activity {
    id: string;
    actor_id: string | null;
    module: string;
    action: string;
    reference_id: string;
    occurred_at: string;
    before: Record<string, string | number | null>;
    after: Record<string, string | number | null>;
}
const props = defineProps<{
    entries: Entry[];
    canExport: boolean;
    page: number;
    hasMore: boolean;
    total: number;
    filters: Record<string, string>;
}>();
const { scopedUrl } = useOrganizationContext();
const filters = reactive({
    actor: props.filters.actor ?? '',
    number: props.filters.number ?? '',
    status: props.filters.status ?? '',
    previous: props.filters.previous ?? '',
    module: props.filters.module ?? '',
    action: props.filters.action ?? '',
    reference_id: props.filters.reference_id ?? '',
    actor_id: props.filters.actor_id ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});
function load(page = 1): void {
    router.get(
        scopedUrl(index.url()),
        { ...filters, page },
        { preserveState: true },
    );
}
const labels: Record<string, string> = {
    group_number: 'Nomor rencana',
    planned_date: 'Tanggal rencana',
    quantity: 'Jumlah',
    unit: 'Satuan',
    requested_date: 'Tanggal usulan',
    reschedule_reason: 'Alasan perubahan',
    schedule_decision: 'Keputusan jadwal',
    schedule_note: 'Catatan keputusan',
    submitted_at: 'Waktu pengajuan',
    approved_at: 'Waktu keputusan',
    approval_notes: 'Catatan persetujuan',
    notes: 'Catatan',
    status: 'Status',
    date: 'Tanggal',
    closure_reason: 'Alasan penutupan',
    rejection_reason: 'Alasan penolakan',
    hauling_date: 'Tanggal angkut',
    record_number: 'Nomor catatan',
    hauling_number: 'Nomor pengangkutan',
    expiry_date: 'Batas penyimpanan',
    source: 'Sumber',
    description: 'Keterangan',
    driver_name: 'Pengemudi',
    vehicle_number: 'Nomor kendaraan',
    destination: 'Tujuan',
    receiver: 'Penerima',
    document_number: 'Nomor dokumen',
    closed_at: 'Waktu penutupan',
    deleted_at: 'Waktu penghapusan',
};
function display(key: string, value: unknown) {
    if (value == null) return '—';
    if (key.endsWith('_at')) return activityTime(String(value));
    if (key.endsWith('_date') || key === 'date') {
        const day = new Date(String(value).slice(0, 10) + 'T12:00:00');
        if (Number.isFinite(day.getTime()))
            return day.toLocaleDateString('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            });
    }
    if (key === 'status' || key === 'schedule_decision')
        return (
            statuses[String(value)] ??
            (value === 'pending' ? 'Menunggu keputusan' : value)
        );
    return value;
}
function fields(entry: Entry): string[] {
    return [
        ...new Set([...Object.keys(entry.before), ...Object.keys(entry.after)]),
    ].filter(
        (key) =>
            labels[key] &&
            (entry.before[key] ?? null) !== (entry.after[key] ?? null),
    );
}
</script>
<template>
    <WasteManagementLayout
        title="Riwayat Audit B3"
        :breadcrumbs="[{ title: 'Riwayat Audit B3', href: index.url() }]"
    >
        <Head title="Riwayat Audit B3" />
        <div class="space-y-4 p-4">
            <Heading title="Riwayat Audit B3" />
            <form
                class="grid gap-3 rounded border p-4 sm:grid-cols-2"
                @submit.prevent="load()"
            >
                <label
                    >Modul<select
                        v-model="filters.module"
                        class="block w-full rounded border bg-background p-2"
                    >
                        <option value="">Semua yang diizinkan</option>
                        <option value="waste_records">Catatan limbah</option>
                        <option value="waste_haulings">Pengangkutan</option>
                        <option value="waste_hauling_plans">
                            Rencana angkut
                        </option>
                    </select></label
                >
                <label
                    >Aktivitas<select
                        v-model="filters.action"
                        class="block min-h-11 w-full rounded border bg-background px-2"
                    >
                        <option value="">Semua aktivitas</option>
                        <option value="create">Pembuatan</option>
                        <option value="update">Perubahan</option>
                        <option value="delete">Penghapusan</option>
                    </select></label
                >
                <label>Nama pelaku<Input v-model="filters.actor" /></label
                ><label
                    >Nomor transaksi<Input v-model="filters.number"
                /></label>
                <label v-for="key in ['previous', 'status'] as const" :key="key"
                    >{{ key === 'previous' ? 'Status awal' : 'Status akhir'
                    }}<select
                        v-model="filters[key]"
                        class="block min-h-11 w-full rounded border bg-background px-2"
                    >
                        <option value="">Semua status</option>
                        <option
                            v-for="(label, value) in statuses"
                            :key="value"
                            :value="value"
                        >
                            {{ label }}
                        </option>
                    </select></label
                >
                <label>Dari<Input v-model="filters.from" type="date" /></label>
                <label>Sampai<Input v-model="filters.to" type="date" /></label>
                <Button>Terapkan filter</Button>
                <Button v-if="canExport" variant="outline" as-child
                    ><a
                        :href="
                            scopedUrl(
                                index.url({ query: { ...filters, export: 1 } }),
                            )
                        "
                        >Unduh Excel</a
                    ></Button
                >
            </form>
            <p class="text-sm text-muted-foreground">
                {{ total }} peristiwa yang dapat diakses.
            </p>
            <article
                v-for="entry in entries"
                :key="entry.id"
                class="space-y-3 rounded border p-4"
            >
                <h2 class="font-semibold">
                    {{
                        entry.module === 'waste_records'
                            ? 'Catatan limbah'
                            : entry.module === 'waste_hauling_plans'
                              ? 'Rencana angkut'
                              : 'Pengangkutan'
                    }}
                    · {{ eventTitle(entry) }}
                </h2>
                <p>
                    {{ entry.actor_name || 'Pelaku tidak tercatat' }}
                    <span v-if="entry.actor_role">
                        · {{ entry.actor_role }}</span
                    >
                    ·
                    {{ activityTime(entry.occurred_at) }}
                </p>
                <Link
                    class="text-sm font-medium underline"
                    :href="
                        (entry.module === 'waste_records'
                            ? record
                            : entry.module === 'waste_hauling_plans'
                              ? plan
                              : hauling
                        ).url(entry.reference_id)
                    "
                    >{{
                        entry.after.group_number ||
                        entry.after.record_number ||
                        entry.after.hauling_number ||
                        'Buka transaksi'
                    }}</Link
                >
                <details v-if="fields(entry).length">
                    <summary
                        class="min-h-11 cursor-pointer py-3 text-sm font-medium"
                    >
                        Rincian perubahan ({{ fields(entry).length }})
                    </summary>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th>Kolom</th>
                                    <th>Sebelum</th>
                                    <th>Sesudah</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="field in fields(entry)"
                                    :key="field"
                                    class="border-t"
                                >
                                    <td class="p-2">
                                        {{ labels[field] }}
                                    </td>
                                    <td
                                        class="max-w-lg break-words whitespace-pre-wrap"
                                    >
                                        {{
                                            display(field, entry.before[field])
                                        }}
                                    </td>
                                    <td
                                        class="max-w-lg break-words whitespace-pre-wrap"
                                    >
                                        {{ display(field, entry.after[field]) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
                <p
                    v-if="fields(entry).length === 0"
                    class="text-sm text-muted-foreground"
                >
                    Tidak ada perubahan kolom yang ditampilkan.
                </p>
            </article>
            <p v-if="entries.length === 0">
                Tidak ada riwayat sesuai filter dan izin Anda.
            </p>
            <div class="flex items-center gap-3">
                <Button
                    :disabled="page <= 1"
                    variant="outline"
                    @click="load(page - 1)"
                    >Sebelumnya</Button
                ><span>Halaman {{ page }}</span
                ><Button
                    :disabled="!hasMore"
                    variant="outline"
                    @click="load(page + 1)"
                    >Berikutnya</Button
                >
            </div>
        </div>
    </WasteManagementLayout>
</template>
