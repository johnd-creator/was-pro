<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowRight,
    CalendarRange,
    FileBarChart2,
    FileSpreadsheet,
    FileText,
    Layers3,
    Sparkles,
} from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';
import FabaBalanceReconciliation from '@/components/FabaBalanceReconciliation.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import FabaExportScope from '@/components/waste-management/FabaExportScope.vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { formatFabaMaterial, getFabaDisplayWarnings } from '@/lib/faba';
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';
import type {
    FabaAnalysisMatrix,
    FabaAnomalyItem,
    FabaCapacitySummary,
    FabaMonthlyRecap,
    FabaPurpose,
    FabaStockCardRow,
    FabaVendor,
    FabaYearlyTotals,
} from '@/types/faba';

type OptionRef = {
    id: string;
    name: string;
};

const ALL = '__all__';
const { scopedUrl } = useOrganizationContext();

const props = defineProps<{
    archiveAvailable: boolean;
    closingVersions: Array<{
        id: string;
        version: number;
        approved_at: string | null;
    }>;
    currentYear: number;
    filters: {
        year: number;
        month: number;
        material_type: string | null;
        vendor_id: string | null;
        internal_destination_id: string | null;
        purpose_id: string | null;
    };
    availablePeriods: Array<{
        year: number;
        month: number;
        period_label: string;
    }>;
    resolvedFromLatestPeriod: boolean;
    options: {
        materials: string[];
        vendors: FabaVendor[];
        internalDestinations: OptionRef[];
        purposes: FabaPurpose[];
    };
    monthlyRecap: FabaMonthlyRecap;
    yearlyRecap: {
        year: number;
        totals: FabaYearlyTotals;
        latest_month?: {
            period_label: string;
            total_production: number;
            total_utilization: number;
            closing_balance: number;
        } | null;
    };
    vendorRecap: {
        vendors: Array<{
            vendor_name: string;
            total_quantity: number;
            transactions_count: number;
        }>;
    };
    internalDestinationRecap: {
        destinations: Array<{
            internal_destination_name: string;
            total_quantity: number;
            transactions_count: number;
        }>;
    };
    purposeRecap: {
        purposes: Array<{
            purpose_name: string;
            total_quantity: number;
            transactions_count: number;
        }>;
    };
    stockCard: {
        rows: FabaStockCardRow[];
        summary: {
            count: number;
            latest_balances: Array<{
                material_type: string;
                balance: number;
            }>;
        };
    };
    anomalyReport: {
        items: FabaAnomalyItem[];
    };
    analysisMatrix: FabaAnalysisMatrix;
    tpsCapacitySummary: FabaCapacitySummary;
}>();

const visibleWarnings = computed(() =>
    getFabaDisplayWarnings(props.monthlyRecap.warnings),
);
const visibleAnomalies = computed(() =>
    getFabaDisplayWarnings(props.anomalyReport.items),
);

const exportVersion = ref('draft');
watch(
    () => [props.filters.year, props.filters.month],
    () => {
        exportVersion.value = 'draft';
    },
);

const form = reactive({
    year: props.filters.year,
    month: props.filters.month,
    material_type: props.filters.material_type ?? ALL,
    vendor_id: props.filters.vendor_id ?? ALL,
    internal_destination_id: props.filters.internal_destination_id ?? ALL,
    purpose_id: props.filters.purpose_id ?? ALL,
});

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Laporan FABA',
        href: wasteManagementRoutes.faba.reports.index.url(),
    },
];

const normalizedFilters = computed(() => ({
    year: form.year,
    month: form.month,
    material_type: form.material_type === ALL ? null : form.material_type,
    vendor_id: form.vendor_id === ALL ? null : form.vendor_id,
    internal_destination_id:
        form.internal_destination_id === ALL
            ? null
            : form.internal_destination_id,
    purpose_id: form.purpose_id === ALL ? null : form.purpose_id,
}));

const filtersChanged = computed(() => {
    const pending = normalizedFilters.value;
    return (Object.keys(pending) as (keyof typeof pending)[]).some(
        (key) => pending[key] !== props.filters[key],
    );
});

const activePeriodLabel = computed(
    () =>
        props.availablePeriods.find(
            (item) =>
                item.year === props.filters.year &&
                item.month === props.filters.month,
        )?.period_label ?? props.monthlyRecap.period_label,
);

const filterSummary = computed(() => {
    const labels = [
        props.filters.material_type
            ? formatFabaMaterial(props.filters.material_type)
            : null,

        props.filters.vendor_id
            ? props.options.vendors.find(
                  (item) => item.id === props.filters.vendor_id,
              )?.name
            : null,
        props.filters.internal_destination_id
            ? props.options.internalDestinations.find(
                  (item) => item.id === props.filters.internal_destination_id,
              )?.name
            : null,
        props.filters.purpose_id
            ? props.options.purposes.find(
                  (item) => item.id === props.filters.purpose_id,
              )?.name
            : null,
    ].filter(Boolean);

    return labels.length > 0 ? labels.join(' · ') : 'Semua segmen aktif';
});

const highlightedBalances = computed(() =>
    props.stockCard.summary.latest_balances
        .slice(0, 2)
        .map(
            (item) =>
                `${formatFabaMaterial(item.material_type)} ${item.balance} ton`,
        )
        .join(' · '),
);

const applying = ref(false);
const exportBlocked = computed(() => filtersChanged.value || applying.value);

function download(url: string): void {
    if (exportBlocked.value) return;
    window.location.assign(scopedUrl(url));
}

function analysisMatrixUrl(format: 'xlsx' | 'pdf'): string {
    return wasteManagementRoutes.faba.reports.analysisMatrix[format].url({
        query: { year: props.filters.year },
    });
}

function applyFilters(): void {
    if (applying.value) return;
    applying.value = true;
    router.get(
        scopedUrl(wasteManagementRoutes.faba.reports.index()),
        normalizedFilters.value,
        {
            onFinish: () => {
                applying.value = false;
            },
        },
    );
}
</script>

<template>
    <WasteManagementLayout :breadcrumbs="breadcrumbItems" title="Laporan FABA">
        <Head title="Laporan FABA" />

        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="space-y-4">
                <section class="space-y-4">
                    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
                        <div class="space-y-4">
                            <div class="space-y-3">
                                <Heading title="Laporan FABA" />
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div
                                    class="wm-hero-stat-card wm-hero-stat-neutral"
                                >
                                    <div
                                        class="flex items-center justify-between gap-3"
                                    >
                                        <div>
                                            <p
                                                class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                            >
                                                Periode Aktif
                                            </p>
                                            <p
                                                class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                            >
                                                {{ activePeriodLabel }}
                                            </p>
                                        </div>
                                        <div
                                            class="wm-hero-icon wm-hero-icon-neutral"
                                        >
                                            <CalendarRange class="h-5 w-5" />
                                        </div>
                                    </div>
                                </div>

                                <div
                                    class="wm-hero-stat-card wm-hero-stat-cyan"
                                >
                                    <div
                                        class="flex items-center justify-between gap-3"
                                    >
                                        <div>
                                            <p
                                                class="text-[11px] font-semibold tracking-[0.14em] text-cyan-700/80 uppercase"
                                            >
                                                Paket Laporan
                                            </p>
                                            <p
                                                class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                            >
                                                8
                                            </p>
                                        </div>
                                        <div
                                            class="wm-hero-icon wm-hero-icon-cyan"
                                        >
                                            <FileBarChart2 class="h-5 w-5" />
                                        </div>
                                    </div>
                                </div>

                                <div
                                    class="wm-hero-stat-card wm-hero-stat-rose"
                                >
                                    <div
                                        class="flex items-center justify-between gap-3"
                                    >
                                        <div>
                                            <p
                                                class="text-[11px] font-semibold tracking-[0.14em] text-rose-700/80 uppercase"
                                            >
                                                Peringatan Aktif
                                            </p>
                                            <p
                                                class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                            >
                                                {{
                                                    visibleAnomalies.length +
                                                    visibleWarnings.length
                                                }}
                                            </p>
                                        </div>
                                        <div
                                            class="wm-hero-icon wm-hero-icon-rose"
                                        >
                                            <AlertTriangle class="h-5 w-5" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="wm-surface-panel space-y-4 rounded-[28px] p-5"
                        >
                            <div class="space-y-2">
                                <p
                                    class="text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                >
                                    Filter laporan
                                </p>
                            </div>

                            <div
                                class="grid gap-4 md:grid-cols-2 lg:grid-cols-1"
                            >
                                <div class="grid gap-2">
                                    <Label>Tahun</Label>
                                    <Input
                                        v-model="form.year"
                                        type="number"
                                        class="h-11 bg-white dark:bg-slate-950"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label>Bulan</Label>
                                    <Input
                                        v-model="form.month"
                                        type="number"
                                        min="1"
                                        max="12"
                                        class="h-11 bg-white dark:bg-slate-950"
                                    />
                                    <p
                                        class="text-xs leading-5 text-slate-500 dark:text-slate-400"
                                    >
                                        {{
                                            availablePeriods
                                                .filter(
                                                    (item) =>
                                                        item.year === form.year,
                                                )
                                                .map(
                                                    (item) => item.period_label,
                                                )
                                                .join(', ') ||
                                            'Belum ada periode lain pada tahun ini.'
                                        }}
                                    </p>
                                </div>
                                <div class="grid gap-2">
                                    <Label>Material kartu stok</Label>
                                    <Select v-model="form.material_type">
                                        <SelectTrigger
                                            class="h-11 bg-white dark:bg-slate-950"
                                            ><SelectValue
                                                placeholder="Semua material"
                                        /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem :value="ALL"
                                                >Semua material</SelectItem
                                            >
                                            <SelectItem
                                                v-for="item in options.materials"
                                                :key="item"
                                                :value="item"
                                            >
                                                {{ formatFabaMaterial(item) }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div class="grid gap-2">
                                    <Label>Vendor</Label>
                                    <Select v-model="form.vendor_id">
                                        <SelectTrigger
                                            class="h-11 bg-white dark:bg-slate-950"
                                            ><SelectValue
                                                placeholder="Semua vendor"
                                        /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem :value="ALL"
                                                >Semua vendor</SelectItem
                                            >
                                            <SelectItem
                                                v-for="vendor in options.vendors"
                                                :key="vendor.id"
                                                :value="vendor.id"
                                            >
                                                {{ vendor.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div class="grid gap-2">
                                    <Label>Tujuan internal</Label>
                                    <Select
                                        v-model="form.internal_destination_id"
                                    >
                                        <SelectTrigger
                                            class="h-11 bg-white dark:bg-slate-950"
                                            ><SelectValue
                                                placeholder="Semua tujuan internal"
                                        /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem :value="ALL"
                                                >Semua tujuan
                                                internal</SelectItem
                                            >
                                            <SelectItem
                                                v-for="destination in options.internalDestinations"
                                                :key="destination.id"
                                                :value="destination.id"
                                            >
                                                {{ destination.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div class="grid gap-2">
                                    <Label>Tujuan pemanfaatan</Label>
                                    <Select v-model="form.purpose_id">
                                        <SelectTrigger
                                            class="h-11 bg-white dark:bg-slate-950"
                                            ><SelectValue
                                                placeholder="Semua tujuan pemanfaatan"
                                        /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem :value="ALL"
                                                >Semua tujuan
                                                pemanfaatan</SelectItem
                                            >
                                            <SelectItem
                                                v-for="purpose in options.purposes"
                                                :key="purpose.id"
                                                :value="purpose.id"
                                            >
                                                {{ purpose.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            <Button
                                class="w-full justify-between"
                                :disabled="applying"
                                @click="applyFilters"
                            >
                                Terapkan filter
                                <ArrowRight class="h-4 w-4" />
                            </Button>
                            <p
                                v-if="filtersChanged"
                                role="status"
                                class="text-sm text-amber-800 dark:text-amber-300"
                            >
                                Terapkan filter untuk memperbarui ringkasan dan
                                mengaktifkan unduhan.
                            </p>

                            <div class="wm-surface-subtle rounded-[22px] p-4">
                                <p
                                    class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                >
                                    Segmen aktif
                                </p>
                                <p
                                    class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300"
                                >
                                    {{ filterSummary }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <div
                    v-if="resolvedFromLatestPeriod"
                    class="rounded-[24px] border border-cyan-200/80 bg-cyan-50/85 px-5 py-4 text-sm text-cyan-950 shadow-sm shadow-cyan-100/60"
                >
                    Menampilkan periode terakhir dengan transaksi FABA.
                </div>

                <section class="space-y-4">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p
                                class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Laporan Utama
                            </p>
                            <h2
                                class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                            >
                                Ekspor laporan dan rekap
                            </h2>
                        </div>
                        <div class="wm-chip px-3 py-1.5 text-xs font-medium">
                            4 paket inti
                        </div>
                    </div>

                    <div class="grid gap-4 xl:grid-cols-2">
                        <article
                            class="rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] dark:bg-slate-950/85"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-2">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-cyan-700/75 uppercase"
                                    >
                                        Ringkasan Bulanan
                                    </p>
                                    <h3
                                        class="text-xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Rekap Penutupan Bulanan
                                    </h3>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                    >
                                        Produksi, pemanfaatan, dan saldo akhir
                                        bulan terpilih.
                                    </p>
                                </div>
                                <div
                                    class="rounded-2xl border border-cyan-200/80 bg-cyan-50/90 p-3 text-cyan-700"
                                >
                                    <CalendarRange class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Produksi
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ monthlyRecap.total_production }} ton
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Pemanfaatan
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ monthlyRecap.total_utilization }} ton
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Saldo akhir
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ monthlyRecap.closing_balance }} ton
                                    </p>
                                </div>
                            </div>

                            <FabaBalanceReconciliation
                                class="mt-4"
                                :summary="monthlyRecap"
                                :period-label="monthlyRecap.period_label"
                            />

                            <div class="mt-4 flex flex-wrap gap-2">
                                <Badge
                                    v-for="warning in visibleWarnings"
                                    :key="warning.code"
                                    variant="secondary"
                                    class="rounded-full border border-amber-200/80 bg-amber-50/90 text-amber-800"
                                >
                                    {{ warning.message }}
                                </Badge>
                                <span
                                    v-if="visibleWarnings.length === 0"
                                    class="rounded-full border border-emerald-200/80 bg-emerald-50/90 px-2.5 py-1 text-[11px] font-medium text-emerald-800"
                                >
                                    Tidak ada peringatan
                                </span>
                            </div>

                            <div class="mt-5 space-y-2">
                                <p class="text-sm">
                                    Draf mengikuti data terkini.
                                    <InfoHint label="draf laporan"
                                        >Ringkasan di atas: Draf / Data Terkini.
                                        Draf mengikuti data terkini dan bukan
                                        arsip persetujuan. Arsip disetujui
                                        berisi data saat persetujuan versi
                                        tersebut. Pilihan sumber hanya mengubah
                                        ekspor, bukan ringkasan di atas. Pilih
                                        sumber ekspor:</InfoHint
                                    >
                                </p>
                                <Select
                                    v-if="archiveAvailable"
                                    v-model="exportVersion"
                                >
                                    <SelectTrigger
                                        aria-label="Sumber ekspor penutupan"
                                        ><SelectValue
                                    /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="draft"
                                            >Draf / Data Terkini</SelectItem
                                        >
                                        <SelectItem
                                            v-for="version in closingVersions"
                                            :key="version.id"
                                            :value="String(version.version)"
                                        >
                                            Arsip Disetujui / Versi
                                            {{ version.version }} /
                                            {{
                                                version.approved_at ??
                                                'Waktu tidak tercatat'
                                            }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p v-else class="text-sm text-muted-foreground">
                                    Arsip berversi belum diaktifkan. Ekspor
                                    hanya Draf / Data Terkini.
                                </p>
                                <p
                                    v-if="
                                        archiveAvailable &&
                                        closingVersions.length === 0
                                    "
                                    class="text-sm text-muted-foreground"
                                >
                                    Belum ada versi arsip untuk periode ini.
                                </p>
                            </div>
                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Rekap bulanan · {{ activePeriodLabel }} ·
                                    {{
                                        exportVersion === 'draft'
                                            ? 'Data terkini'
                                            : 'Arsip versi ' + exportVersion
                                    }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.monthly.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        month: props.filters
                                                            .month,
                                                        version:
                                                            exportVersion ===
                                                            'draft'
                                                                ? undefined
                                                                : Number(
                                                                      exportVersion,
                                                                  ),
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.monthly.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        month: props.filters
                                                            .month,
                                                        version:
                                                            exportVersion ===
                                                            'draft'
                                                                ? undefined
                                                                : Number(
                                                                      exportVersion,
                                                                  ),
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>

                        <article
                            class="rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] dark:bg-slate-950/85"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-2">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-emerald-700/75 uppercase"
                                    >
                                        Ringkasan Tahunan
                                    </p>
                                    <h3
                                        class="text-xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Rekap Tahunan
                                    </h3>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                    >
                                        Total produksi dan pemanfaatan tahunan
                                        beserta saldo akhir terakhir.
                                    </p>
                                </div>
                                <div
                                    class="rounded-2xl border border-emerald-200/80 bg-emerald-50/90 p-3 text-emerald-700"
                                >
                                    <Sparkles class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Produksi
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            yearlyRecap.totals.total_production
                                        }}
                                        ton
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Pemanfaatan
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            yearlyRecap.totals.total_utilization
                                        }}
                                        ton
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Saldo akhir
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ yearlyRecap.totals.closing_balance }}
                                        ton
                                    </p>
                                </div>
                            </div>

                            <FabaBalanceReconciliation
                                class="mt-4"
                                :summary="yearlyRecap.totals"
                                :period-label="String(yearlyRecap.year)"
                                yearly
                            />

                            <p
                                v-if="yearlyRecap.latest_month"
                                class="wm-surface-subtle mt-4 rounded-[20px] px-4 py-3 text-sm text-slate-600 dark:text-slate-300"
                            >
                                Snapshot terakhir:
                                {{ yearlyRecap.latest_month.period_label }}
                            </p>

                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Rekap tahunan ·
                                    {{ filters.year }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.yearly.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.yearly.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>
                    </div>
                </section>

                <section class="space-y-4">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p
                                class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Executive Insight
                            </p>
                            <h2
                                class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                            >
                                Analisis pemanfaatan dan kapasitas TPS
                            </h2>
                        </div>
                        <div class="wm-chip px-3 py-1.5 text-xs font-medium">
                            2 paket insight
                        </div>
                    </div>

                    <div class="grid gap-4 xl:grid-cols-2">
                        <article
                            class="rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] dark:bg-slate-950/85"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-2">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-amber-700/75 uppercase"
                                    >
                                        Analisis pemanfaatan
                                    </p>
                                    <h3
                                        class="text-xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Realisasi vs target tahunan
                                    </h3>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                    >
                                        Target dan realisasi tahunan
                                        <InfoHint label="kinerja pemanfaatan"
                                            >Baca kinerja pemanfaatan FABA per
                                            segmen utama dengan target tahunan
                                            dan realisasi kumulatif.</InfoHint
                                        >
                                    </p>
                                </div>
                                <div
                                    class="rounded-2xl border border-amber-200/80 bg-amber-50/90 p-3 text-amber-700"
                                >
                                    <FileBarChart2 class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Target
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            analysisMatrix.summary
                                                .total_target_quantity
                                        }}
                                        ton
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Realisasi
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            analysisMatrix.summary
                                                .total_actual_quantity
                                        }}
                                        ton
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Rata-rata
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            analysisMatrix.summary
                                                .average_achievement_percentage
                                        }}%
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 space-y-2">
                                <div
                                    v-for="segment in analysisMatrix.segments.slice(
                                        0,
                                        4,
                                    )"
                                    :key="segment.key"
                                    class="wm-surface-subtle flex items-center justify-between rounded-[18px] px-4 py-3"
                                >
                                    <div>
                                        <p
                                            class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                        >
                                            {{ segment.label }}
                                        </p>
                                        <p
                                            class="mt-1 text-xs text-slate-500 dark:text-slate-400"
                                        >
                                            {{ segment.actual_quantity }} /
                                            {{ segment.target_quantity }} ton
                                        </p>
                                    </div>
                                    <Badge
                                        variant="secondary"
                                        class="rounded-full border border-slate-200/80 bg-white/90 text-slate-700"
                                    >
                                        {{ segment.achievement_percentage }}%
                                    </Badge>
                                </div>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Matriks analisis ·
                                    {{ filters.year }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="download(analysisMatrixUrl('xlsx'))"
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="download(analysisMatrixUrl('pdf'))"
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>

                        <article
                            class="rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] dark:bg-slate-950/85"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-2">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-cyan-700/75 uppercase"
                                    >
                                        Kapasitas TPS
                                    </p>
                                    <h3
                                        class="text-xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Pemakaian kapasitas TPS
                                    </h3>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                    >
                                        Saldo dan kapasitas TPS
                                        <InfoHint label="kapasitas TPS"
                                            >Posisi saldo aktif dibanding
                                            kapasitas TPS untuk tiap material
                                            dan total periode.</InfoHint
                                        >
                                    </p>
                                </div>
                                <div
                                    class="rounded-2xl border border-cyan-200/80 bg-cyan-50/90 p-3 text-cyan-700"
                                >
                                    <Layers3 class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-5 grid gap-3">
                                <div
                                    v-for="item in tpsCapacitySummary.materials"
                                    :key="item.material_type"
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <div
                                        class="flex items-start justify-between gap-3"
                                    >
                                        <div>
                                            <p
                                                class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                            >
                                                {{
                                                    formatFabaMaterial(
                                                        item.material_type,
                                                    )
                                                }}
                                            </p>
                                            <p
                                                class="mt-1 text-xs text-slate-500 dark:text-slate-400"
                                            >
                                                {{ item.balance }} dari
                                                {{ item.capacity }} ton
                                            </p>
                                        </div>
                                        <Badge
                                            variant="secondary"
                                            class="rounded-full border border-slate-200/80 bg-white/90 text-slate-700"
                                        >
                                            {{ item.utilization_percentage }}%
                                        </Badge>
                                    </div>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Total TPS
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ tpsCapacitySummary.total.balance }} /
                                        {{ tpsCapacitySummary.total.capacity }}
                                        ton
                                    </p>
                                    <p
                                        class="mt-1 text-xs text-slate-500 dark:text-slate-400"
                                    >
                                        Utilisasi
                                        {{
                                            tpsCapacitySummary.total
                                                .utilization_percentage
                                        }}%
                                    </p>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <section class="space-y-4">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p
                                class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Rekap Distribusi
                            </p>
                            <h2
                                class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                            >
                                Vendor, internal, dan tujuan
                            </h2>
                        </div>
                        <div class="wm-chip px-3 py-1.5 text-xs font-medium">
                            3 paket distribusi
                        </div>
                    </div>

                    <div class="grid gap-4 xl:grid-cols-3">
                        <article class="wm-surface-elevated rounded-[26px] p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-blue-700/75 uppercase"
                                    >
                                        Eksternal
                                    </p>
                                    <h3
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Rekap Vendor
                                    </h3>
                                </div>
                                <div
                                    class="rounded-2xl border border-blue-200/80 bg-blue-50/90 p-3 text-blue-700"
                                >
                                    <Layers3 class="h-5 w-5" />
                                </div>
                            </div>
                            <p
                                class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300"
                            >
                                {{ vendorRecap.vendors.length }} vendor aktif
                                dalam tahun filter saat ini.
                            </p>
                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Mitra · {{ filters.year }} ·
                                    {{
                                        options.vendors.find(
                                            (v) => v.id === filters.vendor_id,
                                        )?.name ?? 'Semua mitra'
                                    }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.vendors.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        vendor_id:
                                                            props.filters
                                                                .vendor_id,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.vendors.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        vendor_id:
                                                            props.filters
                                                                .vendor_id,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>

                        <article class="wm-surface-elevated rounded-[26px] p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-violet-700/75 uppercase"
                                    >
                                        Internal
                                    </p>
                                    <h3
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Tujuan Internal
                                    </h3>
                                </div>
                                <div
                                    class="rounded-2xl border border-violet-200/80 bg-violet-50/90 p-3 text-violet-700"
                                >
                                    <Layers3 class="h-5 w-5" />
                                </div>
                            </div>
                            <p
                                class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300"
                            >
                                {{
                                    internalDestinationRecap.destinations.length
                                }}
                                tujuan internal tampil pada filter tahun aktif.
                            </p>
                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Tujuan internal · {{ filters.year }} ·
                                    {{
                                        options.internalDestinations.find(
                                            (v) =>
                                                v.id ===
                                                filters.internal_destination_id,
                                        )?.name ?? 'Semua tujuan'
                                    }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.internalDestinations.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        internal_destination_id:
                                                            props.filters
                                                                .internal_destination_id,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.internalDestinations.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        internal_destination_id:
                                                            props.filters
                                                                .internal_destination_id,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>

                        <article class="wm-surface-elevated rounded-[26px] p-5">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-amber-700/75 uppercase"
                                    >
                                        Pemanfaatan
                                    </p>
                                    <h3
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Tujuan Akhir
                                    </h3>
                                </div>
                                <div
                                    class="rounded-2xl border border-amber-200/80 bg-amber-50/90 p-3 text-amber-700"
                                >
                                    <Layers3 class="h-5 w-5" />
                                </div>
                            </div>
                            <p
                                class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300"
                            >
                                {{ purposeRecap.purposes.length }} tujuan
                                pemanfaatan terpetakan dalam filter aktif.
                            </p>
                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Keperluan · {{ filters.year }} ·
                                    {{
                                        options.purposes.find(
                                            (v) => v.id === filters.purpose_id,
                                        )?.name ?? 'Semua keperluan'
                                    }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.purposes.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        purpose_id:
                                                            props.filters
                                                                .purpose_id,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.purposes.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        purpose_id:
                                                            props.filters
                                                                .purpose_id,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>
                    </div>
                </section>

                <section class="space-y-4">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p
                                class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Audit Operasional
                            </p>
                            <h2
                                class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                            >
                                Kartu stok dan temuan
                            </h2>
                        </div>
                        <div class="wm-chip px-3 py-1.5 text-xs font-medium">
                            2 paket audit
                        </div>
                    </div>

                    <div class="grid gap-4 xl:grid-cols-2">
                        <article
                            class="rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] dark:bg-slate-950/85"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-2">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Ledger Material
                                    </p>
                                    <h3
                                        class="text-xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Kartu stok
                                    </h3>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                    >
                                        Transaksi dan saldo berjalan per
                                        material.
                                    </p>
                                </div>
                                <div
                                    class="rounded-2xl border border-slate-200/80 bg-slate-50/90 p-3 text-slate-700 dark:text-slate-200"
                                >
                                    <FileBarChart2 class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Transaksi
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ stockCard.summary.count }}
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Saldo aktif
                                    </p>
                                    <p
                                        class="mt-2 text-sm leading-6 font-medium text-slate-700 dark:text-slate-200"
                                    >
                                        {{
                                            highlightedBalances ||
                                            'Belum ada saldo aktif'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Kartu stok · {{ activePeriodLabel }} ·
                                    {{
                                        filters.material_type
                                            ? formatFabaMaterial(
                                                  filters.material_type,
                                              )
                                            : 'Semua material'
                                    }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.stockCard.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        month: props.filters
                                                            .month,
                                                        material_type:
                                                            props.filters
                                                                .material_type,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.stockCard.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        month: props.filters
                                                            .month,
                                                        material_type:
                                                            props.filters
                                                                .material_type,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>

                        <article
                            class="rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] dark:bg-slate-950/85"
                        >
                            <div class="flex items-start justify-between gap-4">
                                <div class="space-y-2">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.16em] text-rose-700/75 uppercase"
                                    >
                                        Audit Peringatan
                                    </p>
                                    <h3
                                        class="text-xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        Laporan Anomali
                                    </h3>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                    >
                                        Periksa temuan sebelum menutup periode.
                                    </p>
                                </div>
                                <div
                                    class="rounded-2xl border border-rose-200/80 bg-rose-50/90 p-3 text-rose-700"
                                >
                                    <AlertTriangle class="h-5 w-5" />
                                </div>
                            </div>

                            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Anomali
                                    </p>
                                    <p
                                        class="mt-2 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ visibleAnomalies.length }}
                                    </p>
                                </div>
                                <div
                                    class="wm-surface-subtle rounded-[20px] px-4 py-3"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Status
                                    </p>
                                    <p
                                        class="mt-2 text-sm leading-6 font-medium text-slate-700 dark:text-slate-200"
                                    >
                                        {{
                                            visibleAnomalies.length > 0
                                                ? 'Perlu review lanjutan'
                                                : 'Tidak ada temuan pada filter ini'
                                        }}
                                    </p>
                                </div>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-2">
                                <FabaExportScope
                                    :pending="filtersChanged"
                                    :applying="applying"
                                    @apply="applyFilters"
                                    >Temuan ·
                                    {{ activePeriodLabel }}</FabaExportScope
                                >
                                <Button
                                    :disabled="exportBlocked"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.anomalies.xlsx.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        month: props.filters
                                                            .month,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileSpreadsheet class="mr-2 h-4 w-4" />
                                    Excel
                                </Button>
                                <Button
                                    :disabled="exportBlocked"
                                    variant="outline"
                                    @click="
                                        download(
                                            wasteManagementRoutes.faba.reports.anomalies.pdf.url(
                                                {
                                                    query: {
                                                        year: props.filters
                                                            .year,
                                                        month: props.filters
                                                            .month,
                                                    },
                                                },
                                            ),
                                        )
                                    "
                                >
                                    <FileText class="mr-2 h-4 w-4" />
                                    PDF
                                </Button>
                            </div>
                        </article>
                    </div>
                </section>
            </div>
        </div>
    </WasteManagementLayout>
</template>
