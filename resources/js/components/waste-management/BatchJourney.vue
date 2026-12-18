<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    ClipboardList,
    Send,
    ClipboardCheck,
    CalendarDays,
    Truck,
    Flag,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { activityTime, eventTitle } from '@/lib/activity';
import type { Activity } from '@/lib/activity';
import { batchState } from '@/lib/batch-journey';
import type { Batch } from '@/lib/batch-journey';
const props = defineProps<{ record: Batch }>();
const page = usePage();
const state = computed(() => batchState(props.record));
const selected = ref<number | null>(null);
const steps = computed(() => {
    const r = props.record,
        draft = r.status === 'draft',
        rejected = r.status === 'rejected',
        approved = r.status === 'approved',
        planned = Number(r.plan_reserved_quantity) > 0,
        hauled =
            Number(r.approved_hauled_quantity) > 0 ||
            Number(r.pending_actual_quantity) > 0;
    const done = state.value.complete;
    return [
        {
            title: 'Pencatatan',
            icon: ClipboardList,
            status: draft ? 'Draf' : 'Tersimpan',
            ok: true,
            hint: 'Periksa jenis limbah, jumlah, satuan dan sumber sebelum mengajukan.',
            module: 'waste_records',
        },
        {
            title: 'Pengajuan',
            icon: Send,
            status: draft ? 'Belum diajukan' : 'Diajukan',
            ok: !draft,
            hint: draft
                ? 'Lengkapi catatan lalu ajukan untuk ditinjau.'
                : 'Catatan sudah diajukan kepada peninjau.',
            module: 'waste_records',
        },
        {
            title: 'Tinjauan',
            icon: ClipboardCheck,
            status: approved
                ? 'Disetujui'
                : rejected
                  ? 'Perlu revisi'
                  : draft
                    ? 'Belum diajukan'
                    : 'Menunggu',
            ok: approved,
            hint: rejected
                ? 'Periksa alasan penolakan, perbaiki catatan, lalu ajukan ulang.'
                : approved
                  ? 'Jumlah catatan sudah masuk saldo B3.'
                  : 'Persetujuan catatan diperlukan sebelum pengangkutan.',
            module: 'waste_records',
        },
        {
            title: 'Rencana',
            icon: CalendarDays,
            status: planned
                ? 'Ada alokasi'
                : approved
                  ? 'Tanpa alokasi aktif'
                  : 'Belum tersedia',
            ok: planned,
            hint: planned
                ? 'Ada alokasi dalam rencana. Periksa persetujuan dan tanggal sebelum mencatat pengangkutan.'
                : 'Rencana menyisihkan jumlah yang bisa dialokasikan. Saldo tetap sampai realisasi disetujui.',
            module: 'waste_hauling_plans',
        },
        {
            title: 'Realisasi',
            icon: Truck,
            status: done
                ? 'Disetujui'
                : Number(r.pending_actual_quantity) > 0
                  ? 'Menunggu'
                  : hauled
                    ? 'Sebagian'
                    : 'Belum ada',
            ok: done,
            hint: 'Setelah limbah keluar, catat setiap perjalanan dan ajukan realisasinya. Hanya realisasi disetujui yang mengurangi saldo.',
            module: 'waste_haulings',
        },
        {
            title: 'Penyelesaian',
            icon: Flag,
            status: done ? 'Selesai' : 'Belum selesai',
            ok: done,
            hint: done
                ? 'Seluruh jumlah telah diangkut dan disetujui.'
                : 'Pengangkutan selesai saat saldo tercatat nol setelah seluruh realisasi disetujui.',
            module: 'waste_haulings',
        },
    ];
});
const current = computed(
    () =>
        ({
            draft: 1,
            rejected: 2,
            review: 2,
            ready: 3,
            planned: 3,
            pending: 4,
            partial: 4,
            complete: 5,
            invalid: 0,
        })[state.value.stage] ?? 0,
);
const active = computed(() => selected.value ?? current.value);
const history = computed(() => {
    const rows =
        (page.props.activity as
            | (Activity & { module: string })[]
            | undefined) ?? [];
    return rows
        .filter((e) => {
            if (e.module !== steps.value[active.value].module) return false;
            const status = e.after?.status;
            switch (active.value) {
                case 0:
                    return e.action === 'create' || status === 'draft';
                case 1:
                    return status === 'pending_review';
                case 2:
                    return status === 'approved' || status === 'rejected';
                case 5:
                    return state.value.complete && status === 'approved';
                default:
                    return true;
            }
        })
        .slice(0, active.value === 5 ? 1 : 3);
});
</script>
<template>
    <div class="mt-4 border-t pt-4">
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            <button
                v-for="(step, i) in steps"
                :key="step.title"
                type="button"
                :aria-pressed="active === i"
                :aria-current="i === current ? 'step' : undefined"
                @click="selected = i"
                class="flex min-h-24 flex-col items-start rounded-xl border p-3 text-left text-xs focus-visible:ring-2"
                :class="
                    active === i
                        ? 'border-teal-700 bg-teal-50 dark:bg-teal-950'
                        : step.ok
                          ? 'bg-muted/50'
                          : 'bg-background'
                "
            >
                <component
                    :is="step.icon"
                    class="mb-2 size-5"
                    :class="
                        step.ok
                            ? 'text-teal-700 dark:text-teal-300'
                            : 'text-muted-foreground'
                    "
                />
                <strong>{{ step.title }}</strong
                ><span
                    class="mt-1"
                    :class="
                        i === current && !step.ok
                            ? 'text-amber-900 dark:text-amber-300'
                            : 'text-muted-foreground'
                    "
                    >{{ step.status }}</span
                >
            </button>
        </div>
        <div aria-live="polite" class="mt-3 text-sm">
            <p>
                <strong>{{ steps[active].title }}. </strong
                >{{ steps[active].hint }}
            </p>
            <ul
                v-if="history.length"
                class="mt-2 space-y-1 text-xs text-muted-foreground"
            >
                <li v-for="e in history" :key="e.id">
                    <strong>{{ eventTitle(e) }}</strong> ·
                    {{ e.actor_name || 'Pelaksana tidak tercatat' }} ·
                    {{ activityTime(e.occurred_at) }}
                    <span v-if="e.after?.quantity">
                        · {{ Number(e.after.quantity).toLocaleString('id-ID') }}
                        {{ e.after.unit }}</span
                    >
                </li>
            </ul>
            <div class="mt-2 flex flex-wrap gap-x-4">
                <a
                    v-if="history.length"
                    href="#riwayat-batch"
                    class="inline-flex min-h-11 items-center underline"
                    >Buka riwayat dan bukti</a
                ><button
                    v-if="active !== current"
                    type="button"
                    class="min-h-11 underline"
                    @click="selected = null"
                >
                    Kembali ke tahap aktif
                </button>
            </div>
        </div>
    </div>
</template>
