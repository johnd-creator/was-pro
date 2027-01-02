<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { FilePenLine, FileText, Wrench } from 'lucide-vue-next';
import InputError from '@/components/InputError.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import TransactionActions from '@/components/waste-management/TransactionActions.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { formatFabaMaterial, formatFabaMovementType } from '@/lib/faba';
import { displayQuantity } from '@/lib/quantity';
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';

const { hasPermission } = usePermissions();
const props = defineProps<{
    entry: {
        rejection_note?: string | null;
        id: string;
        display_number: string;
        transaction_date: string;
        material_type: string;
        movement_type: string;
        quantity: number;
        unit: string;
        note: string | null;
        source_movement_id: string | null;
        source_reference_reserved: boolean;
    };
    materialOptions: string[];
    movementTypeOptions: string[];
    defaultUnit: string;
    sourceOptions: {
        id: string;
        transaction_date: string;
        material_type: string;
        movement_type: string;
        quantity: number;
        unit: string;
    }[];
}>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Koreksi Stok FABA',
        href: wasteManagementRoutes.faba.adjustments.index.url(),
    },
    {
        title: 'Ubah',
        href: wasteManagementRoutes.faba.adjustments.edit(props.entry.id).url,
    },
];

const form = useForm({
    transaction_date: props.entry.transaction_date,
    material_type: props.entry.material_type,
    movement_type: props.entry.movement_type,
    quantity: String(props.entry.quantity),
    unit: props.entry.unit,
    note: props.entry.note ?? '',
    source_movement_id: props.entry.source_movement_id ?? '',
});

function submit(): void {
    form.put(
        scopedUrl(
            wasteManagementRoutes.faba.adjustments.update(props.entry.id).url,
        ),
    );
}
const { scopedUrl } = useOrganizationContext();
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Ubah Koreksi Stok FABA"
    >
        <Head title="Ubah Koreksi Stok FABA" />
        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="mx-auto max-w-5xl space-y-4">
                <section class="space-y-4">
                    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
                        <div class="space-y-4">
                            <Heading title="Ubah Koreksi Stok FABA" />
                        </div>
                        <div
                            class="wm-surface-panel space-y-3 rounded-[28px] p-5"
                        >
                            <div
                                class="flex items-start gap-3 rounded-[18px] border border-slate-200/80 bg-slate-50/80 px-4 py-3 dark:bg-slate-900/70"
                            >
                                <Wrench
                                    class="mt-0.5 h-4 w-4 text-slate-500 dark:text-slate-400"
                                />
                                <p
                                    class="text-sm leading-6 text-slate-600 dark:text-slate-300"
                                >
                                    Perbarui alasan jika jumlah atau jenis
                                    koreksi berubah.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <div
                    v-if="entry.rejection_note"
                    class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
                >
                    <p class="font-semibold">Alasan penolakan</p>
                    <p class="mt-1 break-words whitespace-pre-wrap">
                        {{ entry.rejection_note }}
                    </p>
                </div>
                <form
                    class="space-y-4 [&_[data-slot=select-trigger]]:min-h-11 [&_[data-slot=select-trigger]]:w-full [&_input]:min-h-11"
                    @submit.prevent="submit"
                >
                    <Card class="rounded-xl border-border bg-card shadow-sm">
                        <CardContent class="space-y-4 px-4 py-0">
                            <div
                                class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_280px]"
                            >
                                <div class="space-y-6">
                                    <div
                                        class="min-w-0 rounded-xl border bg-muted/40 p-3 sm:p-4"
                                    >
                                        <div
                                            class="mb-4 flex items-center gap-3"
                                        >
                                            <div
                                                class="rounded-2xl bg-orange-100 p-3 text-orange-700"
                                            >
                                                <FilePenLine class="h-5 w-5" />
                                            </div>
                                            <div>
                                                <p
                                                    class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    Revisi Identitas
                                                </p>
                                                <p
                                                    class="text-sm text-slate-500 dark:text-slate-400"
                                                >
                                                    Perbarui tanggal, material,
                                                    dan jenis koreksi.
                                                </p>
                                            </div>
                                        </div>
                                        <div class="grid gap-6">
                                            <div class="grid gap-2">
                                                <Label for="transaction_date"
                                                    >Tanggal transaksi</Label
                                                >
                                                <Input
                                                    id="transaction_date"
                                                    v-model="
                                                        form.transaction_date
                                                    "
                                                    type="date"
                                                    class="bg-white dark:bg-slate-950"
                                                />
                                                <InputError
                                                    :message="
                                                        form.errors
                                                            .transaction_date
                                                    "
                                                />
                                            </div>
                                            <div
                                                class="grid gap-4 md:grid-cols-2"
                                            >
                                                <div class="grid gap-2">
                                                    <Label>Material</Label>
                                                    <Select
                                                        v-model="
                                                            form.material_type
                                                        "
                                                    >
                                                        <SelectTrigger
                                                            class="bg-white dark:bg-slate-950"
                                                            ><SelectValue
                                                        /></SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                v-for="item in materialOptions"
                                                                :key="item"
                                                                :value="item"
                                                                >{{
                                                                    formatFabaMaterial(
                                                                        item,
                                                                    )
                                                                }}</SelectItem
                                                            >
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        :message="
                                                            form.errors
                                                                .material_type
                                                        "
                                                    />
                                                </div>
                                                <div class="grid gap-2">
                                                    <Label>Jenis koreksi</Label>
                                                    <Select
                                                        v-model="
                                                            form.movement_type
                                                        "
                                                    >
                                                        <SelectTrigger
                                                            class="bg-white dark:bg-slate-950"
                                                            ><SelectValue
                                                        /></SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                v-for="item in movementTypeOptions"
                                                                :key="item"
                                                                :value="item"
                                                                >{{
                                                                    formatFabaMovementType(
                                                                        item,
                                                                    )
                                                                }}</SelectItem
                                                            >
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        :message="
                                                            form.errors
                                                                .movement_type
                                                        "
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        class="min-w-0 rounded-xl border bg-muted/40 p-3 sm:p-4"
                                    >
                                        <div
                                            class="mb-4 flex items-center gap-3"
                                        >
                                            <div
                                                class="wm-hero-icon wm-hero-icon-neutral"
                                            >
                                                <FileText class="h-5 w-5" />
                                            </div>
                                            <div>
                                                <p
                                                    class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    Volume dan Alasan
                                                </p>
                                                <p
                                                    class="text-sm text-slate-500 dark:text-slate-400"
                                                >
                                                    Sesuaikan jumlah dan alasan
                                                    koreksi.
                                                </p>
                                            </div>
                                        </div>
                                        <div class="grid gap-6">
                                            <div
                                                class="grid gap-4 md:grid-cols-2"
                                            >
                                                <div class="grid gap-2">
                                                    <Label for="quantity"
                                                        >Jumlah</Label
                                                    >
                                                    <Input
                                                        id="quantity"
                                                        v-model="form.quantity"
                                                        type="number"
                                                        step="0.01"
                                                        class="bg-white dark:bg-slate-950"
                                                    />
                                                    <InputError
                                                        :message="
                                                            form.errors.quantity
                                                        "
                                                    />
                                                </div>
                                                <div class="grid gap-2">
                                                    <Label for="unit"
                                                        >Satuan</Label
                                                    >
                                                    <Input
                                                        id="unit"
                                                        v-model="form.unit"
                                                        readonly
                                                        class="bg-white dark:bg-slate-950"
                                                    />
                                                </div>
                                            </div>
                                            <div class="grid gap-2">
                                                <Label for="source_movement_id"
                                                    >Transaksi asal
                                                    (opsional)</Label
                                                >
                                                <select
                                                    id="source_movement_id"
                                                    v-model="
                                                        form.source_movement_id
                                                    "
                                                    class="h-11 rounded-md border bg-background px-3"
                                                    :disabled="
                                                        entry.source_reference_reserved
                                                    "
                                                >
                                                    <option value="">
                                                        Tanpa tautan transaksi
                                                        asal
                                                    </option>
                                                    <option
                                                        v-for="source in sourceOptions.filter(
                                                            (item) =>
                                                                item.material_type ===
                                                                    form.material_type &&
                                                                item.id !==
                                                                    entry.id,
                                                        )"
                                                        :key="source.id"
                                                        :value="source.id"
                                                    >
                                                        {{
                                                            source.transaction_date.slice(
                                                                0,
                                                                10,
                                                            )
                                                        }}
                                                        ·
                                                        {{
                                                            formatFabaMovementType(
                                                                source.movement_type,
                                                            )
                                                        }}
                                                        ·
                                                        {{
                                                            displayQuantity(
                                                                source.quantity,
                                                            )
                                                        }}
                                                        {{ source.unit }} ·
                                                        {{ source.id }}
                                                    </option>
                                                </select>
                                                <p
                                                    class="text-sm text-muted-foreground"
                                                >
                                                    Koreksi tidak otomatis.
                                                    <InfoHint
                                                        label="bukti transaksi asal"
                                                        >Tautan ini menyimpan
                                                        bukti transaksi asal,
                                                        bukan menghitung
                                                        pembalikan
                                                        otomatis.</InfoHint
                                                    >
                                                </p>
                                                <InputError
                                                    :message="
                                                        form.errors
                                                            .source_movement_id
                                                    "
                                                />
                                            </div>
                                            <div class="grid gap-2">
                                                <Label for="note"
                                                    >Alasan koreksi</Label
                                                >
                                                <Textarea
                                                    id="note"
                                                    v-model="form.note"
                                                    class="min-h-28 bg-white dark:bg-slate-950"
                                                />
                                                <InputError
                                                    :message="form.errors.note"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="space-y-4">
                                    <div
                                        class="rounded-[22px] border border-slate-200/80 bg-white/90 p-5 shadow-sm shadow-slate-100/60 dark:bg-slate-950/85"
                                    >
                                        <p
                                            class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                        >
                                            Pratinjau perubahan
                                        </p>
                                        <div class="mt-4 space-y-3">
                                            <div
                                                class="rounded-[18px] border border-slate-200/80 bg-slate-50/80 px-4 py-3 dark:bg-slate-900/70"
                                            >
                                                <p
                                                    class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                                >
                                                    Material
                                                </p>
                                                <p
                                                    class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    {{
                                                        formatFabaMaterial(
                                                            form.material_type,
                                                        )
                                                    }}
                                                </p>
                                            </div>
                                            <div
                                                class="rounded-[18px] border border-slate-200/80 bg-slate-50/80 px-4 py-3 dark:bg-slate-900/70"
                                            >
                                                <p
                                                    class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                                >
                                                    Jumlah
                                                </p>
                                                <p
                                                    class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    {{ form.quantity }}
                                                    {{ form.unit }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    <TransactionActions
                                        submitting
                                        label="Ajukan perubahan"
                                        :processing="form.processing"
                                        :errors="form.errors"
                                        :cancel-href="
                                            hasPermission(
                                                'faba_adjustments.view',
                                            )
                                                ? wasteManagementRoutes.faba.adjustments.show(
                                                      entry.id,
                                                  ).url
                                                : undefined
                                        "
                                    />
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </form>
            </div>
        </div>
    </WasteManagementLayout>
</template>
