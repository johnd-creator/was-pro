<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    CheckCircle2,
    ClipboardList,
    Clock3,
    FilePenLine,
    ShieldAlert,
    Truck,
} from 'lucide-vue-next';
import type { LucideIcon } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';

import { operationalAccess, preferredQueue } from '@/lib/operational-access';
import routes from '@/routes/waste-management';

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

type TabType = 'waste' | 'faba' | 'hauling_attention';

interface Props {
    section?: 'b3' | 'faba';
    wasteTasks: DashboardTaskItem[];
    fabaTasks: DashboardTaskItem[];
    haulingAttentionTasks: DashboardTaskItem[];
    taskContext: 'operator' | 'approver';
    wastePendingCount: number;
    fabaPendingCount: number;
    haulingAttentionCount: number;
}

const props = defineProps<Props>();
const page = usePage();
const { hasPermission } = usePermissions();
const access = computed(() =>
    operationalAccess(
        hasPermission,
        page.props.hauling_plans_available === true,
    ),
);
const tabs = computed(() => {
    const a = access.value;
    const queues = [
        {
            value: 'waste',
            label: 'Catatan B3',
            visible: a.records || a.reviewRecords,
            count: props.wastePendingCount,
            tasks: props.wasteTasks,
            actionable:
                a.reviewRecords ||
                (a.editRecords &&
                    props.wasteTasks.some(
                        (task) => task.task_group === 'revision',
                    )),
            href: a.reviewRecords
                ? routes.records.pendingApproval.url()
                : routes.records.index.url(),
            action: a.reviewRecords ? 'Tinjau catatan' : 'Buka catatan',
        },
        {
            value: 'faba',
            label: 'FABA',
            visible: a.periods,
            count: props.fabaPendingCount,
            tasks: props.fabaTasks,
            actionable:
                a.reviewPeriods ||
                props.fabaTasks.some((task) => task.task_group === 'revision'),
            href: routes.faba.approvals.index.url(),
            action: 'Buka persetujuan bulanan',
        },
        {
            value: 'hauling_attention',
            label: 'Angkut',
            visible: a.haulings || a.reviewHaulings,
            count: props.haulingAttentionCount,
            tasks: props.haulingAttentionTasks,
            actionable:
                a.reviewHaulings || hasPermission('waste_hauling.submit'),
            href: a.reviewHaulings
                ? routes.haulings.pendingApproval.url()
                : routes.haulings.index.url(),
            action: a.reviewHaulings
                ? 'Tinjau pengangkutan'
                : 'Buka pengangkutan',
        },
    ] as const;
    return queues.filter(
        (queue) =>
            queue.visible &&
            (!props.section ||
                (props.section === 'faba'
                    ? queue.value === 'faba'
                    : queue.value !== 'faba')),
    );
});
const selected = ref<TabType>();
const current = computed(
    () =>
        tabs.value.find((tab) => tab.value === selected.value) ??
        preferredQueue(tabs.value),
);
const { context } = useOrganizationContext();
watch(
    () => context.value?.organization?.id,
    () => {
        selected.value = undefined;
    },
);
const activeTasks = computed(() => current.value?.tasks ?? []);
const activePendingCount = computed(() => current.value?.count ?? 0);
const panelTitle = computed(() =>
    props.taskContext === 'operator'
        ? 'Tindak lanjut saya'
        : 'Tugas dan persetujuan',
);

function taskDestination(task: DashboardTaskItem): string {
    if (task.type === 'waste_record') {
        if (task.task_group === 'revision' && access.value.editRecords)
            return routes.records.edit.url(task.id);
        if (access.value.records) return routes.records.show.url(task.id);
        return routes.records.pendingApproval.url();
    }
    return task.href;
}

function statusBadgeClass(priority: DashboardTaskItem['priority']): string {
    switch (priority) {
        case 'danger':
            return 'border-red-200 bg-red-50 text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200';
        case 'warning':
            return 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200';
        case 'success':
            return 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-200';
        case 'info':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900/60 dark:bg-sky-950/40 dark:text-sky-200';
        default:
            return 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200';
    }
}

function leadingIcon(task: DashboardTaskItem): LucideIcon {
    if (task.task_group === 'revision') {
        return FilePenLine;
    }

    if (task.type === 'faba_approval') {
        return ShieldAlert;
    }

    if (task.type === 'waste_hauling') {
        return Truck;
    }

    if (task.task_group === 'approval') {
        return ClipboardList;
    }

    return ShieldAlert;
}
</script>

<template>
    <Card
        v-if="current"
        class="min-w-0 gap-0 overflow-hidden rounded-2xl border-slate-200 bg-white py-0 shadow-none dark:border-slate-800 dark:bg-slate-900"
    >
        <CardHeader class="gap-3 px-4 pt-3 pb-3">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <CardTitle class="text-base font-semibold">{{
                        panelTitle
                    }}</CardTitle>
                </div>
                <ClipboardList
                    class="size-5 text-slate-400"
                    aria-hidden="true"
                />
            </div>
            <div
                class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-950"
                role="group"
                aria-label="Jenis tindak lanjut"
            >
                <button
                    v-for="tab in tabs"
                    :key="tab.value"
                    type="button"
                    :aria-pressed="current.value === tab.value"
                    class="flex min-h-11 flex-1 flex-wrap items-center justify-center gap-1 rounded-lg px-1 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
                    :class="
                        current.value === tab.value
                            ? 'bg-white text-blue-700 shadow-sm dark:bg-slate-800 dark:text-blue-300'
                            : 'text-slate-600 hover:text-slate-950 dark:text-slate-400 dark:hover:text-white'
                    "
                    @click="selected = tab.value"
                >
                    {{ tab.label
                    }}<span
                        class="rounded-md bg-slate-100 px-1.5 py-0.5 tabular-nums dark:bg-slate-900"
                        >{{ tab.count }}</span
                    >
                </button>
            </div>
        </CardHeader>
        <CardContent class="px-4 pb-4">
            <div
                class="mb-3 flex items-center justify-between gap-2 text-xs text-slate-500 dark:text-slate-400"
                aria-live="polite"
            >
                <span>{{ activePendingCount }} tugas</span
                ><span v-if="activeTasks.length > 0"
                    >{{ activeTasks.length }} ditampilkan</span
                >
            </div>
            <div
                v-if="activeTasks.length === 0"
                class="flex min-h-52 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-slate-200 px-5 py-8 text-center dark:border-slate-700"
            >
                <CheckCircle2
                    class="size-7 text-emerald-600 dark:text-emerald-400"
                    aria-hidden="true"
                />
                <p
                    class="text-sm font-semibold text-slate-800 dark:text-slate-100"
                >
                    {{
                        activePendingCount > 0
                            ? 'Rincian tugas belum tersedia'
                            : 'Tidak ada tugas pada kategori ini'
                    }}
                </p>
                <p
                    v-if="activePendingCount > 0"
                    class="max-w-56 text-xs leading-5 text-muted-foreground"
                >
                    Gunakan tautan di bawah untuk memeriksa tugas.
                </p>
            </div>
            <ul
                v-else
                class="max-h-[440px] space-y-2 overflow-y-auto pr-1"
                aria-label="Daftar tindak lanjut"
            >
                <li v-for="task in activeTasks" :key="task.id">
                    <Link
                        :href="taskDestination(task)"
                        class="group block rounded-xl border border-slate-200 p-3 transition-colors hover:border-blue-300 hover:bg-blue-50/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-slate-800 dark:hover:border-blue-700 dark:hover:bg-blue-950/30"
                        ><div class="flex items-start gap-3">
                            <span
                                class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300"
                                ><component
                                    :is="leadingIcon(task)"
                                    class="size-4"
                                    aria-hidden="true"
                            /></span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-sm leading-5 font-semibold break-words text-slate-900 dark:text-slate-100"
                                >
                                    {{ task.title }}
                                </p>
                                <p
                                    class="mt-1 line-clamp-2 text-xs leading-5 text-slate-500 dark:text-slate-400"
                                >
                                    {{ task.subtitle }}
                                </p>
                                <div
                                    class="mt-3 flex flex-wrap items-center gap-2"
                                >
                                    <span
                                        class="rounded-md border px-2 py-0.5 text-[11px] font-medium"
                                        :class="statusBadgeClass(task.priority)"
                                        >{{
                                            task.task_group === 'approval'
                                                ? 'Menunggu persetujuan'
                                                : task.task_group === 'revision'
                                                  ? 'Perlu revisi'
                                                  : task.status ===
                                                      'Menunggu review'
                                                    ? 'Menunggu tinjauan'
                                                    : task.status
                                        }}</span
                                    ><span
                                        class="inline-flex items-center gap-1 text-[11px] text-slate-500 dark:text-slate-400"
                                        ><Clock3
                                            class="size-3"
                                            aria-hidden="true"
                                        />{{ task.age_label }}</span
                                    >
                                </div>
                            </div>
                            <ArrowRight
                                class="mt-1 size-4 shrink-0 text-slate-400 group-hover:text-blue-600"
                                aria-hidden="true"
                            /></div
                    ></Link>
                </li>
            </ul>
            <Link
                v-if="current.value === 'hauling_attention' && access.plans"
                :href="routes.haulingPlans.index.url()"
                class="mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-blue-200 px-4 text-sm font-semibold text-blue-700 hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-blue-800 dark:text-blue-300 dark:hover:bg-blue-950"
                >Buka Rencana Angkut<ArrowRight
                    class="size-4"
                    aria-hidden="true"
            /></Link>
            <Link
                :href="current.href"
                class="mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                >{{ current.action
                }}<ArrowRight class="size-4" aria-hidden="true"
            /></Link>
        </CardContent>
    </Card>
</template>
