<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import BaseEChart from '@/components/dashboard/BaseEChart.vue';
import Link from '@/components/OrganizationLink.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { DashboardEChartsOption } from '@/composables/useDashboardEChart';
import {
    dashboardChartPalette,
    dashboardChartPreset,
} from '@/composables/useDashboardEChart';
import wasteManagementRoutes from '@/routes/waste-management';
import type { WasteChartData } from '@/types';

interface Props {
    data: WasteChartData[];
    organizationId?: string | null;
}

const props = defineProps<Props>();

const selectedUnit = ref('');
const availableUnits = computed(() =>
    Object.keys(props.data.at(-1)?.unit_series ?? {}).filter(
        (unit) => unit !== props.data.at(-1)?.unit,
    ),
);
watch(availableUnits, (units) => {
    if (!units.includes(selectedUnit.value)) selectedUnit.value = '';
});
const rows = computed(() =>
    props.data
        .map((row) =>
            selectedUnit.value ? row.unit_series?.[selectedUnit.value] : row,
        )
        .filter((row): row is WasteChartData => !!row),
);
const complete = computed(
    () =>
        rows.value.length > 0 &&
        rows.value.length === props.data.length &&
        rows.value.every(
            (row) =>
                row.unit === rows.value[0].unit &&
                [
                    row.approved_input_quantity,
                    row.hauled_quantity,
                    row.closing_backlog_quantity,
                    row.expiring_soon_backlog_quantity,
                    row.expired_backlog_quantity,
                ].every(Number.isFinite),
        ),
);
function closeMonthly(event: KeyboardEvent) {
    const details = event.currentTarget as HTMLDetailsElement;
    if (details.open) {
        details.open = false;
        details.querySelector('summary')?.focus();
    }
}
function monthName(row: WasteChartData) {
    return new Date(row.year, row.month - 1, 1).toLocaleDateString('id-ID', {
        month: 'short',
        year: '2-digit',
    });
}
const latestSoon = computed(
    () => rows.value.at(-1)?.expiring_soon_backlog_quantity ?? 0,
);
const backlogChange = computed(
    () =>
        (rows.value.at(-1)?.closing_backlog_quantity ?? 0) -
        (rows.value.at(-2)?.closing_backlog_quantity ?? 0),
);

const totalInput = computed(() =>
    rows.value.reduce((sum, item) => sum + item.approved_input_quantity, 0),
);
const totalCompleted = computed(() =>
    rows.value.reduce((sum, item) => sum + item.hauled_quantity, 0),
);
const latestBacklog = computed(
    () => rows.value.at(-1)?.closing_backlog_quantity ?? 0,
);
const latestBacklogCount = computed(
    () => rows.value.at(-1)?.active_backlog_unit_count ?? 0,
);
const latestExpiredBacklog = computed(
    () => rows.value.at(-1)?.expired_backlog_quantity ?? 0,
);
const chartUnit = computed(() => rows.value.at(-1)?.unit ?? 'ton');
const hasOtherUnits = computed(() =>
    rows.value.some((item) => item.other_units_count > 0),
);

const latest = computed(() => rows.value.at(-1));
const expiredHref = computed(() =>
    wasteManagementRoutes.records.index.url({
        query: {
            expiry: 'expired',
            as_of: latest.value?.snapshot_date,
            unit: chartUnit.value,
            organization_id: props.organizationId ?? undefined,
        },
    }),
);
const kpis = computed(() => [
    {
        label: 'Masuk',
        value: totalInput.value,
        context: 'Disetujui · enam bulan',
        tone: 'wm-text-primary',
    },
    {
        label: 'Terangkut',
        value: totalCompleted.value,
        context: 'Disetujui · enam bulan',
        tone: 'wm-text-primary',
    },
    {
        label: 'Saldo akhir',
        value: latestBacklog.value,
        context: `${latestBacklogCount.value} catatan · periode terpilih`,
        tone: 'text-blue-700 dark:text-blue-300',
    },
    {
        label: 'Lewat batas',
        value: latestExpiredBacklog.value,
        context: `${latest.value?.expired_backlog_count ?? 0} catatan · ${latestExpiredBacklog.value > 0 ? 'perlu penanganan' : 'periode terpilih'}`,
        tone:
            latestExpiredBacklog.value > 0
                ? 'text-red-700 dark:text-red-300'
                : 'wm-text-primary',
    },
]);

const wasteChartOption = computed<DashboardEChartsOption>(() => {
    const labels = rows.value.map(monthName);
    const inputData = rows.value.map((item) => item.approved_input_quantity);
    const completedData = rows.value.map((item) => item.hauled_quantity);
    const backlogData = rows.value.map((item) => item.closing_backlog_quantity);

    const leftMax = Math.max(...inputData, ...completedData, ...backlogData, 0);

    return {
        ...dashboardChartPreset,
        grid: {
            top: 30,
            right: 12,
            bottom: 12,
            left: 8,
            containLabel: true,
        },
        xAxis: {
            type: 'category' as const,
            data: labels,
            axisLabel: {
                color: dashboardChartPalette.axisLabel,
                fontSize: 11,
                showMaxLabel: true,
                hideOverlap: true,
                margin: 12,
                fontWeight: 600,
            },
            axisLine: {
                lineStyle: {
                    color: dashboardChartPalette.axisLine,
                    width: 1,
                },
            },
            axisTick: {
                show: false,
            },
        },
        yAxis: {
            type: 'value' as const,
            min: 0,
            max: Math.max(1, Math.ceil(leftMax * 1.15)),
            name: chartUnit.value,
            nameLocation: 'end' as const,
            nameGap: 18,
            nameTextStyle: {
                color: dashboardChartPalette.axisLabel,
                fontSize: 11,
                fontWeight: 600,
            },
            axisLabel: {
                color: dashboardChartPalette.axisLabel,
                fontSize: 12,
                fontWeight: 500,
                formatter: (value: number) =>
                    new Intl.NumberFormat('id-ID', {
                        notation: 'compact',
                        maximumFractionDigits: 1,
                    }).format(value),
            },
            splitLine: {
                lineStyle: {
                    color: dashboardChartPalette.gridLine,
                    type: 'dashed' as const,
                    width: 1,
                },
            },
            axisLine: {
                show: false,
            },
            axisTick: {
                show: false,
            },
        },
        tooltip: {
            ...(dashboardChartPreset.tooltip as object),
            confine: true,
            appendToBody: false,
            formatter: (params) => {
                const entries = (
                    Array.isArray(params) ? params : [params]
                ) as Array<{
                    axisValue?: string | number;
                    axisValueLabel?: string;
                    dataIndex?: number;
                    seriesName?: string;
                    marker?: string;
                    value?: unknown;
                }>;

                if (!entries.length) {
                    return '';
                }

                const index = entries[0].dataIndex ?? 0;
                const row = rows.value[index];
                const lines = [
                    `<div style="font-weight:700;margin-bottom:6px;">${entries[0].axisValueLabel ?? entries[0].axisValue ?? ''}</div>`,
                ];

                for (const point of entries) {
                    const value =
                        typeof point.value === 'number'
                            ? point.value
                            : Number(point.value ?? 0);
                    const normalizedValue = Number.isFinite(value) ? value : 0;
                    lines.push(
                        `<div style="display:flex;justify-content:space-between;gap:16px;"><span>${tooltipMarker(point.seriesName ?? '')}${point.seriesName ?? '-'}</span><strong>${formatNumber(normalizedValue)} ${chartUnit.value}</strong></div>`,
                    );
                }

                lines.push(
                    `<div style="display:flex;justify-content:space-between;gap:16px;"><span>${tooltipMarker('Melewati Batas Simpan')}Sisa melewati batas simpan</span><strong>${formatNumber(row?.expired_backlog_quantity ?? 0)} ${chartUnit.value}</strong></div>`,
                );
                lines.push(
                    `<div style="display:flex;justify-content:space-between;gap:16px;"><span>${tooltipMarker('Risiko Mendekati Batas')}Mendekati batas</span><strong>${formatNumber(row?.expiring_soon_backlog_quantity ?? 0)} ${chartUnit.value}</strong></div>`,
                );

                return lines.join('');
            },
        },
        series: [
            {
                name: 'Limbah masuk disetujui',
                type: 'bar',
                barMaxWidth: 22,
                itemStyle: {
                    color: dashboardChartPalette.intake,
                    borderRadius: [6, 6, 0, 0],
                },
                data: inputData,
            },
            {
                name: 'Selesai diangkut',
                type: 'bar',
                barMaxWidth: 22,
                itemStyle: {
                    color: dashboardChartPalette.completed,
                    borderRadius: [6, 6, 0, 0],
                },
                data: completedData,
            },
            {
                name: 'Sisa akhir periode',
                type: 'line',
                smooth: false,
                symbol: 'circle',
                symbolSize: 7,
                lineStyle: {
                    color: dashboardChartPalette.backlog,
                    width: 2.5,
                },
                itemStyle: {
                    color: '#ffffff',
                    borderColor: dashboardChartPalette.backlog,
                    borderWidth: 2,
                },
                data: backlogData,
                markLine: {
                    silent: true,
                    symbol: 'none',
                    label: { show: false },
                    lineStyle: {
                        color: dashboardChartPalette.backlog,
                        opacity: 0.35,
                        type: 'dashed',
                    },
                    data: rows.value.length ? [{ xAxis: labels.at(-1)! }] : [],
                },
            },
        ],
    } as DashboardEChartsOption;
});

const seriesColors = {
    'Limbah masuk disetujui': dashboardChartPalette.intake,
    'Selesai diangkut': dashboardChartPalette.completed,
    'Sisa akhir periode': dashboardChartPalette.backlog,
};
function tooltipMarker(series: string): string {
    const colors: Record<string, string> = {
        ...seriesColors,
        'Melewati Batas Simpan': dashboardChartPalette.critical,
        'Risiko Mendekati Batas': dashboardChartPalette.warning,
    };
    return `<span style="display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:5px;background:${colors[series] ?? dashboardChartPalette.axisLabel}"></span>`;
}

function formatNumber(value: number): string {
    return value.toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function formatQuantity(value: number): string {
    return `${formatNumber(value)} ${chartUnit.value}`;
}
</script>

<template>
    <Card
        class="min-w-0 gap-0 overflow-hidden rounded-xl border bg-card py-0 shadow-none"
    >
        <CardHeader class="px-4 pt-4">
            <CardTitle class="text-lg font-semibold"
                >Arus limbah dan saldo akhir</CardTitle
            >
            <p v-if="hasOtherUnits" class="text-sm text-muted-foreground">
                Jumlah dan catatan mengikuti satuan {{ chartUnit }}. Distribusi
                mencakup semua satuan.
            </p>
        </CardHeader>

        <CardContent class="space-y-4 px-4 py-4">
            <div
                class="wm-text-secondary flex flex-wrap items-center gap-3 text-sm"
            >
                <label
                    v-if="availableUnits.length > 0"
                    class="flex items-center gap-2"
                    >Satuan
                    <select
                        v-model="selectedUnit"
                        aria-label="Satuan limbah"
                        class="wm-panel min-h-11 rounded-lg border px-3 py-2"
                    >
                        <option value="">{{ data.at(-1)?.unit }} (awal)</option>
                        <option
                            v-for="unit in availableUnits"
                            :key="unit"
                            :value="unit"
                        >
                            {{ unit }}
                        </option>
                    </select>
                </label>
                <span v-if="complete"
                    >{{ monthName(rows[0]) }} –
                    {{ monthName(rows[rows.length - 1]) }} ·
                    {{ chartUnit }}</span
                >
                <span class="text-xs">{{
                    latest?.snapshot_label ?? 'Periode belum tersedia'
                }}</span>
            </div>
            <p v-if="!complete" role="status" class="text-sm">
                Data periode ini belum lengkap untuk satuan yang dipilih.
            </p>
            <template v-else>
                <p
                    v-if="
                        !rows.some(
                            (row) =>
                                row.approved_input_quantity ||
                                row.hauled_quantity ||
                                row.closing_backlog_quantity,
                        )
                    "
                    class="wm-text-muted text-sm"
                >
                    Belum ada kuantitas pada satuan dan periode ini.
                </p>
                <div
                    class="grid grid-cols-2 gap-3 xl:grid-cols-4"
                    data-testid="waste-kpis"
                >
                    <div
                        v-for="kpi in kpis"
                        :key="kpi.label"
                        class="flex min-w-0 flex-col gap-1 rounded-lg bg-slate-50 p-3 dark:bg-slate-950"
                    >
                        <p class="wm-text-secondary text-xs font-semibold">
                            {{ kpi.label }}
                        </p>
                        <p
                            :class="[
                                'text-xl font-semibold tracking-tight tabular-nums',
                                kpi.tone,
                            ]"
                        >
                            {{ formatNumber(kpi.value) }}
                            <span class="text-sm font-medium">{{
                                chartUnit
                            }}</span>
                        </p>
                        <p class="wm-text-muted mt-auto text-xs">
                            {{ kpi.context }}
                        </p>
                    </div>
                </div>
                <div
                    v-if="latestExpiredBacklog > 0 || latestSoon > 0"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                    role="status"
                >
                    <p>
                        <span
                            v-if="latestExpiredBacklog > 0"
                            class="font-semibold"
                            >Lewat batas:
                            {{ formatQuantity(latestExpiredBacklog) }}.</span
                        >
                        <span v-if="latestSoon > 0" class="font-semibold"
                            >{{ formatNumber(latestSoon) }} dari
                            {{ formatQuantity(latestBacklog) }} mendekati batas
                            simpan dalam 7 hari.</span
                        >
                    </p>
                    <Link
                        v-if="latestExpiredBacklog > 0"
                        :href="expiredHref"
                        class="inline-flex min-h-11 items-center font-semibold underline underline-offset-2"
                        >Tinjau limbah lewat batas</Link
                    >
                </div>
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs font-medium">
                    <span
                        v-for="(color, label) in seriesColors"
                        :key="label"
                        class="inline-flex items-center gap-1.5"
                        ><span
                            :style="{ backgroundColor: color }"
                            :class="
                                label === 'Sisa akhir periode'
                                    ? 'h-0.5 w-4'
                                    : 'size-2.5 rounded-sm'
                            "
                            aria-hidden="true"
                        />{{ label }}</span
                    >
                </div>
                <div
                    role="img"
                    :aria-label="
                        'Arus limbah. Masuk ' +
                        formatQuantity(totalInput) +
                        ', terangkut ' +
                        formatQuantity(totalCompleted) +
                        ', saldo akhir ' +
                        formatQuantity(latestBacklog) +
                        '. Rincian ada di tabel per bulan.'
                    "
                >
                    <BaseEChart
                        :option="wasteChartOption"
                        height-class="h-[210px] sm:h-[250px]"
                    />
                </div>
                <details
                    class="border-t"
                    data-monthly
                    @keydown.esc="closeMonthly"
                >
                    <summary
                        class="min-h-11 cursor-pointer py-3 text-sm font-semibold text-emerald-800 focus-visible:outline-2 focus-visible:outline-blue-600 dark:text-emerald-300"
                    >
                        Lihat data per bulan
                    </summary>
                    <div
                        class="overflow-x-auto"
                        tabindex="0"
                        role="region"
                        aria-label="Rincian arus limbah"
                    >
                        <table class="w-full text-right text-sm tabular-nums">
                            <caption class="pb-3 text-left">
                                Arus dan risiko masa simpan ({{
                                    chartUnit
                                }})
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="text-left">Bulan</th>
                                    <th
                                        v-for="title in [
                                            'Masuk',
                                            'Terangkut',
                                            'Saldo akhir',
                                            'Mendekati batas',
                                            'Lewat batas',
                                        ]"
                                        :key="title"
                                        scope="col"
                                        class="p-2"
                                    >
                                        {{ title }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in rows"
                                    :key="row.year + '-' + row.month"
                                    class="border-t"
                                >
                                    <th
                                        scope="row"
                                        class="text-left whitespace-nowrap"
                                    >
                                        {{ monthName(row) }}
                                    </th>
                                    <td
                                        v-for="(value, i) in [
                                            row.approved_input_quantity,
                                            row.hauled_quantity,
                                            row.closing_backlog_quantity,
                                            row.expiring_soon_backlog_quantity,
                                            row.expired_backlog_quantity,
                                        ]"
                                        :key="i"
                                        class="p-2"
                                    >
                                        {{
                                            value == null
                                                ? '—'
                                                : formatNumber(value)
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
                <details class="text-xs text-slate-500 dark:text-slate-400">
                    <summary
                        class="cursor-pointer font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        Tentang data
                    </summary>
                    <p class="mt-2">
                        Jumlah masuk dan terangkut adalah transaksi disetujui
                        selama enam bulan; sisa dan batas simpan mengikuti
                        tanggal posisi. Termasuk sisa dari periode sebelumnya.
                        Sisa limbah
                        {{
                            backlogChange > 0
                                ? 'naik'
                                : backlogChange < 0
                                  ? 'turun'
                                  : 'tetap'
                        }}
                        {{ formatQuantity(Math.abs(backlogChange)) }} dibanding
                        bulan sebelumnya. Catatan pada halaman tujuan mengikuti
                        hak akses Anda.
                    </p>
                </details>
            </template>
        </CardContent>
    </Card>
</template>
