<script setup lang="ts">
import { usePage, useRemember } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-vue-next';
import { computed, ref, reactive, unref } from 'vue';
import { create } from '@/actions/App/Http/Controllers/WasteManagement/WasteHaulingsController';
import Link from '@/components/OrganizationLink.vue';
import { Button } from '@/components/ui/button';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { formatLocalDate } from '@/lib/date';
import { calendarDays, statusFor, totals } from '@/lib/schedule';
import { schedule, show } from '@/routes/waste-management/hauling-plans';
import type { HaulingPlan } from '@/types/hauling-plan';
const props = defineProps<{
    plans: HaulingPlan[];
    scheduleEnabled?: boolean;
    canCreate: boolean;
    today: string;
}>();
const { scopedUrl } = useOrganizationContext();
const userId = usePage().props.auth.user?.id;
const moving = ref<HaulingPlan>();
const change = useForm({ decision: 'request', requested_date: '', reason: '' });
const confirmMove = ref<HTMLDialogElement>();
function movable(p: HaulingPlan) {
    return (
        !!props.scheduleEnabled &&
        props.canCreate &&
        p.status === 'approved' &&
        p.schedule_decision !== 'pending' &&
        p.pending_actual_quantity === 0 &&
        p.remaining_plan_quantity > 0 &&
        p.created_by?.id === userId
    );
}
function requestMove(p: HaulingPlan, day: string) {
    if (!movable(p)) return;
    moving.value = p;
    change.clearErrors();
    change.reset();
    change.requested_date = day;
    confirmMove.value?.showModal();
}
function sendChange() {
    if (!moving.value || change.processing) return;
    change.post(scopedUrl(schedule.url(moving.value.id)), {
        preserveScroll: true,
        onSuccess: () => {
            confirmMove.value?.close();
            moving.value = undefined;
        },
    });
}
const emit = defineEmits<{ add: [day: string] }>();
const state = unref(
    useRemember(
        reactive({
            day: props.today,
            selectedDay: props.today,
            view:
                typeof window !== 'undefined' && window.innerWidth < 640
                    ? 'Agenda'
                    : 'Bulan',
        }),
        'angkut:kalender',
    ),
);
const filter = ref(
    new URL(usePage().url, 'https://local.invalid').searchParams.get('view') ===
        'overdue'
        ? 'Terlambat'
        : '',
);
const date = computed(() => new Date(state.day + 'T12:00:00'));
const monthLabel = computed(() =>
    date.value.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }),
);
const days = computed(() =>
    calendarDays(state.day, state.view === 'Minggu').map((d) =>
        formatLocalDate(d),
    ),
);
const label = (day: string) =>
    new Date(day + 'T12:00:00').toLocaleDateString('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    });
const status = (p: HaulingPlan) => statusFor(p, props.today);
const waiting = (p: HaulingPlan) =>
    p.schedule_decision === 'pending' || p.status === 'pending_approval';
const metrics = computed(() => [
    {
        label: 'Hari ini',
        rows: props.plans.filter((p) => p.planned_date === props.today),
    },
    { label: 'Menunggu', rows: props.plans.filter(waiting) },
    {
        label: 'Siap diangkut',
        rows: props.plans.filter(
            (p) =>
                p.status === 'approved' &&
                !waiting(p) &&
                p.remaining_plan_quantity > 0,
        ),
    },
    {
        label: 'Terlambat',
        rows: props.plans.filter((p) => status(p) === 'Melewati jadwal'),
    },
]);
const byDay = computed(() => {
    const result = new Map<string, HaulingPlan[]>();
    for (const p of props.plans) {
        const rows = result.get(p.planned_date);
        if (rows) rows.push(p);
        else result.set(p.planned_date, [p]);
    }
    return result;
});
function summary(day: string) {
    const counts = new Map<string, { count: number; plan: HaulingPlan }>();
    for (const plan of byDay.value.get(day) ?? []) {
        const key = status(plan);
        const entry = counts.get(key);
        if (entry) entry.count++;
        else counts.set(key, { count: 1, plan });
    }
    return [...counts.entries()];
}
function move(step: number) {
    const d = new Date(date.value);
    if (state.view === 'Minggu') d.setDate(d.getDate() + step * 7);
    else d.setMonth(d.getMonth() + step, 1);
    state.day = formatLocalDate(d);
    state.selectedDay = '';
    filter.value = '';
}
function select(day: string) {
    filter.value = '';
    state.selectedDay = day;
    if (day) state.day = day;
}
function color(p: HaulingPlan) {
    if (waiting(p)) return 'bg-amber-100 text-amber-900';
    if (status(p) === 'Melewati jadwal' || p.status === 'rejected')
        return 'bg-rose-100 text-rose-900';
    if (['Selesai', 'Ditutup'].includes(status(p)))
        return 'bg-slate-100 text-slate-700';
    return p.approved_actual_quantity || p.pending_actual_quantity
        ? 'bg-sky-100 text-sky-900'
        : 'bg-emerald-100 text-emerald-900';
}
const groups = computed(() => {
    const rows =
        metrics.value.find((m) => m.label === filter.value)?.rows ??
        (state.view === 'Agenda'
            ? props.plans.filter((p) =>
                  p.planned_date.startsWith(state.day.slice(0, 7)),
              )
            : (byDay.value.get(state.selectedDay) ?? []));
    const map = new Map<string, HaulingPlan[]>();
    for (const p of [...rows].sort((a, b) =>
        a.planned_date.localeCompare(b.planned_date),
    )) {
        const key = p.planned_date + (p.group_number || p.id);
        const group = map.get(key);
        if (group) group.push(p);
        else map.set(key, [p]);
    }
    return [...map.values()];
});
</script>
<template>
    <section class="space-y-4" aria-label="Kalender pengangkutan">
        <dialog
            ref="confirmMove"
            aria-label="Ubah jadwal"
            class="fixed inset-0 m-auto w-[min(94vw,25rem)] rounded-xl bg-card p-5 text-card-foreground backdrop:bg-black/50"
        >
            <form class="space-y-4" @submit.prevent="sendChange">
                <strong>Ajukan perubahan · {{ moving?.record_number }}</strong>
                <p>
                    Jadwal {{ moving?.planned_date }} tetap berlaku sampai
                    disetujui.
                </p>
                <label class="block"
                    >Tanggal baru<input
                        required
                        type="date"
                        :min="today"
                        v-model="change.requested_date"
                        class="block min-h-11 w-full rounded-md border p-2" /></label
                ><label class="block"
                    >Alasan<textarea
                        required
                        maxlength="500"
                        v-model="change.reason"
                        class="block w-full rounded-md border p-2"
                    />
                </label>
                <p class="text-destructive">
                    {{ Object.values(change.errors)[0] }}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    @click="confirmMove?.close()"
                    >Batal</Button
                >
                <Button
                    :disabled="
                        change.processing ||
                        change.requested_date === moving?.planned_date
                    "
                    >Ajukan perubahan</Button
                >
            </form>
        </dialog>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <button
                v-for="m in metrics"
                :key="m.label"
                type="button"
                class="rounded-xl border bg-card p-3 text-left text-sm hover:border-teal-600"
                :class="{ 'ring-2 ring-teal-600': filter === m.label }"
                :aria-pressed="filter === m.label"
                @click="filter = filter === m.label ? '' : m.label"
            >
                {{ m.label
                }}<span
                    class="mt-1 block text-2xl font-semibold"
                    :class="{
                        'text-rose-600':
                            m.label === 'Terlambat' && m.rows.length,
                    }"
                    >{{ m.rows.length }}
                    <small class="text-xs font-normal text-muted-foreground"
                        >batch</small
                    ></span
                >
                <span class="block text-xs text-muted-foreground">{{
                    m.label === 'Hari ini' ? label(today) : 'Semua periode'
                }}</span>
            </button>
        </div>
        <div class="rounded-xl border bg-card">
            <div class="flex flex-wrap items-center justify-between gap-2 p-3">
                <div class="flex flex-wrap items-center gap-1">
                    <Button
                        variant="ghost"
                        class="size-11"
                        aria-label="Sebelumnya"
                        @click="move(-1)"
                        ><ChevronLeft /></Button
                    ><strong aria-live="polite">{{ monthLabel }}</strong
                    ><Button
                        variant="ghost"
                        class="size-11"
                        aria-label="Berikutnya"
                        @click="move(1)"
                        ><ChevronRight
                    /></Button>
                    <Button
                        variant="outline"
                        class="h-11"
                        @click="select(today)"
                        >Hari ini</Button
                    >
                </div>
                <div class="flex rounded-lg bg-muted p-1">
                    <Button
                        v-for="v in ['Bulan', 'Minggu', 'Agenda']"
                        :aria-pressed="v === state.view && !filter"
                        :key="v"
                        :variant="
                            v === state.view && !filter ? 'default' : 'ghost'
                        "
                        class="h-11"
                        @click="
                            state.view = v;
                            filter = '';
                        "
                        >{{ v }}</Button
                    >
                </div>
            </div>
            <div
                v-if="!filter && state.view !== 'Agenda'"
                class="grid grid-cols-7 text-xs"
            >
                <div
                    v-for="d in [
                        'Sen',
                        'Sel',
                        'Rab',
                        'Kam',
                        'Jum',
                        'Sab',
                        'Min',
                    ]"
                    :key="d"
                    class="bg-muted py-2 text-center font-medium"
                >
                    {{ d }}
                </div>
                <button
                    v-for="day in days"
                    @dragover.prevent
                    @drop.prevent="moving && requestMove(moving, day)"
                    :key="day"
                    :aria-label="
                        label(day) +
                        ' · ' +
                        (byDay.get(day)?.length ?? 0) +
                        ' batch'
                    "
                    :aria-pressed="day === state.selectedDay"
                    class="flex min-h-14 min-w-0 flex-col gap-1 border-t border-r p-1 text-left hover:bg-muted sm:min-h-20 sm:p-2"
                    :class="[
                        day === state.selectedDay
                            ? 'ring-2 ring-teal-600 ring-inset'
                            : '',
                        day.slice(0, 7) !== state.day.slice(0, 7)
                            ? 'bg-muted/50 text-muted-foreground'
                            : '',
                    ]"
                    @click="select(day)"
                >
                    <span
                        class="grid size-6 place-items-center rounded-full font-semibold"
                        :class="{ 'bg-teal-700 text-white': day === today }"
                        >{{ Number(day.slice(-2)) }}</span
                    >
                    <span
                        v-for="[kind, entry] in summary(day)"
                        :key="kind"
                        :title="kind"
                        class="w-full truncate rounded px-1 py-0.5 font-medium"
                        :class="color(entry.plan)"
                        >{{ entry.count }}
                        <span class="hidden sm:inline">
                            {{
                                kind === 'Menunggu persetujuan'
                                    ? 'menunggu'
                                    : kind === 'Melewati jadwal'
                                      ? 'terlambat'
                                      : kind.toLowerCase()
                            }}</span
                        ></span
                    >
                </button>
            </div>
            <div class="space-y-3 border-t p-4">
                <div
                    v-if="canCreate && !filter"
                    class="flex flex-wrap items-end justify-between gap-3 rounded-lg bg-teal-50 p-3 dark:bg-teal-950/50"
                >
                    <label
                        class="flex min-w-0 basis-full flex-col gap-1 text-sm font-semibold sm:flex-1"
                    >
                        Tanggal angkut
                        <input
                            type="date"
                            :value="state.selectedDay || ''"
                            class="h-11 min-w-0 rounded-md border bg-background px-3 sm:max-w-56"
                            @change="
                                select(
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        />
                    </label>
                    <Button
                        type="button"
                        class="min-h-11 w-full bg-teal-700 text-white hover:bg-teal-800 sm:w-auto"
                        :disabled="!state.selectedDay"
                        @click="emit('add', state.selectedDay)"
                    >
                        <Plus />Buat rencana<span v-if="state.selectedDay"
                            >· {{ label(state.selectedDay) }}</span
                        >
                    </Button>
                </div>
                <h3 class="font-semibold" aria-live="polite">
                    {{
                        filter
                            ? filter +
                              (filter === 'Hari ini' ? '' : ' · Semua periode')
                            : state.view === 'Agenda'
                              ? 'Agenda ' + monthLabel
                              : state.selectedDay
                                ? label(state.selectedDay)
                                : 'Pilih tanggal untuk melihat jadwal'
                    }}
                </h3>
                <p
                    v-if="
                        !groups.length &&
                        (filter || state.view === 'Agenda' || state.selectedDay)
                    "
                    class="text-sm text-muted-foreground"
                >
                    Belum ada jadwal.
                </p>
                <article
                    v-for="g in groups"
                    :key="g[0].id"
                    class="rounded-lg border text-sm"
                >
                    <div
                        class="flex flex-wrap justify-between gap-2 rounded-t-lg bg-muted/60 p-3 font-medium"
                    >
                        <span class="min-w-0 wrap-anywhere"
                            >{{ label(g[0].planned_date) }} ·
                            {{ g[0].group_number || g[0].record_number }}</span
                        >{{ totals(g) }}
                        <Button
                            v-if="
                                canCreate && state.view === 'Agenda' && !filter
                            "
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :aria-pressed="
                                state.selectedDay === g[0].planned_date
                            "
                            @click="select(g[0].planned_date)"
                            >{{
                                state.selectedDay === g[0].planned_date
                                    ? 'Terpilih'
                                    : 'Pilih'
                            }}
                            · {{ label(g[0].planned_date) }}</Button
                        >
                    </div>
                    <div
                        v-for="p in g"
                        :draggable="movable(p)"
                        @dragstart="
                            moving = p;
                            $event.dataTransfer?.setData('text/plain', p.id);
                        "
                        @dragend="!confirmMove?.open && (moving = undefined)"
                        :key="p.id"
                        class="flex flex-wrap items-center gap-3 border-t px-3 py-2"
                    >
                        <Button
                            v-if="movable(p)"
                            type="button"
                            class="min-h-11"
                            variant="outline"
                            @click="requestMove(p, p.planned_date)"
                            >Ubah jadwal</Button
                        >
                        <Link
                            class="inline-flex min-h-11 min-w-0 items-center font-medium wrap-anywhere underline"
                            :href="show.url(p.id)"
                            >{{ p.record_number }}</Link
                        ><span
                            class="rounded px-2 py-1 text-xs"
                            :class="color(p)"
                            >{{ status(p) }}</span
                        ><span
                            >{{ p.quantity }} {{ p.unit }}
                            <span v-if="p.status === 'approved'"
                                >· Sisa {{ p.remaining_plan_quantity }}
                                {{ p.unit }}</span
                            ></span
                        >
                        <Button
                            v-if="p.abilities.can_realize"
                            as-child
                            class="ml-auto h-11"
                            ><Link
                                :href="
                                    create.url({
                                        query: {
                                            waste_record: p.waste_record_id,
                                            waste_hauling_plan_id: p.id,
                                        },
                                    })
                                "
                                >Catat realisasi</Link
                            ></Button
                        >
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
