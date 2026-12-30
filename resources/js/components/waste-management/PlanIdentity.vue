<script setup lang="ts">
import { displayDay } from '@/lib/date';
interface Props {
    plan: {
        id: string;
        record_number?: string | null;
        source?: string | null;
        waste_type?: string | null;
        group_number?: string | null;
        date?: string;
        planned_date?: string;
        unit: string;
        quantity?: number;
        balance?: number;
        remaining_plan_quantity?: number;
        pending?: number;
        approved?: number;
        pending_actual_quantity?: number;
        approved_actual_quantity?: number;
        status?: string;
    };
}
const props = defineProps<Props>();
function amount(value = 0) {
    return (
        value.toLocaleString('id-ID', { maximumFractionDigits: 3 }) +
        ' ' +
        props.plan.unit
    );
}
</script>
<template>
    <span class="grid gap-1 text-sm font-normal wrap-anywhere">
        <strong
            >{{ plan.record_number || 'Jadwal angkut' }} ·
            {{ plan.waste_type || 'Jenis belum tercatat' }}</strong
        >
        <span
            >{{ plan.source || 'Sumber tidak tersedia' }} ·
            {{ displayDay(plan.date ?? plan.planned_date) }}</span
        >
        <span class="text-xs text-muted-foreground"
            >{{ plan.group_number }} #{{ plan.id.slice(-12) }}
            <template v-if="plan.quantity != null"
                >· Rencana {{ amount(plan.quantity) }}</template
            ></span
        >
        <template v-if="!plan.status || plan.status === 'approved'">
            <span
                ><b
                    >Sisa
                    {{
                        amount(plan.balance ?? plan.remaining_plan_quantity)
                    }}</b
                >
                · Disetujui
                {{
                    amount(plan.approved ?? plan.approved_actual_quantity)
                }}</span
            >
            <span v-if="plan.pending || plan.pending_actual_quantity"
                >Menunggu pemeriksaan
                {{ amount(plan.pending ?? plan.pending_actual_quantity) }}</span
            >
        </template>
    </span>
</template>
