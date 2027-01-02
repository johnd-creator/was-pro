<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { CalendarDays, RefreshCw } from 'lucide-vue-next';
import { computed, ref, watch, onMounted } from 'vue';

import { index as notificationIndex } from '@/actions/App/Http/Controllers/WasteManagement/OperationalInboxController';
import CompactStat from '@/components/dashboard/CompactStat.vue';
import ComplianceHero from '@/components/dashboard/ComplianceHero.vue';
import DecisionList from '@/components/dashboard/DecisionList.vue';
import DistributionSummary from '@/components/dashboard/DistributionSummary.vue';
import FabaTrendChart from '@/components/dashboard/FabaTrendChart.vue';
import ShiftAction from '@/components/dashboard/ShiftAction.vue';
import TaskListPanel from '@/components/dashboard/TaskListPanel.vue';
import WasteFlowChart from '@/components/dashboard/WasteFlowChart.vue';
import Link from '@/components/OrganizationLink.vue';
import { buttonVariants } from '@/components/ui/button';

// UI components
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ActionCenter from '@/components/waste-management/ActionCenter.vue';
import PlanIdentity from '@/components/waste-management/PlanIdentity.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import { displayQuantity } from '@/lib/quantity';
import { dashboard as dashboardRoute } from '@/routes';
import { insights, readiness } from '@/routes/waste-management';
import wasteManagementRoutes from '@/routes/waste-management';
import { index as calendar } from '@/routes/waste-management/hauling-plans';
import type { BreadcrumbItem, FabaChartData, WasteChartData } from '@/types';
import type { ShiftPanel, Claim } from '@/types/hauling-plan';
import type {
    OperationalAlert,
    NotificationSummary,
} from '@/types/notifications';

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: homeTitle.value,
        href: dashboardRoute.url(),
    },
]);

// Interfaces
interface Stats {
    waste_total_records_snapshot: number;
    waste_transported_records_snapshot: number;
    waste_untransported_records_snapshot: number;
    total_waste_records: number;
    approved_records: number;
    pending_records: number;
    expired_waste: number;
    expiring_soon_waste: number;
}

interface FabaStats {
    total_production: number;
    total_utilization: number;
    current_balance: number;
    negative_periods: number;
}

interface CategoryData {
    label: string;
    value: number;
    percentage: number;
}

interface ApprovalItem {
    id: string;
    record_number?: string;
    waste_type?: string;
    category?: string;
    quantity?: number;
    unit?: string;
    submitted_by?: string;
    submitted_at?: string | null;
    year?: number;
    month?: number;
    period_label?: string;
    status: string;
    type: 'waste_record' | 'faba_approval';
}

interface DashboardTaskItem {
    id: string;
    type: 'waste_record' | 'faba_approval' | 'waste_hauling';
    task_group: 'approval' | 'revision' | 'follow_up';
    title: string;
    subtitle: string;
    status: string;
    priority: 'danger' | 'warning' | 'success' | 'info' | 'neutral';
    age_label: string;
    href: string;
}

type WorkGroup = 'revision' | 'waiting' | 'help';
const groups: Record<WorkGroup, string> = {
    revision: 'Perlu diperbaiki',
    waiting: 'Menunggu pemeriksaan',
    help: 'Perlu bantuan',
};
interface Props {
    canCreatePlan?: boolean;
    reviewed?: boolean;
    decisions?: {
        counts: Record<ReviewGroup, number>;
        group: ReviewGroup;
        page: number;
        pages: number;
        preview: boolean;
        items: {
            id: string;
            kind: string;
            title: string;
            author: string | null;
            quantity: number | null;
            unit: string | null;
            age: string | null;
            href: string;
        }[];
    } | null;
    handover?: ShiftPanel | null;
    focusQueue?: boolean;
    workQueue?: {
        preview?: boolean;
        counts: Record<WorkGroup, number>;
        group: WorkGroup;
        page: number;
        pages: number;
        items: {
            id: string;
            kind: string;
            title: string;
            quantity: number;
            unit: string;
            reason: string | null;
            time: string;
            href: string;
        }[];
    } | null;
    dailyPlans?: {
        claim?: Claim | null;
        id: string;
        record_number?: string;
        waste_type?: string;
        source?: string;
        pending?: number;
        approved?: number;
        waste_record_id?: string;
        date: string;
        late: boolean;
        unit: string;
        balance: number;
    }[];
    organizationName: string;
    operationalAlerts: OperationalAlert[];
    notificationSummary: NotificationSummary;
    header: {
        current_date: string;
        current_time: string;
        snapshot_month_label?: string;
        risk_status: 'normal' | 'warning' | 'critical';
        risk_label: string;
        risk_tone: 'green' | 'orange' | 'red';
    };
    filters: {
        month: string | null;
        organization_id: string | null;
    };
    availableMonths: Array<{
        value: string;
        label: string;
    }>;
    availableOrganizations: Array<{
        id: string;
        name: string;
        code: string;
    }>;
    stats: Stats;
    pendingApprovals: ApprovalItem[];
    wasteHaulingStatusDistribution: CategoryData[];
    wasteBacklogUrgencyDistribution: CategoryData[];
    fabaStats: FabaStats | null;
    fabaHeroStats:
        | (FabaStats & {
              year: number;
              current_fly_ash_balance: number;
          })
        | null;
    fabaChart: FabaChartData[];
    fabaMaterialBalanceDistribution: CategoryData[];
    fabaUtilizationDistribution: CategoryData[];
    fabaPendingApprovals: ApprovalItem[];
    fabaWarnings: Array<{
        month: number;
        period_label: string;
        message: string;
        closing_balance: number;
    }>;
    wasteChart: WasteChartData[];
    tasks: DashboardTaskItem[];
    taskContext: 'operator' | 'approver';
    wasteTasks: DashboardTaskItem[];
    fabaTasks: DashboardTaskItem[];
    haulingAttentionTasks: DashboardTaskItem[];
    wastePendingCount: number;
    fabaPendingCount: number;
    haulingAttentionCount: number;
}

const props = defineProps<Props>();
const { hasPermission, hasRole, isSuperAdmin } = usePermissions();
const teamHome = computed(
    () => !isSuperAdmin() && (hasRole('supervisor') || hasRole('coordinator')),
);
const supervisorHome = computed(
    () => teamHome.value && hasRole('supervisor') && !!props.decisions,
);
const decisionTable = computed(() => teamHome.value && !!props.decisions);
const homeTitle = computed(() =>
    isOperatorHome.value
        ? 'Hari ini'
        : teamHome.value
          ? hasRole('supervisor')
              ? 'Perlu ditinjau'
              : 'Pekerjaan tim'
          : 'Dashboard',
);
type ReviewGroup = 'all' | 'b3' | 'hauling' | 'faba';
const reviewGroups = {
    all: 'Semua',
    b3: 'B3',
    hauling: 'Angkut',
    faba: 'FABA',
};
const kinds: Record<string, string> = {
    records: 'Catatan B3',
    haulings: 'Realisasi angkut',
    'hauling-plans': 'Rencana angkut',
    schedule: 'Perubahan jadwal',
    'faba.production': 'Produksi FABA',
    'faba.utilization': 'Pemanfaatan FABA',
    'faba.adjustments': 'Penyesuaian FABA',
    period: 'Periode FABA',
};
function reviewUrl(review: ReviewGroup, review_page = 1) {
    return (
        dashboardRoute.url({
            query: { review, review_page, month: props.filters.month },
        }) + '#decisions'
    );
}
const showPlans = ref(false);

const { scopedUrl } = useOrganizationContext();
const canViewRecords = computed(
    () =>
        hasPermission('waste_records.view_all') ||
        hasPermission('waste_records.view_own'),
);
function recordsHref(attention?: string): string | undefined {
    return canViewRecords.value
        ? wasteManagementRoutes.records.index.url({
              query: {
                  month: props.filters.month,
                  ...(attention ? { attention } : {}),
              },
          })
        : undefined;
}
const notificationHref = computed(() =>
    notificationIndex.url({ query: { month: props.filters.month } }),
);
const criticalActionHref = computed(() =>
    props.stats.expired_waste > 0
        ? recordsHref('expired')
        : notificationHref.value,
);

const wasteStatsContext = computed(() => {
    const snapshotLabel = props.header.snapshot_month_label ?? 'periode aktif';
    return {
        label: 'Hingga periode terpilih',
        totalHint: `Tercatat sampai ${snapshotLabel}`,
        transportedHint: `Sudah terangkut valid`,
        backlogHint: `Termasuk sisa periode sebelumnya`,
        fabaLabel: props.header.snapshot_month_label ?? 'Periode terpilih',
    };
});

const activePanel = ref<'b3' | 'faba'>('b3');
const isRefreshing = ref(false);
const refreshError = ref(false);
const selectedMonth = ref(props.filters.month ?? '');
watch(
    () => props.filters.month,
    (month) => {
        selectedMonth.value = month ?? '';
    },
);

function changePeriod(): void {
    if (
        isRefreshing.value ||
        !props.availableMonths.some(
            (month) => month.value === selectedMonth.value,
        ) ||
        selectedMonth.value === props.filters.month
    )
        return;
    refreshError.value = false;
    router.get(
        scopedUrl(dashboardRoute.url()),
        {
            month: selectedMonth.value,
            ...(props.decisions && !props.decisions.preview
                ? {
                      review: props.decisions.group,
                      review_page: props.decisions.page,
                  }
                : {}),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                isRefreshing.value = true;
            },
            onError: () => {
                refreshError.value = true;
            },
            onFinish: () => {
                selectedMonth.value = props.filters.month ?? '';
                isRefreshing.value = false;
            },
        },
    );
}
const annualFabaStats = computed(() => [
    { label: 'Produksi', value: props.fabaHeroStats?.total_production ?? 0 },
    {
        label: 'Pemanfaatan',
        value: props.fabaHeroStats?.total_utilization ?? 0,
    },
    {
        label: 'Saldo Fly Ash',
        value: props.fabaHeroStats?.current_fly_ash_balance ?? 0,
    },
]);

const isOperatorHome = computed(() => props.taskContext === 'operator');
const canCreateRecord = computed(() => hasPermission('waste_records.create'));
const page = usePage();
onMounted(() => {
    if (props.focusQueue) {
        const queue = document.querySelector<HTMLElement>('[data-work-queue]');
        (queue?.querySelector<HTMLElement>('li a') ?? queue)?.focus();
    }
});
const canCreateHauling = computed(
    () =>
        hasPermission('waste_hauling.create') &&
        hasPermission('waste_hauling.submit'),
);
const canCreateFabaProduction = computed(() =>
    hasPermission('faba_production.create'),
);
const canCreateFabaUtilization = computed(() =>
    hasPermission('faba_utilization.create'),
);
const operatorPlans = computed(() => props.dailyPlans ?? []);

function queueUrl(queue: WorkGroup, queue_page = 1) {
    return dashboardRoute.url({ query: { queue, queue_page } });
}

const dashboardPanels = computed(() => [
    { value: 'b3', label: 'Limbah B3' },
    ...(props.fabaStats ? [{ value: 'faba', label: 'FABA' }] : []),
]);

function refreshDashboard(): void {
    if (isRefreshing.value) return;
    refreshError.value = false;
    router.reload({
        onStart: () => {
            isRefreshing.value = true;
        },
        onError: () => {
            refreshError.value = true;
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}
</script>

<template>
    <Head :title="homeTitle" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            v-if="isOperatorHome"
            data-testid="operator-home"
            class="mx-auto w-full max-w-3xl space-y-4 p-4"
            :aria-busy="isRefreshing"
        >
            <p
                v-if="refreshError"
                role="alert"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
            >
                Tugas belum dapat dimuat ulang. Coba perbarui kembali.
            </p>
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1
                        class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-white"
                    >
                        Hari ini
                    </h1>
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        {{ header.current_date }}
                    </p>
                </div>
                <Link
                    v-if="canCreateRecord"
                    :href="wasteManagementRoutes.records.create.url()"
                    :class="buttonVariants()"
                >
                    + Catat limbah B3
                </Link>
                <Link
                    v-if="canCreateFabaProduction"
                    :href="wasteManagementRoutes.faba.production.create.url()"
                    :class="
                        buttonVariants({ variant: 'outline', class: 'px-3' })
                    "
                >
                    Input produksi FABA
                </Link>
                <Link
                    v-if="canCreateFabaUtilization"
                    :href="wasteManagementRoutes.faba.utilization.create.url()"
                    :class="
                        buttonVariants({ variant: 'outline', class: 'px-3' })
                    "
                >
                    Pemanfaatan FABA
                </Link>
            </header>
            <section
                data-work-queue
                tabindex="-1"
                aria-label="Pekerjaan saya"
                class="rounded-2xl border bg-card p-4"
            >
                <h2 class="mb-3 text-base font-semibold">Tugas saya</h2>
                <p v-if="!workQueue" role="alert">
                    Antrean belum dapat dimuat.
                    <button
                        class="min-h-11 underline"
                        @click="refreshDashboard"
                    >
                        Coba lagi
                    </button>
                </p>
                <template v-else>
                    <nav
                        class="grid grid-cols-3 gap-1 sm:gap-2"
                        aria-label="Status tugas"
                    >
                        <Link
                            v-for="(label, key) in groups"
                            :key="key"
                            :href="queueUrl(key)"
                            :aria-current="
                                key === workQueue.group ? 'page' : undefined
                            "
                            class="flex min-h-11 flex-col items-center justify-center rounded-lg px-0.5 py-1.5 text-center text-xs font-medium wrap-anywhere sm:px-1.5"
                            :class="
                                key === workQueue.group
                                    ? 'bg-primary text-primary-foreground'
                                    : 'bg-muted'
                            "
                            ><b class="text-base">{{
                                workQueue.counts[key]
                            }}</b>
                            {{ label }}</Link
                        >
                    </nav>
                    <p v-if="workQueue.group === 'help'" class="mt-3 text-sm">
                        Hubungi Koordinator untuk transaksi yang terkunci atau
                        memerlukan tindak lanjut.
                    </p>
                    <ul class="divide-y">
                        <li
                            v-for="task in workQueue.preview
                                ? workQueue.items.slice(0, 1)
                                : workQueue.items"
                            :key="task.kind + task.id"
                            class="flex flex-wrap items-center justify-between gap-3 py-3"
                        >
                            <div class="min-w-0 flex-1 basis-52 break-words">
                                <p class="font-medium">
                                    {{ task.title }} ·
                                    {{
                                        displayQuantity(
                                            task.quantity,
                                            task.unit,
                                        )
                                    }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Diperbarui
                                    {{
                                        new Date(task.time).toLocaleString(
                                            'id-ID',
                                        )
                                    }}
                                </p>
                                <details
                                    v-if="
                                        task.reason && task.reason.length > 110
                                    "
                                    class="mt-1 text-sm"
                                >
                                    <summary class="cursor-pointer">
                                        {{ task.reason.slice(0, 110) }}… Baca
                                        selengkapnya
                                    </summary>
                                    {{ task.reason }}
                                </details>
                                <p
                                    v-else-if="task.reason"
                                    class="mt-1 text-sm whitespace-pre-line"
                                >
                                    {{ task.reason }}
                                </p>
                            </div>
                            <Link
                                :href="task.href"
                                class="inline-flex min-h-11 items-center rounded-lg border px-4 text-sm font-semibold"
                                >{{
                                    workQueue.group === 'revision'
                                        ? 'Perbaiki'
                                        : 'Lihat detail'
                                }}</Link
                            >
                        </li>
                    </ul>
                    <p
                        v-if="!workQueue.items.length"
                        class="mt-3 text-sm text-muted-foreground"
                    >
                        {{
                            Object.values(workQueue.counts).some(Boolean)
                                ? 'Tidak ada tugas pada status ini.'
                                : 'Tidak ada tugas tertunda.'
                        }}
                    </p>
                    <Link
                        v-if="
                            workQueue.preview &&
                            workQueue.counts[workQueue.group] > 1
                        "
                        :href="queueUrl(workQueue.group)"
                        class="inline-flex min-h-11 items-center text-sm font-semibold underline"
                        >Lihat semua ({{
                            workQueue.counts[workQueue.group]
                        }})</Link
                    >
                    <nav
                        v-else-if="workQueue.pages > 1"
                        class="flex justify-between gap-3 text-sm"
                    >
                        <Link
                            v-if="workQueue.page > 1"
                            :href="
                                queueUrl(workQueue.group, workQueue.page - 1)
                            "
                            >Sebelumnya</Link
                        >
                        <span
                            >{{ workQueue.page }} / {{ workQueue.pages }}</span
                        >
                        <Link
                            v-if="workQueue.page < workQueue.pages"
                            :href="
                                queueUrl(workQueue.group, workQueue.page + 1)
                            "
                            >Berikutnya</Link
                        >
                    </nav>
                </template>
            </section>

            <a
                v-if="operatorPlans.length"
                href="#jadwal"
                class="flex min-h-11 items-center justify-between gap-2 rounded-xl border bg-card px-3 text-sm font-semibold"
                >Jadwal angkut ({{ operatorPlans.length }})<span
                    :class="
                        operatorPlans.some((p) => p.late)
                            ? 'text-amber-800 dark:text-amber-200'
                            : 'text-muted-foreground'
                    "
                    >{{ operatorPlans.filter((p) => p.late).length }} terlambat
                    ↓</span
                ></a
            >

            <section
                id="jadwal"
                aria-labelledby="operator-schedule-heading"
                class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2
                        id="operator-schedule-heading"
                        class="text-base font-semibold text-slate-950 dark:text-white"
                    >
                        Jadwal angkut
                    </h2>
                    <span
                        class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 tabular-nums dark:bg-slate-800 dark:text-slate-200"
                    >
                        {{ operatorPlans.length }}
                    </span>
                </div>
                <Link
                    v-if="
                        (hasPermission('waste_hauling.view_all') ||
                            hasPermission('waste_hauling.view_own')) &&
                        page.props.hauling_plans_available &&
                        page.props.hauling_plans_enabled
                    "
                    class="inline-flex min-h-11 items-center text-sm underline"
                    :href="calendar()"
                    >Lihat kalender angkut</Link
                >
                <ul
                    v-if="operatorPlans.length"
                    class="mt-3 divide-y divide-slate-100 dark:divide-slate-800"
                >
                    <li
                        v-for="(plan, index) in showPlans
                            ? operatorPlans
                            : operatorPlans.slice(0, 1)"
                        :key="plan.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div class="min-w-0">
                            <p
                                v-if="
                                    !index ||
                                    operatorPlans[index - 1].late !== plan.late
                                "
                                class="text-xs font-semibold text-muted-foreground uppercase"
                            >
                                {{ plan.late ? 'Terlambat' : 'Hari ini' }}
                            </p>
                            <PlanIdentity :plan="plan" />
                        </div>
                        <ShiftAction
                            v-if="handover"
                            :panel="handover"
                            :plan="plan.id"
                            :claim="plan.claim"
                        />
                        <Link
                            v-if="
                                canCreateHauling &&
                                plan.balance > 0 &&
                                plan.waste_record_id &&
                                (!handover || plan.claim?.mine)
                            "
                            :href="
                                wasteManagementRoutes.haulings.create.url({
                                    query: {
                                        waste_record: plan.waste_record_id,
                                        waste_hauling_plan_id: plan.id,
                                    },
                                })
                            "
                            :class="
                                buttonVariants({
                                    variant: 'outline',
                                    class: 'px-3',
                                })
                            "
                        >
                            Catat realisasi
                        </Link>
                    </li>
                </ul>
                <p
                    v-else
                    class="mt-2 text-sm text-slate-500 dark:text-slate-400"
                >
                    Belum ada jadwal yang bisa diangkut hari ini.
                </p>
                <button
                    v-if="operatorPlans.length > 1"
                    class="min-h-11 underline"
                    :aria-expanded="showPlans"
                    @click="showPlans = !showPlans"
                >
                    {{
                        showPlans
                            ? 'Ringkas'
                            : 'Semua jadwal (' + operatorPlans.length + ')'
                    }}
                </button>
            </section>
        </div>
        <div
            v-else
            class="mx-auto w-full max-w-[1680px] space-y-4 p-4"
            :aria-busy="isRefreshing"
        >
            <p
                v-if="refreshError"
                role="alert"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100"
            >
                Ringkasan belum dapat diperbarui. Data sebelumnya tetap
                ditampilkan. Coba perbarui kembali.
            </p>
            <section
                v-if="teamHome"
                class="space-y-3"
                aria-labelledby="team-heading"
            >
                <div
                    v-if="supervisorHome"
                    class="flex flex-wrap items-baseline justify-between gap-1"
                >
                    <h1
                        id="team-heading"
                        class="text-2xl font-semibold tracking-tight"
                    >
                        Perlu keputusan
                    </h1>
                    <span class="text-sm text-muted-foreground"
                        >Tugas aktif · Semua periode</span
                    >
                </div>
                <h1 v-else id="team-heading" class="text-xl font-semibold">
                    {{ homeTitle }}
                </h1>

                <nav
                    v-if="hasRole('coordinator')"
                    class="flex flex-wrap gap-2 text-sm font-medium"
                >
                    <Link
                        v-if="
                            decisions &&
                            (hasPermission('waste_records.approve') ||
                                hasPermission('waste_records.reject'))
                        "
                        :href="reviewUrl('b3')"
                        :class="buttonVariants()"
                        >Periksa catatan B3</Link
                    >
                    <Link
                        v-if="
                            canCreatePlan &&
                            (hasPermission('waste_hauling.view_all') ||
                                hasPermission('waste_hauling.view_own'))
                        "
                        :href="calendar()"
                        class="flex min-h-11 items-center rounded-lg border px-3"
                        >Buka kalender</Link
                    >
                </nav>
                <section
                    id="decisions"
                    v-if="decisions"
                    tabindex="-1"
                    class="scroll-mt-20 rounded-xl border bg-card"
                    :class="decisionTable ? 'overflow-hidden' : 'space-y-3 p-4'"
                >
                    <h2
                        :class="
                            supervisorHome
                                ? 'sr-only'
                                : 'px-3 pt-3 font-semibold'
                        "
                    >
                        Perlu keputusan ({{ decisions.counts.all }})
                    </h2>
                    <div v-if="reviewed" role="status" class="px-3">
                        Keputusan tersimpan.
                        <Link
                            v-if="decisions.items.length"
                            class="inline-flex min-h-11 items-center underline"
                            :href="decisions.items[0].href"
                            >Tinjau berikutnya</Link
                        >
                    </div>
                    <div
                        :class="
                            decisionTable
                                ? 'flex flex-wrap items-center justify-between gap-1 p-3'
                                : ''
                        "
                    >
                        <nav
                            class="flex flex-wrap gap-2"
                            aria-label="Filter keputusan"
                        >
                            <Link
                                v-for="(label, key) in reviewGroups"
                                v-show="
                                    key === 'all' ||
                                    decisions.counts[key] ||
                                    key === decisions.group
                                "
                                :key="key"
                                :aria-current="
                                    key === decisions.group ? 'page' : undefined
                                "
                                :href="reviewUrl(key)"
                                class="inline-flex min-h-11 items-center rounded-lg border px-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
                                :class="
                                    key === decisions.group
                                        ? 'border-emerald-800 bg-emerald-800 text-white'
                                        : 'hover:bg-muted'
                                "
                                >{{ label }} ({{ decisions.counts[key] }})</Link
                            >
                        </nav>
                        <Link
                            v-if="decisions.preview && decisions.pages > 1"
                            :href="reviewUrl('all')"
                            class="inline-flex min-h-11 items-center px-2 text-sm font-semibold text-emerald-800 underline-offset-4 hover:underline dark:text-emerald-300"
                            >Lihat semua ({{ decisions.counts.all }})</Link
                        >
                    </div>
                    <DecisionList
                        v-if="decisionTable && decisions.items.length"
                        :items="decisions.items"
                        :kinds="kinds"
                    />
                    <div
                        v-else-if="!decisionTable"
                        class="grid gap-2 md:grid-cols-2"
                    >
                        <Link
                            v-for="task in decisions.items"
                            :key="task.kind + task.id"
                            :href="task.href"
                            class="grid gap-1 rounded-lg border p-3 text-sm wrap-anywhere hover:bg-muted"
                        >
                            <strong
                                >{{ kinds[task.kind] }} ·
                                {{ task.title }}</strong
                            >
                            <span
                                >{{ task.author || 'Pembuat belum tercatat' }}
                                <b v-if="task.quantity !== null"
                                    >·
                                    {{ task.quantity.toLocaleString('id-ID') }}
                                    {{ task.unit }}</b
                                ></span
                            >
                            <span class="text-muted-foreground">{{
                                task.age || 'Waktu pengajuan belum tercatat'
                            }}</span>
                            <span class="font-semibold underline"
                                >Tinjau</span
                            ></Link
                        >
                    </div>
                    <p
                        v-if="!decisions.items.length"
                        class="p-4 text-sm text-muted-foreground"
                    >
                        {{
                            decisions.counts.all
                                ? 'Tidak ada hasil untuk filter ini.'
                                : 'Tidak ada keputusan tertunda.'
                        }}
                    </p>
                    <nav
                        v-if="!decisions.preview && decisions.pages > 1"
                        class="flex items-center justify-between gap-4 border-t p-3 text-sm"
                    >
                        >
                        <Link
                            v-if="decisions.page > 1"
                            :href="
                                reviewUrl(decisions.group, decisions.page - 1)
                            "
                            class="py-3 underline"
                            >Sebelumnya</Link
                        >
                        {{ decisions.page }} / {{ decisions.pages }}
                        <Link
                            v-if="decisions.page < decisions.pages"
                            :href="
                                reviewUrl(decisions.group, decisions.page + 1)
                            "
                            class="py-3 underline"
                            >Berikutnya</Link
                        >
                    </nav>
                </section>
            </section>

            <p class="sr-only" role="status" aria-live="polite">
                {{
                    isRefreshing
                        ? 'Memperbarui ringkasan operasional.'
                        : 'Ringkasan operasional siap.'
                }}
            </p>
            <div
                class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-800"
            >
                <div aria-label="Bagian dashboard" class="flex gap-1">
                    <button
                        v-for="panel in dashboardPanels"
                        :key="panel.value"
                        type="button"
                        :aria-pressed="activePanel === panel.value"
                        :aria-controls="
                            supervisorHome
                                ? 'dashboard-analysis'
                                : panel.value === 'b3'
                                  ? 'limbah'
                                  : 'faba'
                        "
                        class="min-h-11 rounded-lg px-4 text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
                        :class="
                            activePanel === panel.value
                                ? 'border-b-2 border-emerald-700 font-semibold text-emerald-800 dark:text-emerald-300'
                                : 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-900'
                        "
                        @click="activePanel = panel.value as 'b3' | 'faba'"
                    >
                        {{ panel.label }}
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-2 pb-1">
                    <label for="dashboard-period" class="sr-only"
                        >Periode ringkasan</label
                    >
                    <div
                        class="flex min-h-10 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                    >
                        <CalendarDays
                            class="size-4 shrink-0 text-slate-400"
                            aria-hidden="true"
                        />
                        <select
                            id="dashboard-period"
                            v-model="selectedMonth"
                            :disabled="isRefreshing || !availableMonths.length"
                            class="min-h-10 bg-transparent font-semibold focus-visible:outline-2 focus-visible:outline-blue-600 disabled:cursor-wait"
                            @change="changePeriod"
                        >
                            <option
                                v-for="month in availableMonths"
                                :key="month.value"
                                :value="month.value"
                            >
                                Laporan
                                {{
                                    new Date(
                                        month.value + '-01T00:00:00',
                                    ).toLocaleDateString('id-ID', {
                                        month: 'long',
                                        year: 'numeric',
                                    })
                                }}
                            </option>
                        </select>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 disabled:cursor-wait disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                        :disabled="isRefreshing"
                        @click="refreshDashboard"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{
                                'animate-spin motion-reduce:animate-none':
                                    isRefreshing,
                            }"
                            aria-hidden="true"
                        />
                        {{ isRefreshing ? 'Memperbarui.' : 'Perbarui' }}
                    </button>
                </div>
            </div>
            <section
                v-if="supervisorHome"
                id="dashboard-analysis"
                aria-label="Analisis laporan"
                data-report
            >
                <WasteFlowChart
                    v-if="activePanel === 'b3'"
                    :data="wasteChart"
                    :organization-id="filters.organization_id"
                />
                <FabaTrendChart v-else :data="fabaChart" />
            </section>
            <details
                v-if="handover?.supervisor && operatorPlans.length"
                class="rounded-xl border p-4"
            >
                <summary class="min-h-11 cursor-pointer font-medium">
                    Tugas aktif hari ini · Belum diambil ({{
                        operatorPlans.filter((p) => !p.claim?.owner).length
                    }}) · Menunggu serah terima ({{
                        operatorPlans.filter((p) => p.claim?.recipient).length
                    }})
                </summary>
                <div
                    v-for="plan in operatorPlans"
                    :key="plan.id"
                    class="flex flex-wrap items-center justify-between gap-3 border-t py-3"
                >
                    <PlanIdentity :plan="plan" />
                    <ShiftAction
                        :panel="handover"
                        :plan="plan.id"
                        :claim="plan.claim"
                    />
                </div>
            </details>
            <nav v-if="teamHome" class="flex flex-wrap gap-3 text-sm">
                <Link
                    v-if="hasPermission('waste_types.view')"
                    :href="readiness()"
                    class="inline-flex min-h-11 items-center rounded-lg border px-4"
                    >Kesiapan data master</Link
                >
                <Link
                    v-if="
                        hasPermission('waste_hauling.view_all') &&
                        hasPermission('waste_records.view_all')
                    "
                    :href="insights()"
                    class="inline-flex min-h-11 items-center rounded-lg border px-4"
                    >Analisis pengangkutan</Link
                >
            </nav>

            <ActionCenter
                :key="activePanel"
                :section="activePanel"
                :tasks="
                    (activePanel === 'b3'
                        ? [...wasteTasks, ...haulingAttentionTasks]
                        : fabaTasks
                    ).filter((t) => !decisions || t.task_group !== 'approval')
                "
                :plans="activePanel === 'b3' ? dailyPlans : []"
            />
            <section
                v-if="activePanel === 'b3'"
                id="ringkasan"
                aria-label="Ringkasan periode terpilih"
                class="scroll-mt-24 space-y-4"
            >
                <ComplianceHero
                    v-if="stats.expired_waste <= 0"
                    compact
                    :total-indicators="notificationSummary.total_count"
                    :pending-hauling-approvals="
                        notificationSummary.pending_hauling_approvals_count ?? 0
                    "
                    :pending-hauling-plans="
                        notificationSummary.pending_hauling_plans_count ?? 0
                    "
                    :expired-waste="stats.expired_waste"
                    :expiring-soon-waste="stats.expiring_soon_waste"
                    :pending-waste-approvals="
                        notificationSummary.pending_waste_approvals_count
                    "
                    :pending-faba-approvals="
                        notificationSummary.pending_faba_approvals_count
                    "
                    :faba-warnings="notificationSummary.faba_warnings_count"
                    :risk-status="header.risk_status"
                    :risk-label="header.risk_label"
                    :risk-tone="header.risk_tone"
                    :show-metric-cards="false"
                    :action-href="criticalActionHref"
                    :inbox-href="notificationHref"
                />
                <div
                    v-else
                    role="status"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-950 dark:border-red-900 dark:bg-red-950/40 dark:text-red-100"
                >
                    <strong
                        >{{ stats.expired_waste }} catatan melewati batas
                        simpan</strong
                    >
                    <Link
                        :href="criticalActionHref ?? notificationHref"
                        class="inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
                        >{{
                            canViewRecords
                                ? 'Tinjau catatan kritis'
                                : 'Buka pemberitahuan'
                        }}</Link
                    >
                </div>
                <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <CompactStat
                        compact
                        title="Total Catatan Limbah"
                        :href="recordsHref()"
                        :value="stats.waste_total_records_snapshot"
                        :context-label="wasteStatsContext.label"
                    />
                    <CompactStat
                        compact
                        title="Menunggu Ditinjau"
                        :href="recordsHref('pending')"
                        :value="stats.pending_records"
                        context-label="Periode terpilih"
                        :color="stats.pending_records > 0 ? 'orange' : 'blue'"
                    />
                    <CompactStat
                        compact
                        title="Belum Terangkut"
                        :href="recordsHref('backlog')"
                        :value="stats.waste_untransported_records_snapshot"
                        :context-label="wasteStatsContext.label"
                    />
                    <CompactStat
                        compact
                        title="Melewati Batas Simpan"
                        :href="recordsHref('expired')"
                        :value="stats.expired_waste"
                        context-label="Kepatuhan"
                        :color="stats.expired_waste > 0 ? 'red' : 'emerald'"
                    />
                </div>
            </section>
            <section
                v-if="activePanel === 'b3'"
                id="limbah"
                aria-labelledby="limbah-title"
                class="scroll-mt-24 space-y-4"
            >
                <h2 id="limbah-title" class="sr-only">Limbah B3</h2>
                <div
                    v-if="!supervisorHome"
                    class="grid items-start gap-4"
                    :class="{
                        'xl:grid-cols-[minmax(0,1fr)_320px]': !decisions,
                    }"
                >
                    <WasteFlowChart
                        :data="wasteChart"
                        :organization-id="filters.organization_id"
                    />
                    <TaskListPanel
                        v-if="!decisions"
                        section="b3"
                        :waste-tasks="wasteTasks"
                        :faba-tasks="fabaTasks"
                        :hauling-attention-tasks="haulingAttentionTasks"
                        :task-context="taskContext"
                        :waste-pending-count="wastePendingCount"
                        :faba-pending-count="fabaPendingCount"
                        :hauling-attention-count="haulingAttentionCount"
                    />
                </div>
                <details
                    class="rounded-xl border bg-white p-4 dark:border-slate-800 dark:bg-slate-900"
                >
                    <summary
                        class="cursor-pointer text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        Rincian status limbah
                    </summary>
                    <div
                        data-testid="dashboard-status-panels"
                        class="mt-4 grid items-start gap-4 lg:grid-cols-3"
                    >
                        <Card
                            class="min-w-0 gap-0 rounded-2xl border-slate-200 bg-white py-0 shadow-none dark:border-slate-800 dark:bg-slate-900"
                        >
                            <CardHeader class="px-4 py-3"
                                ><CardTitle class="text-base"
                                    >Pengangkutan limbah</CardTitle
                                >
                                <p class="text-xs text-slate-500">
                                    Jumlah catatan, mencakup semua satuan.
                                </p></CardHeader
                            >
                            <CardContent class="px-4 pb-4"
                                ><DistributionSummary
                                    :data="wasteHaulingStatusDistribution"
                                    unit="catatan"
                            /></CardContent>
                        </Card>
                        <Card
                            class="min-w-0 gap-0 rounded-2xl border-slate-200 bg-white py-0 shadow-none dark:border-slate-800 dark:bg-slate-900"
                        >
                            <CardHeader class="px-4 py-3"
                                ><CardTitle class="text-base"
                                    >Batas penyimpanan</CardTitle
                                >
                                <p class="text-xs text-slate-500">
                                    Sisa limbah pada periode yang dipilih.
                                </p></CardHeader
                            >
                            <CardContent class="px-4 pb-4"
                                ><DistributionSummary
                                    :data="wasteBacklogUrgencyDistribution"
                                    unit="catatan"
                            /></CardContent>
                        </Card>
                        <Card
                            class="min-w-0 gap-0 rounded-2xl border-blue-200 bg-blue-50/50 py-0 shadow-none dark:border-blue-900 dark:bg-blue-950/20"
                        >
                            <CardHeader class="px-4 py-3"
                                ><CardTitle class="text-base"
                                    >Belum selesai diangkut</CardTitle
                                >
                                <p class="text-xs text-slate-500">
                                    {{ wasteStatsContext.label }}
                                </p></CardHeader
                            >
                            <CardContent class="px-4 pb-4"
                                ><p
                                    class="text-4xl font-semibold tracking-tight text-slate-950 tabular-nums dark:text-white"
                                >
                                    {{
                                        stats.waste_untransported_records_snapshot.toLocaleString(
                                            'id-ID',
                                        )
                                    }}
                                    <span
                                        class="text-sm font-normal text-slate-500"
                                        >catatan</span
                                    >
                                </p>
                                <p
                                    class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300"
                                >
                                    Termasuk realisasi sebagian.
                                </p></CardContent
                            >
                        </Card>
                    </div>
                </details>
            </section>
            <section
                v-else-if="fabaStats"
                id="faba"
                aria-labelledby="faba-title"
                class="scroll-mt-24 space-y-4"
            >
                <h2 id="faba-title" class="sr-only">FABA</h2>
                <div
                    v-if="!supervisorHome"
                    :class="{
                        'grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_320px]':
                            !decisions && hasPermission('faba_approvals.view'),
                    }"
                >
                    <FabaTrendChart :data="fabaChart" /><TaskListPanel
                        v-if="!decisions"
                        section="faba"
                        :waste-tasks="wasteTasks"
                        :faba-tasks="fabaTasks"
                        :hauling-attention-tasks="haulingAttentionTasks"
                        :task-context="taskContext"
                        :waste-pending-count="wastePendingCount"
                        :faba-pending-count="fabaPendingCount"
                        :hauling-attention-count="haulingAttentionCount"
                    />
                </div>
                <details
                    class="rounded-xl border bg-white p-4 dark:border-slate-800 dark:bg-slate-900"
                >
                    <summary
                        class="cursor-pointer text-sm font-medium focus-visible:outline-2 focus-visible:outline-blue-600"
                    >
                        Rincian tahunan &amp; komposisi material
                    </summary>
                    <div class="mt-4 space-y-4">
                        <div
                            class="rounded-2xl border border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <p
                                class="mb-4 text-xs font-medium text-slate-500 dark:text-slate-400"
                            >
                                Produksi dan pemanfaatan tahun
                                {{ fabaHeroStats?.year }}. Saldo Fly Ash memakai
                                periode FABA terbaru, bukan periode ringkasan
                                yang dipilih.
                            </p>
                            <dl class="grid gap-4 sm:grid-cols-3">
                                <div
                                    v-for="stat in annualFabaStats"
                                    :key="stat.label"
                                >
                                    <dt
                                        class="text-sm text-slate-500 dark:text-slate-400"
                                    >
                                        {{ stat.label }}
                                    </dt>
                                    <dd
                                        class="mt-1 text-2xl font-semibold tracking-tight text-slate-950 tabular-nums dark:text-white"
                                    >
                                        {{
                                            stat.value.toLocaleString('id-ID', {
                                                maximumFractionDigits: 2,
                                            })
                                        }}
                                        <span
                                            class="text-sm font-normal text-slate-500 dark:text-slate-400"
                                            >ton</span
                                        >
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        <div
                            data-testid="dashboard-faba-composition"
                            class="grid items-start gap-4 lg:grid-cols-3"
                        >
                            <Card
                                v-for="material in ['Fly Ash', 'Bottom Ash']"
                                :key="material"
                                class="min-w-0 gap-0 rounded-2xl border-slate-200 bg-white py-0 shadow-none dark:border-slate-800 dark:bg-slate-900"
                            >
                                <CardHeader class="px-4 py-3"
                                    ><CardTitle class="text-base"
                                        >Saldo {{ material }}</CardTitle
                                    ></CardHeader
                                >
                                <CardContent class="px-4 pb-4"
                                    ><DistributionSummary
                                        :data="
                                            fabaMaterialBalanceDistribution.filter(
                                                (item) =>
                                                    item.label === material,
                                            )
                                        "
                                        unit="ton"
                                        empty-label="Belum ada saldo material pada snapshot ini."
                                        prominent
                                /></CardContent>
                            </Card>
                            <Card
                                class="min-w-0 gap-0 rounded-2xl border-slate-200 bg-white py-0 shadow-none dark:border-slate-800 dark:bg-slate-900"
                            >
                                <CardHeader class="px-4 py-3"
                                    ><CardTitle class="text-base"
                                        >Pemanfaatan material</CardTitle
                                    ></CardHeader
                                >
                                <CardContent class="px-4 pb-4"
                                    ><DistributionSummary
                                        :data="fabaUtilizationDistribution"
                                        unit="ton"
                                        empty-label="Belum ada pemanfaatan pada snapshot ini."
                                /></CardContent>
                            </Card>
                        </div>
                    </div>
                </details>
            </section>
        </div>
    </AppLayout>
</template>
