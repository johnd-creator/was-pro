<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarClock, FileText, ShieldCheck, Wrench } from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ActivityTimeline from '@/components/waste-management/ActivityTimeline.vue';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import FabaTransactionDecision from '@/components/waste-management/FabaTransactionDecision.vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import {
    formatFabaDate,
    formatFabaMaterial,
    formatFabaMovementType,
    formatFabaStatus,
} from '@/lib/faba';
import { displayQuantity } from '@/lib/quantity';
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    entry: {
        id: string;
        display_number: string;
        transaction_date: string;
        material_type: string;
        movement_type: string;
        quantity: number;
        unit: string;
        note: string | null;
        source_movement_id: string | null;
        source_captured_at: string | null;
        source_snapshot: {
            id: string;
            transaction_date: string;
            material_type: string;
            movement_type: string;
            quantity: number;
            unit: string;
            document_number: string | null;
        } | null;
        source_current: { quantity: number; unit: string } | null;
        period_label: string;
        approval_status: string;
        effective_status?: string;
        locked?: boolean;
        duplicate_warning?: {
            message: string;
        } | null;
        rejection_note?: string | null;
        can_edit?: boolean;
        can_approve?: boolean;
        can_reject?: boolean;
    };
}>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Koreksi Stok FABA',
        href: wasteManagementRoutes.faba.adjustments.index.url(),
    },
    {
        title: props.entry.display_number,
        href: wasteManagementRoutes.faba.adjustments.show(props.entry.id).url,
    },
];
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Detail Koreksi Stok FABA"
    >
        <Head title="Detail Koreksi Stok FABA" />
        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="mx-auto max-w-5xl space-y-4">
                <section class="space-y-4">
                    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
                        <div class="space-y-4">
                            <Heading :title="entry.display_number" />
                            <div class="flex flex-wrap gap-3">
                                <Badge
                                    variant="secondary"
                                    class="rounded-full border bg-muted text-foreground"
                                    >{{
                                        formatFabaStatus(
                                            entry.effective_status ??
                                                entry.approval_status,
                                        )
                                    }}</Badge
                                >
                                <Badge
                                    v-if="entry.locked"
                                    variant="secondary"
                                    class="rounded-full border border-amber-200/80 bg-amber-50/90 text-amber-800 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-200"
                                >
                                    Periode terkunci
                                </Badge>
                                <div
                                    class="wm-chip px-3 py-1.5 text-xs font-medium"
                                >
                                    {{ entry.period_label }}
                                </div>
                            </div>
                        </div>
                        <div class="grid gap-3">
                            <div
                                class="rounded-[22px] border border-orange-200/80 bg-orange-50/90 px-4 py-4 shadow-sm shadow-orange-100/60"
                            >
                                <p
                                    class="text-[11px] font-semibold tracking-[0.14em] text-orange-700 uppercase dark:text-orange-300"
                                >
                                    Jumlah
                                </p>
                                <p
                                    class="mt-2 text-base font-semibold text-slate-950 dark:text-slate-100"
                                >
                                    {{
                                        displayQuantity(
                                            entry.quantity,
                                            entry.unit,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
                <Card v-if="entry.source_movement_id">
                    <CardHeader
                        ><CardTitle>Bukti transaksi asal</CardTitle></CardHeader
                    >
                    <CardContent class="space-y-2">
                        <p>ID: {{ entry.source_movement_id }}</p>
                        <template v-if="entry.source_snapshot">
                            <p>
                                Bukti saat ditautkan ({{
                                    entry.source_captured_at
                                }}):
                                {{ entry.source_snapshot.transaction_date }} ·
                                {{
                                    formatFabaMovementType(
                                        entry.source_snapshot.movement_type,
                                    )
                                }}
                                ·
                                {{
                                    displayQuantity(
                                        entry.source_snapshot.quantity,
                                    )
                                }}
                                {{ entry.source_snapshot.unit }}
                            </p>
                            <p v-if="entry.source_snapshot.document_number">
                                Dokumen:
                                {{ entry.source_snapshot.document_number }}
                            </p>
                        </template>
                        <p v-else>Bukti historis tautan belum tersedia.</p>
                        <p v-if="entry.source_current">
                            Nilai sumber saat ini:
                            {{ displayQuantity(entry.source_current.quantity) }}
                            {{ entry.source_current.unit }}
                        </p>
                        <p v-else>Transaksi asal tidak tersedia.</p>
                        <p>
                            Transaksi asal tetap tercatat.
                            <InfoHint label="dampak tautan"
                                >Tautan tidak mengubah perhitungan stok atau
                                membalik transaksi asal secara
                                otomatis.</InfoHint
                            >
                        </p>
                    </CardContent>
                </Card>

                <Card
                    v-if="entry.duplicate_warning"
                    class="rounded-[28px] border-amber-200/80 bg-amber-50/90 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)]"
                >
                    <CardContent class="p-5 text-sm leading-6 text-amber-950">
                        {{ entry.duplicate_warning.message }}
                    </CardContent>
                </Card>

                <Card class="rounded-xl border-border bg-card shadow-sm">
                    <CardHeader
                        ><CardTitle>Informasi Utama</CardTitle></CardHeader
                    >
                    <CardContent class="grid gap-4 lg:grid-cols-2">
                        <div class="wm-surface-subtle rounded-[20px] p-4">
                            <div class="flex items-center gap-3">
                                <CalendarClock
                                    class="h-4 w-4 text-slate-500 dark:text-slate-400"
                                />
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Tanggal
                                    </p>
                                    <p
                                        class="mt-1 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            formatFabaDate(
                                                entry.transaction_date,
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="wm-surface-subtle rounded-[20px] p-4">
                            <div class="flex items-center gap-3">
                                <Wrench
                                    class="h-4 w-4 text-slate-500 dark:text-slate-400"
                                />
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Tipe
                                    </p>
                                    <p
                                        class="mt-1 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            formatFabaMovementType(
                                                entry.movement_type,
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="wm-surface-subtle rounded-[20px] p-4">
                            <p
                                class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Material
                            </p>
                            <p
                                class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                            >
                                {{ formatFabaMaterial(entry.material_type) }}
                            </p>
                        </div>
                        <div class="wm-surface-subtle rounded-[20px] p-4">
                            <div class="flex items-center gap-3">
                                <ShieldCheck
                                    class="h-4 w-4 text-slate-500 dark:text-slate-400"
                                />
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Status
                                    </p>
                                    <p
                                        class="mt-1 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            formatFabaStatus(
                                                entry.approval_status,
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                        <div class="wm-surface-subtle rounded-[20px] p-4">
                            <p
                                class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Jumlah
                            </p>
                            <p
                                class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                            >
                                {{
                                    displayQuantity(entry.quantity, entry.unit)
                                }}
                            </p>
                        </div>
                        <div class="wm-surface-subtle rounded-[20px] p-4">
                            <p
                                class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Periode
                            </p>
                            <p
                                class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                            >
                                {{ entry.period_label }}
                            </p>
                        </div>
                        <div
                            class="wm-surface-subtle rounded-[20px] p-4 lg:col-span-2"
                        >
                            <div class="flex items-start gap-3">
                                <FileText
                                    class="mt-0.5 h-4 w-4 text-slate-500 dark:text-slate-400"
                                />
                                <div>
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Alasan koreksi
                                    </p>
                                    <p
                                        class="mt-1 text-sm leading-6 text-slate-700 dark:text-slate-200"
                                    >
                                        {{ entry.note || '-' }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <FabaTransactionDecision
                    :key="entry.id"
                    :entry="entry"
                    :edit-href="
                        wasteManagementRoutes.faba.adjustments.edit(entry.id)
                            .url
                    "
                />
            </div>
        </div>
        <ActivityTimeline
    /></WasteManagementLayout>
</template>
