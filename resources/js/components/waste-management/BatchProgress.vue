<script setup lang="ts">
import { computed } from 'vue';
import { batchState } from '@/lib/batch-journey';
import BatchJourney from './BatchJourney.vue';
interface Props {
    compact?: boolean;
    record: {
        quantity: number;
        unit: string;
        status: string;
        approved_hauled_quantity: number;
        pending_actual_quantity?: number;
        plan_reserved_quantity?: number;
        has_simulated_hauling?: boolean;
        expiry_date?: string | null;
    };
}
const props = defineProps<Props>();
const cents = (value = 0) => Math.round(Number(value) * 100);
const state = computed(() => batchState(props.record));
const total = computed(() => cents(props.record.quantity));
const approved = computed(() => cents(props.record.approved_hauled_quantity));
const split = computed(() => {
    const pending = cents(props.record.pending_actual_quantity),
        plan = cents(props.record.plan_reserved_quantity);
    return [
        {
            label: 'Diangkut dan disetujui',
            value: approved.value,
            color: 'bg-teal-600',
        },
        {
            label: 'Menunggu persetujuan angkut',
            value: pending,
            color: 'bg-amber-500',
        },
        { label: 'Sisa rencana', value: plan, color: 'bg-sky-500' },
        {
            label: 'Belum dialokasikan',
            value: total.value - approved.value - pending - plan,
            color: 'bg-slate-300',
        },
    ];
});
const invalid = computed(
    () =>
        state.value.stage === 'invalid' ||
        total.value <= 0 ||
        split.value.some((i) => !Number.isFinite(i.value) || i.value < 0),
);
const percent = computed(
    () => Math.floor((1000 * approved.value) / total.value) / 10,
);
const format = (n: number) => n.toLocaleString('id-ID');
</script>
<template>
    <section
        :class="
            compact
                ? 'mt-1.5 min-w-32 font-sans text-xs'
                : 'mx-4 my-4 rounded-xl border bg-card p-5 text-sm'
        "
    >
        <h2 v-if="!compact" class="mb-3 text-base font-semibold">
            Progres pengangkutan · {{ record.quantity }} {{ record.unit }}
        </h2>
        <p v-if="record.status !== 'approved'" class="text-muted-foreground">
            {{
                record.status === 'draft'
                    ? 'Draf'
                    : record.status === 'rejected'
                      ? 'Perlu revisi'
                      : 'Menunggu persetujuan catatan'
            }}
        </p>
        <p v-else-if="invalid" class="text-amber-700 dark:text-amber-300">
            Periksa alokasi volume
        </p>
        <div
            v-else
            class="flex items-center gap-4"
            :class="{ 'flex-wrap sm:flex-nowrap': !compact }"
        >
            <div
                v-if="!compact"
                class="relative grid size-32 shrink-0 place-items-center"
            >
                <svg
                    class="absolute size-full -rotate-90"
                    viewBox="0 0 100 100"
                    fill="none"
                    stroke-width="9"
                >
                    <circle cx="50" cy="50" r="44" class="stroke-muted" />
                    <circle
                        cx="50"
                        cy="50"
                        r="44"
                        pathLength="100"
                        :stroke-dasharray="percent + ' 100'"
                        class="stroke-teal-600"
                    />
                </svg>
                <div class="text-center">
                    <strong class="block text-2xl"
                        >{{ format(percent) }}%</strong
                    >diangkut
                </div>
            </div>
            <div class="flex-1">
                <div v-if="compact" class="mb-1 flex justify-between gap-2">
                    <b>{{ format(percent) }}%</b> {{ format(approved / 100) }} /
                    {{ format(total / 100) }} {{ record.unit }}
                </div>
                <div
                    role="progressbar"
                    aria-label="Volume diangkut dan disetujui"
                    :aria-valuenow="percent"
                    class="flex overflow-hidden rounded-full bg-muted"
                    :class="compact ? 'h-1.5' : 'h-3'"
                >
                    <span
                        v-for="item in compact ? split.slice(0, 1) : split"
                        :key="item.label"
                        :class="item.color"
                        :style="{ width: (item.value * 100) / total + '%' }"
                    ></span>
                </div>
                <div v-if="!compact" class="mt-4 grid gap-3 md:grid-cols-2">
                    <div
                        v-for="item in split"
                        :key="item.label"
                        class="flex items-center gap-2"
                    >
                        <span
                            class="size-2.5 shrink-0 rounded-full"
                            :class="item.color"
                        ></span
                        >{{ item.label
                        }}<b class="ml-auto whitespace-nowrap tabular-nums"
                            >{{ format(item.value / 100) }} {{ record.unit }}</b
                        >
                    </div>
                </div>
                <p
                    v-if="!compact"
                    class="mt-4 border-t pt-3 text-muted-foreground"
                >
                    {{
                        percent === 100
                            ? 'Pengangkutan selesai'
                            : 'Saldo tercatat ' +
                              format((total - approved) / 100) +
                              ' ' +
                              record.unit
                    }}<span v-if="percent < 100 && record.expiry_date">
                        · Batas simpan
                        {{
                            new Date(record.expiry_date).toLocaleDateString(
                                'id-ID',
                            )
                        }}</span
                    >
                </p>
                <p
                    v-if="!compact && percent < 100"
                    class="mt-1 font-semibold text-teal-800 dark:text-teal-300"
                >
                    Bisa direncanakan {{ format(state.free) }} {{ record.unit }}
                </p>
            </div>
        </div>
        <BatchJourney
            v-if="!compact && state.stage !== 'invalid'"
            :record="record"
        />
        <span
            v-if="record.has_simulated_hauling"
            class="text-amber-700 dark:text-amber-300"
            >Termasuk simulasi</span
        >
    </section>
</template>
