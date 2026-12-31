<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import GeoStats from '@/components/waste-management/GeoStats.vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import StockProjection from '@/components/waste-management/StockProjection.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { insights } from '@/routes/waste-management';
import balanceRoutes from '@/routes/waste-management/balance';
import { index as scheduleIndex } from '@/routes/waste-management/hauling-plans';
import { index as recordsIndex, show } from '@/routes/waste-management/records';

interface Amounts {
    opening: number;
    incoming: number;
    outgoing: number;
    closing: number;
}
interface BalanceRow extends Amounts {
    waste_type_id: string;
    waste_type: string;
    code: string;
    unit: string;
    anomaly_count: number;
}
interface Attention {
    id: string;
    record_number: string;
    waste_type: string;
    quantity: number;
    unit: string;
    expiry_date: string | null;
    days_remaining: number | null;
    urgency: string;
    input_by: string;
}
interface Recent {
    id: string;
    record_number: string;
    date: string;
    waste_type: string;
    quantity: number;
    unit: string;
    status: string;
    input_by: string;
}
interface Props {
    analysis: {
        logistics?: {
            stock: { unit: string; balance: number; rate: number | null }[];
            sources: { name: string; unit: string; volume: number }[];
            vendors: {
                name: string;
                unit: string;
                volume: number;
                trips: number;
            }[];
        } | null;
        canPlan: boolean;
        monthly: {
            period: string;
            type: string;
            unit: string;
            total: number;
        }[];
        plans: {
            unit: string;
            planned: number;
            actual: number;
            due: number;
            onTime: number;
        }[];
    };
    organizationName: string;
    report: {
        basis: string;
        start_date: string;
        end_date: string;
        rows: BalanceRow[];
        totals: Array<Amounts & { unit: string }>;
    };
    stats: {
        period_records: number;
        pending_records: number;
        remaining_records: number;
        expired_records: number;
        soon_records: number;
        unknown_expiry_records: number;
        attention_count: number;
        anomaly_count: number;
    };
    attention: Attention[];
    attentionPagination: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    recentRecords: Recent[];
}
const props = defineProps<Props>();
const { hasRole, hasPermission, isSuperAdmin } = usePermissions();
const selectedUnit = ref('');
const units = computed(() => [
    ...new Set(props.analysis.monthly.map((r) => r.unit)),
]);
const monthly = computed(() =>
    props.analysis.monthly.filter(
        (r) =>
            r.unit ===
            (units.value.includes(selectedUnit.value)
                ? selectedUnit.value
                : units.value[0]),
    ),
);
const peak = computed(() => Math.max(1, ...monthly.value.map((r) => r.total)));
const page = usePage();
const { scopedUrl } = useOrganizationContext();
const start = ref(props.report.start_date);
const end = ref(props.report.end_date);
const loading = ref(false);
const dashboardUrl = '/waste-management/b3/dashboard';
const breadcrumbs = [{ title: 'Dashboard Limbah B3', href: dashboardUrl }];
const balanceUrl = computed(() =>
    balanceRoutes.index.url({
        query: {
            start_date: props.report.start_date,
            end_date: props.report.end_date,
        },
    }),
);
const periodRecordsUrl = computed(() =>
    recordsIndex.url({
        query: {
            start_date: props.report.start_date,
            end_date: props.report.end_date,
        },
    }),
);
const number = (value: number) =>
    value.toLocaleString('id-ID', { maximumFractionDigits: 2 });
const statusLabels: Record<string, string> = {
    draft: 'Draf',
    pending_review: 'Menunggu ditinjau',
    approved: 'Disetujui',
    rejected: 'Ditolak',
};
watch(
    () => props.report,
    (report) => {
        start.value = report.start_date;
        end.value = report.end_date;
    },
);
function apply(attentionPage = 1) {
    router.get(
        scopedUrl(dashboardUrl),
        {
            start_date: start.value,
            end_date: end.value,
            attention_page: attentionPage,
        },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                loading.value = true;
            },
            onFinish: () => {
                loading.value = false;
            },
        },
    );
}
function priorityPage(value: number) {
    start.value = props.report.start_date;
    end.value = props.report.end_date;
    apply(value);
}
function urgencyLabel(item: Attention) {
    if (item.days_remaining === null) return 'Batas belum tersedia';
    if (item.days_remaining < 0)
        return 'Lewat ' + Math.abs(item.days_remaining) + ' hari';
    if (item.days_remaining === 0) return 'Batas hari ini';
    return 'Sisa ' + item.days_remaining + ' hari';
}
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbs"
        title="Dashboard Limbah B3"
    >
        <Head title="Dashboard Limbah B3" />
        <div class="space-y-4 p-4" :aria-busy="loading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <Heading title="Dashboard Limbah B3" />
                <Link
                    :href="balanceUrl"
                    class="inline-flex min-h-11 items-center rounded-lg border px-4 text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                    >Buka neraca</Link
                >
            </div>
            <form
                class="flex flex-wrap items-end gap-3"
                @submit.prevent="apply()"
            >
                <div class="min-w-0 flex-1 space-y-1 sm:flex-none">
                    <Label for="b3-start">Tanggal awal</Label>
                    <Input
                        id="b3-start"
                        v-model="start"
                        type="date"
                        required
                        :aria-invalid="!!page.props.errors.start_date"
                        aria-describedby="b3-start-error"
                    />
                    <p
                        v-if="page.props.errors.start_date"
                        id="b3-start-error"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ page.props.errors.start_date }}
                    </p>
                </div>
                <div class="min-w-0 flex-1 space-y-1 sm:flex-none">
                    <Label for="b3-end">Tanggal akhir</Label>
                    <Input
                        id="b3-end"
                        v-model="end"
                        type="date"
                        required
                        :aria-invalid="!!page.props.errors.end_date"
                        aria-describedby="b3-end-error"
                    />
                    <p
                        v-if="page.props.errors.end_date"
                        id="b3-end-error"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ page.props.errors.end_date }}
                    </p>
                </div>
                <Button type="submit" class="min-h-11" :disabled="loading">{{
                    loading ? 'Memuat...' : 'Tampilkan'
                }}</Button>
            </form>
            <p class="text-xs text-muted-foreground">
                Periode {{ report.start_date }} – {{ report.end_date }} · Saldo
                disetujui, posisi {{ report.end_date }}
            </p>
            <div class="grid grid-cols-2 gap-3">
                <Link
                    :href="periodRecordsUrl"
                    class="rounded-xl border bg-card p-3 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <p class="text-sm text-muted-foreground">Catatan periode</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ number(stats.period_records) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Semua status · {{ stats.pending_records }} menunggu
                        ditinjau
                    </p>
                </Link>
                <Link
                    :href="balanceUrl"
                    class="rounded-xl border bg-card p-3 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <p class="text-sm text-muted-foreground">Catatan bersisa</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">
                        {{ number(stats.remaining_records) }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Disetujui · hingga tanggal posisi
                    </p>
                </Link>
            </div>
            <section
                aria-label="Saldo per satuan"
                class="rounded-xl border bg-card"
                data-testid="b3-unit-summary"
            >
                <p
                    v-if="!report.totals.length"
                    class="p-4 text-sm text-muted-foreground"
                >
                    Belum ada transaksi disetujui hingga tanggal posisi.
                </p>
                <div
                    v-for="total in report.totals"
                    :key="total.unit"
                    class="grid grid-cols-2 gap-3 border-b p-4 last:border-b-0 sm:grid-cols-4"
                >
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Saldo akhir ({{ total.unit }})
                        </p>
                        <p
                            class="mt-1 text-xl font-semibold tabular-nums"
                            :class="{ 'text-destructive': total.closing < 0 }"
                        >
                            {{ number(total.closing) }}
                            <span v-if="total.closing < 0" class="text-xs"
                                >Negatif</span
                            >
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Saldo awal ({{ total.unit }})
                        </p>
                        <p class="mt-1 font-medium tabular-nums">
                            {{ number(total.opening) }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Masuk ({{ total.unit }})
                        </p>
                        <p class="mt-1 font-medium tabular-nums">
                            {{ number(total.incoming) }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Keluar ({{ total.unit }})
                        </p>
                        <p class="mt-1 font-medium tabular-nums">
                            {{ number(total.outgoing) }}
                        </p>
                    </div>
                </div>
            </section>
            <section
                id="b3-attention"
                class="scroll-mt-4 rounded-xl border bg-card"
                aria-labelledby="b3-attention-title"
            >
                <div class="space-y-2 border-b p-4">
                    <h2 id="b3-attention-title" class="font-semibold">
                        Prioritas pengelolaan
                        <span class="tabular-nums"
                            >({{ number(stats.attention_count) }})</span
                        >
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        Posisi {{ report.end_date }} ·
                        {{ stats.expired_records }} lewat batas ·
                        {{ stats.soon_records }} ≤ 7 hari ·
                        {{ stats.unknown_expiry_records }} batas belum tersedia
                    </p>
                </div>
                <p
                    v-if="!attention.length"
                    class="p-4 text-sm text-muted-foreground"
                >
                    Tidak ada prioritas pada tanggal posisi.
                </p>
                <div v-else class="divide-y">
                    <div
                        class="grid items-center gap-1 sm:grid-cols-[1fr_auto]"
                        v-for="item in attention"
                        :key="item.id"
                    >
                        <Link
                            :href="show.url(item.id)"
                            class="flex flex-wrap items-center justify-between gap-2 p-4 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium">
                                    {{ item.waste_type }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ item.record_number
                                    }}<span v-if="item.expiry_date">
                                        · Batas {{ item.expiry_date }}</span
                                    >
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm font-semibold tabular-nums">
                                    {{ number(item.quantity) }} {{ item.unit }}
                                </p>
                                <span
                                    class="mt-1 inline-block rounded px-2 py-1 text-xs font-medium"
                                    :class="
                                        item.urgency === 'expired'
                                            ? 'bg-destructive/10 text-destructive'
                                            : 'bg-muted text-foreground'
                                    "
                                    >{{ urgencyLabel(item) }}</span
                                >
                            </div> </Link
                        ><Link
                            v-if="analysis.canPlan"
                            :href="
                                scheduleIndex.url({
                                    query: { waste_record: item.id },
                                })
                            "
                            class="mx-3 inline-flex min-h-11 items-center justify-center rounded-lg border px-3 text-sm font-medium hover:bg-muted"
                            >Buat rencana</Link
                        >
                    </div>
                </div>
                <nav
                    v-if="attentionPagination.last_page > 1"
                    aria-label="Halaman prioritas"
                    class="flex flex-wrap items-center justify-between gap-2 border-t p-3"
                >
                    <p class="text-xs text-muted-foreground" role="status">
                        {{ attentionPagination.from }}–{{
                            attentionPagination.to
                        }}
                        dari {{ attentionPagination.total }} · Halaman
                        {{ attentionPagination.current_page }} /
                        {{ attentionPagination.last_page }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            variant="outline"
                            class="min-h-11"
                            :disabled="
                                loading || attentionPagination.current_page <= 1
                            "
                            @click="
                                priorityPage(
                                    attentionPagination.current_page - 1,
                                )
                            "
                            >Sebelumnya</Button
                        ><Button
                            variant="outline"
                            class="min-h-11"
                            :disabled="
                                loading ||
                                attentionPagination.current_page >=
                                    attentionPagination.last_page
                            "
                            @click="
                                priorityPage(
                                    attentionPagination.current_page + 1,
                                )
                            "
                            >Berikutnya</Button
                        >
                    </div>
                </nav>
            </section>
            <Link
                v-if="stats.anomaly_count > 0"
                :href="balanceUrl"
                role="status"
                class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive focus-visible:ring-2 focus-visible:ring-ring"
                ><span
                    >{{ number(stats.anomaly_count) }} temuan neraca · Periksa
                    satuan, tanggal, atau saldo</span
                ><span class="font-semibold underline"
                    >Tinjau neraca</span
                ></Link
            >
            <p v-else class="text-xs text-muted-foreground">
                Tidak ada temuan neraca.
            </p>
            <details class="rounded-xl border bg-card">
                <summary
                    class="min-h-11 cursor-pointer p-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring"
                >
                    Rincian neraca per jenis limbah
                </summary>
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader
                            ><TableRow
                                ><TableHead>Jenis limbah</TableHead
                                ><TableHead>Satuan</TableHead
                                ><TableHead class="text-right"
                                    >Saldo awal</TableHead
                                ><TableHead class="text-right">Masuk</TableHead
                                ><TableHead class="text-right">Keluar</TableHead
                                ><TableHead class="text-right"
                                    >Saldo akhir</TableHead
                                ></TableRow
                            ></TableHeader
                        >
                        <TableBody>
                            <TableRow
                                v-for="row in report.rows"
                                :key="row.waste_type_id + row.unit"
                            >
                                <TableCell
                                    ><span class="font-medium">{{
                                        row.waste_type
                                    }}</span
                                    ><span
                                        class="block text-xs text-muted-foreground"
                                        >{{ row.code }}</span
                                    ></TableCell
                                ><TableCell>{{ row.unit }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    number(row.opening)
                                }}</TableCell
                                ><TableCell class="text-right tabular-nums">{{
                                    number(row.incoming)
                                }}</TableCell
                                ><TableCell class="text-right tabular-nums">{{
                                    number(row.outgoing)
                                }}</TableCell
                                ><TableCell
                                    class="text-right font-semibold tabular-nums"
                                    :class="{
                                        'text-destructive': row.closing < 0,
                                    }"
                                    >{{ number(row.closing)
                                    }}<span
                                        v-if="row.closing < 0"
                                        class="block text-xs"
                                        >Negatif</span
                                    ></TableCell
                                >
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </details>
            <details id="b3-recent" class="rounded-xl border bg-card">
                <summary
                    class="min-h-11 cursor-pointer p-4 font-semibold focus-visible:ring-2 focus-visible:ring-ring"
                >
                    Catatan terbaru
                    <span class="text-xs font-normal text-muted-foreground"
                        >({{ recentRecords.length }} ditampilkan)</span
                    >
                </summary>
                <p
                    v-if="!recentRecords.length"
                    class="p-4 text-sm text-muted-foreground"
                >
                    Belum ada catatan dalam periode ini.
                </p>
                <div v-else class="divide-y border-t">
                    <Link
                        v-for="item in recentRecords"
                        :key="item.id"
                        :href="show.url(item.id)"
                        class="flex flex-wrap items-center justify-between gap-2 p-4 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
                        ><div class="min-w-0 flex-1">
                            <p class="text-sm font-medium">
                                {{ item.waste_type }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ item.date }} · {{ item.record_number }}
                            </p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm tabular-nums">
                                {{ number(item.quantity) }} {{ item.unit }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ statusLabels[item.status] ?? item.status }}
                            </p>
                        </div></Link
                    >
                </div>
                <Link
                    :href="periodRecordsUrl"
                    class="inline-flex min-h-11 items-center px-4 text-sm font-medium text-primary hover:underline focus-visible:ring-2 focus-visible:ring-ring"
                    >Semua catatan periode ini</Link
                >
            </details>
            <details
                class="rounded-lg border p-3 text-xs text-muted-foreground"
            >
                <summary
                    class="cursor-pointer font-medium focus-visible:outline-2 focus-visible:outline-ring"
                >
                    Tentang data
                </summary>
                <div class="mt-2 space-y-2 leading-relaxed">
                    <p>
                        Saldo dihitung per satuan.
                        <InfoHint label="perhitungan saldo"
                            >Tanggal transaksi termasuk kedua batas periode.
                            Saldo awal + masuk - keluar = saldo akhir. Tiap
                            satuan dihitung terpisah.</InfoHint
                        >
                    </p>
                    <p>
                        {{ report.basis }} Urgensi dihitung terhadap tanggal
                        akhir yang dipilih, bukan status persetujuan pada masa
                        lampau.
                    </p>
                </div>
            </details>
        </div>
        <section
            v-if="analysis.logistics"
            aria-label="Proyeksi B3"
            class="mx-4 my-4 space-y-3 rounded-xl border bg-card p-4"
        >
            <h2 class="font-semibold">Kebutuhan pengangkutan B3</h2>
            <p class="text-sm text-muted-foreground">
                Simulasi saldo 30 hari
                <InfoHint label="simulasi saldo"
                    >Simulasi menggunakan transaksi masuk dan pengangkutan yang
                    disetujui selama 30 hari terakhir. Kapasitas hanya digunakan
                    untuk simulasi.</InfoHint
                >
            </p>
            <StockProjection
                v-for="r in analysis.logistics.stock"
                :key="r.unit"
                name="Saldo"
                :unit="r.unit"
                :rate="r.rate"
                :balance="r.balance"
            />
            <div class="grid gap-4 text-sm md:grid-cols-2">
                <div>
                    <strong>Sumber terbesar · periode terpilih</strong>
                    <p
                        v-for="(r, i) in analysis.logistics.sources"
                        :key="i"
                        class="mt-2 border-t pt-2"
                    >
                        {{ r.name }} · {{ r.volume }} {{ r.unit }}
                    </p>
                </div>
                <div>
                    <strong>Pengangkutan per vendor · periode terpilih</strong>
                    <p v-if="!analysis.logistics.vendors.length">
                        Belum ada perjalanan disetujui.
                    </p>
                    <p
                        class="mt-2 border-t pt-2"
                        v-for="(r, i) in analysis.logistics.vendors"
                        :key="i"
                    >
                        {{ r.name }} · {{ r.trips }} perjalanan · {{ r.volume }}
                        {{ r.unit }}
                    </p>
                </div>
            </div>
        </section>
        <section
            v-if="analysis.monthly.length || analysis.plans.length"
            id="tren-b3"
            class="mx-4 mb-5 space-y-4 rounded-xl border bg-card p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">Timbulan per jenis limbah</h2>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="u in units"
                        :key="u"
                        class="min-h-11"
                        :variant="
                            monthly[0]?.unit === u ? 'default' : 'outline'
                        "
                        @click="selectedUnit = u"
                        >{{ u }}</Button
                    >
                </div>
            </div>
            <div class="max-h-72 space-y-3 overflow-auto">
                <div v-for="(row, i) in monthly" :key="i" class="text-sm">
                    <div class="mb-1 flex justify-between gap-3">
                        <span>{{ row.period }} · {{ row.type }}</span
                        ><strong
                            >{{ row.total.toLocaleString('id-ID') }}
                            {{ row.unit }}</strong
                        >
                    </div>
                    <div class="h-2 rounded bg-muted">
                        <div
                            class="h-full rounded bg-teal-600"
                            :style="{ width: (row.total / peak) * 100 + '%' }"
                        ></div>
                    </div>
                </div>
            </div>
            <h3
                v-if="analysis.plans.length"
                class="border-t pt-4 font-semibold"
            >
                Rencana dan realisasi pengangkutan
            </h3>
            <div
                v-for="p in analysis.plans"
                :key="p.unit"
                class="grid gap-2 rounded-lg bg-muted/60 p-4 text-sm sm:grid-cols-3"
            >
                <span
                    >Rencana <b>{{ p.planned }} {{ p.unit }}</b></span
                ><span
                    >Realisasi <b>{{ p.actual }} {{ p.unit }}</b></span
                ><span
                    >Tepat waktu
                    <b v-if="p.due"
                        >{{ p.onTime }} dari {{ p.due }} batch ({{
                            Math.round((p.onTime * 1000) / p.due) / 10
                        }}%)</b
                    >
                    <b v-else>Belum ada rencana jatuh tempo</b>
                    <Link
                        v-if="
                            !isSuperAdmin() &&
                            (hasRole('supervisor') || hasRole('coordinator')) &&
                            hasPermission('waste_hauling.view_all') &&
                            hasPermission('waste_records.view_all')
                        "
                        class="block py-2 underline"
                        :href="
                            insights.url({
                                query: {
                                    unit: p.unit,
                                    from: report.start_date,
                                    to: report.end_date,
                                },
                            })
                        "
                        >Lihat rencana</Link
                    ></span
                >
            </div>
        </section>
        <GeoStats
    /></WasteManagementLayout>
</template>
