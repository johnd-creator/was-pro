<script setup lang="ts">
import { computed, ref } from 'vue';
import { project } from '@/lib/operations';
const props = defineProps<{
    name: string;
    unit: string;
    balance: number;
    rate?: number | null;
    capacity?: number;
    showForecast?: boolean;
}>();
const limit = ref<number>();
const forecast = computed(() =>
    props.rate == null
        ? null
        : project(
              props.balance,
              props.rate,
              props.capacity || Number(limit.value),
          ),
);
const fmt = (n: number) =>
    n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
</script>
<template>
    <article class="space-y-3 rounded-xl border bg-card p-4 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <strong>{{ name }} · {{ fmt(balance) }} {{ unit }}</strong
            ><span v-if="rate != null" class="text-xs"
                >Neto {{ fmt(rate) }} {{ unit }}/hari</span
            >
        </div>
        <p v-if="rate == null" class="text-muted-foreground">
            Proyeksi memerlukan minimal 7 hari transaksi dalam 30 hari terakhir.
        </p>
        <template v-else>
            <label v-if="!capacity" class="flex flex-wrap items-center gap-2"
                >Simulasi kapasitas ({{ unit }})<input
                    v-model.number="limit"
                    type="number"
                    min="0"
                    step="any"
                    class="h-11 w-36 rounded-md border bg-background px-3"
                    placeholder="Kapasitas TPS"
            /></label>
            <div class="grid grid-cols-3 gap-2">
                <div
                    v-for="days in [7, 30, 90]"
                    :key="days"
                    class="rounded-lg bg-muted p-3"
                >
                    <p class="text-xs">{{ days }} hari</p>
                    <strong class="wrap-anywhere"
                        >{{ fmt(Math.max(0, balance + rate * days)) }}
                        {{ unit }}</strong
                    >
                </div>
            </div>
            <div
                v-if="forecast && (showForecast !== false || !capacity)"
                class="rounded-lg p-3"
                :class="
                    forecast.days != null && forecast.days <= 30
                        ? 'bg-amber-100 text-amber-950'
                        : 'bg-teal-50 text-teal-950'
                "
            >
                {{
                    forecast.days === null
                        ? 'Saldo stabil atau menurun'
                        : forecast.days === 0
                          ? 'Kapasitas tercapai'
                          : 'Perkiraan penuh dalam ' + forecast.days + ' hari'
                }}<span v-if="forecast.extra > 0">
                    · Tambahan
                    {{ unit === 'ton' ? 'pemanfaatan' : 'pengangkutan' }}
                    sekitar {{ fmt(forecast.extra) }} {{ unit }}/hari untuk
                    menjaga saldo 30 hari ke depan.</span
                >
            </div>
        </template>
    </article>
</template>
