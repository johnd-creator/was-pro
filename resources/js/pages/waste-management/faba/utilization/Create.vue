<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Building2, CalendarClock, FileText } from 'lucide-vue-next';
import { ref, watch } from 'vue';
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
import VendorLicenseNotice from '@/components/VendorLicenseNotice.vue';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import GeoCapture from '@/components/waste-management/GeoCapture.vue';
import TransactionActions from '@/components/waste-management/TransactionActions.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { formatLocalDate } from '@/lib/date';
import { formatFabaMaterial, formatFabaMovementType } from '@/lib/faba';
import type { GeoInput } from '@/lib/geo';
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';
import type {
    FabaInternalDestination,
    FabaPurpose,
    FabaVendor,
} from '@/types/faba';

const { hasPermission } = usePermissions();
const props = defineProps<{
    vendors: FabaVendor[];
    internalDestinations: FabaInternalDestination[];
    purposes: FabaPurpose[];
    materialOptions: string[];
    movementTypeOptions: string[];
    initialMovementType: string;
    defaultUnit: string;
    requirements: Record<
        string,
        {
            requiresVendor: boolean;
            requiresDocument: boolean;
            requiresInternalDestination: boolean;
        }
    >;
}>();

const NO_VENDOR = '__none__';
const NO_INTERNAL_DESTINATION = '__none__';
const NO_PURPOSE = '__none__';

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Pemanfaatan FABA',
        href: wasteManagementRoutes.faba.utilization.index.url(),
    },
    {
        title: 'Tambah',
        href: wasteManagementRoutes.faba.utilization.create.url(),
    },
];

const form = useForm({
    geotag: null as GeoInput | null,
    transaction_date: formatLocalDate(),
    material_type: '',
    movement_type: props.initialMovementType,
    vendor_id: NO_VENDOR,
    internal_destination_id: NO_INTERNAL_DESTINATION,
    purpose_id: NO_PURPOSE,
    quantity: '',
    unit: props.defaultUnit,
    document_number: '',
    document_date: '',
    attachment: null as File | null,
    note: '',
});

const geoBlocked = ref(false);

function submit(): void {
    if (geoBlocked.value || form.processing) return;
    form.transform((data) => ({
        ...data,
        vendor_id:
            data.movement_type === 'utilization_internal' ||
            data.vendor_id === NO_VENDOR
                ? null
                : data.vendor_id,
        internal_destination_id:
            data.movement_type === 'utilization_external' ||
            data.internal_destination_id === NO_INTERNAL_DESTINATION
                ? null
                : data.internal_destination_id,
        purpose_id: data.purpose_id === NO_PURPOSE ? null : data.purpose_id,
    })).post(scopedUrl(wasteManagementRoutes.faba.utilization.store.url()));
}

function updateAttachment(event: Event): void {
    const target = event.target as HTMLInputElement;
    form.attachment = target.files?.[0] ?? null;
}

watch(
    () => form.movement_type,
    (value) => {
        if (value === 'utilization_internal') {
            form.vendor_id = NO_VENDOR;
            form.document_number = '';
            form.document_date = '';
        } else if (value === 'utilization_external') {
            form.internal_destination_id = NO_INTERNAL_DESTINATION;
        }
    },
);
const { scopedUrl } = useOrganizationContext();
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Tambah Pemanfaatan FABA"
    >
        <Head title="Tambah Pemanfaatan FABA" />

        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="mx-auto max-w-5xl space-y-4">
                <section class="space-y-4">
                    <div class="space-y-4">
                        <div class="space-y-4">
                            <Heading title="Tambah Pemanfaatan FABA" />

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div
                                    class="wm-hero-stat-card wm-hero-stat-neutral"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Tanggal
                                    </p>
                                    <p
                                        class="mt-2 text-base font-semibold text-slate-950 dark:text-slate-100"
                                    >
                                        {{ form.transaction_date }}
                                    </p>
                                </div>
                                <div
                                    class="wm-hero-stat-card wm-hero-stat-emerald"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-emerald-700 uppercase dark:text-emerald-300"
                                    >
                                        Material
                                    </p>
                                    <p
                                        class="mt-2 text-base font-semibold text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            formatFabaMaterial(
                                                form.material_type,
                                            ) || 'Belum dipilih'
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="wm-hero-stat-card wm-hero-stat-amber"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-amber-700 uppercase dark:text-amber-300"
                                    >
                                        Tipe
                                    </p>
                                    <p
                                        class="mt-2 text-base font-semibold text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            formatFabaMovementType(
                                                form.movement_type,
                                            ) || 'Belum dipilih'
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <form
                    class="space-y-4 [&_[data-slot=select-trigger]]:min-h-11 [&_[data-slot=select-trigger]]:w-full [&_input]:min-h-11"
                    @submit.prevent="submit"
                >
                    <GeoCapture
                        v-model="form.geotag"
                        @blocked="geoBlocked = $event"
                        :errors="form.errors"
                        event="utilization"
                    />
                    <Card
                        class="@container/faba rounded-xl border-border bg-card shadow-sm"
                    >
                        <CardContent class="space-y-4 px-4 py-0">
                            <div
                                class="grid gap-6 @4xl/faba:grid-cols-[minmax(0,1fr)_300px]"
                            >
                                <div class="space-y-6">
                                    <div
                                        class="min-w-0 rounded-xl border bg-muted/40 p-3 sm:p-4"
                                    >
                                        <div
                                            class="mb-4 flex items-center gap-3"
                                        >
                                            <div
                                                class="rounded-2xl bg-emerald-100 p-3 text-emerald-700"
                                            >
                                                <CalendarClock
                                                    class="h-5 w-5"
                                                />
                                            </div>
                                            <div>
                                                <p
                                                    class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    Identitas Transaksi
                                                </p>
                                                <p
                                                    class="text-sm text-slate-500 dark:text-slate-400"
                                                >
                                                    Atur tanggal, material, dan
                                                    jenis pemanfaatan.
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
                                                class="grid gap-4 @xl/faba:grid-cols-2"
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
                                                                placeholder="Pilih material"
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
                                                    <Label
                                                        >Tipe pemanfaatan</Label
                                                    >
                                                    <Select
                                                        v-model="
                                                            form.movement_type
                                                        "
                                                    >
                                                        <SelectTrigger
                                                            class="bg-white dark:bg-slate-950"
                                                            ><SelectValue
                                                                placeholder="Pilih tipe"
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
                                                class="rounded-2xl bg-blue-100 p-3 text-blue-700"
                                            >
                                                <Building2 class="h-5 w-5" />
                                            </div>
                                            <div>
                                                <p
                                                    class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    Pihak dan Volume
                                                </p>
                                                <p
                                                    class="text-sm text-slate-500 dark:text-slate-400"
                                                >
                                                    Pilih tujuan atau vendor,
                                                    lalu masukkan jumlah dalam
                                                    ton.
                                                </p>
                                            </div>
                                        </div>

                                        <div class="grid gap-6">
                                            <div
                                                class="grid gap-4 @xl/faba:grid-cols-2"
                                            >
                                                <div class="grid gap-2">
                                                    <Label>
                                                        {{
                                                            form.movement_type ===
                                                            'utilization_internal'
                                                                ? 'Tujuan internal'
                                                                : 'Vendor'
                                                        }}
                                                    </Label>
                                                    <Select
                                                        v-if="
                                                            form.movement_type ===
                                                            'utilization_internal'
                                                        "
                                                        v-model="
                                                            form.internal_destination_id
                                                        "
                                                    >
                                                        <SelectTrigger
                                                            class="bg-white dark:bg-slate-950"
                                                            ><SelectValue
                                                                placeholder="Pilih tujuan internal"
                                                        /></SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                :value="
                                                                    NO_INTERNAL_DESTINATION
                                                                "
                                                                >Pilih tujuan
                                                                internal</SelectItem
                                                            >
                                                            <SelectItem
                                                                v-for="destination in internalDestinations"
                                                                :key="
                                                                    destination.id
                                                                "
                                                                :value="
                                                                    destination.id
                                                                "
                                                                >{{
                                                                    destination.name
                                                                }}</SelectItem
                                                            >
                                                        </SelectContent>
                                                    </Select>
                                                    <Select
                                                        v-else
                                                        v-model="form.vendor_id"
                                                    >
                                                        <SelectTrigger
                                                            class="bg-white dark:bg-slate-950"
                                                            ><SelectValue
                                                                placeholder="Pilih vendor bila eksternal"
                                                        /></SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                :value="
                                                                    NO_VENDOR
                                                                "
                                                                >Tanpa
                                                                vendor</SelectItem
                                                            >
                                                            <SelectItem
                                                                v-for="vendor in vendors"
                                                                :key="vendor.id"
                                                                :value="
                                                                    vendor.id
                                                                "
                                                                >{{
                                                                    vendor.name
                                                                }}</SelectItem
                                                            >
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        :message="
                                                            form.movement_type ===
                                                            'utilization_internal'
                                                                ? form.errors
                                                                      .internal_destination_id
                                                                : form.errors
                                                                      .vendor_id
                                                        "
                                                    />
                                                    <p
                                                        class="text-sm text-slate-500 dark:text-slate-400"
                                                    >
                                                        {{
                                                            props.requirements[
                                                                form
                                                                    .movement_type
                                                            ]?.requiresVendor
                                                                ? 'Vendor wajib untuk pemanfaatan eksternal.'
                                                                : 'Tujuan internal wajib dipilih untuk pemanfaatan internal.'
                                                        }}
                                                    </p>
                                                </div>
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
                                            </div>
                                            <div
                                                class="grid gap-4 @xl/faba:grid-cols-2"
                                            >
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
                                                    <p
                                                        class="text-sm text-slate-500 dark:text-slate-400"
                                                    >
                                                        Satuan transaksi
                                                        ditetapkan ton.
                                                    </p>
                                                </div>
                                                <div class="grid gap-2">
                                                    <Label>Peruntukan</Label>
                                                    <Select
                                                        v-model="
                                                            form.purpose_id
                                                        "
                                                    >
                                                        <SelectTrigger
                                                            class="bg-white dark:bg-slate-950"
                                                            ><SelectValue
                                                                placeholder="Pilih use-case (opsional)"
                                                        /></SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem
                                                                :value="
                                                                    NO_PURPOSE
                                                                "
                                                                >Tanpa
                                                                use-case</SelectItem
                                                            >
                                                            <SelectItem
                                                                v-for="purpose in purposes"
                                                                :key="
                                                                    purpose.id
                                                                "
                                                                :value="
                                                                    purpose.id
                                                                "
                                                                >{{
                                                                    purpose.name
                                                                }}</SelectItem
                                                            >
                                                        </SelectContent>
                                                    </Select>
                                                    <InputError
                                                        :message="
                                                            form.errors
                                                                .purpose_id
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
                                                class="rounded-2xl bg-amber-100 p-3 text-amber-700"
                                            >
                                                <FileText class="h-5 w-5" />
                                            </div>
                                            <div>
                                                <p
                                                    class="text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    Dokumen dan Catatan
                                                </p>
                                                <p
                                                    class="text-sm text-slate-500 dark:text-slate-400"
                                                >
                                                    Nomor dan tanggal dokumen
                                                    wajib untuk pemanfaatan
                                                    eksternal.
                                                </p>
                                            </div>
                                        </div>

                                        <div class="grid gap-6">
                                            <div
                                                class="grid gap-4 @xl/faba:grid-cols-2"
                                            >
                                                <div class="grid gap-2">
                                                    <Label for="document_number"
                                                        >Nomor dokumen</Label
                                                    >
                                                    <Input
                                                        id="document_number"
                                                        v-model="
                                                            form.document_number
                                                        "
                                                        class="bg-white dark:bg-slate-950"
                                                    />
                                                    <p
                                                        class="text-sm text-slate-500 dark:text-slate-400"
                                                    >
                                                        {{
                                                            props.requirements[
                                                                form
                                                                    .movement_type
                                                            ]?.requiresDocument
                                                                ? 'Nomor dokumen wajib untuk transaksi eksternal.'
                                                                : 'Dokumen eksternal tidak diperlukan untuk pemanfaatan internal.'
                                                        }}
                                                    </p>
                                                </div>
                                                <div class="grid gap-2">
                                                    <Label for="document_date"
                                                        >Tanggal dokumen</Label
                                                    >
                                                    <Input
                                                        id="document_date"
                                                        v-model="
                                                            form.document_date
                                                        "
                                                        type="date"
                                                        class="bg-white dark:bg-slate-950"
                                                    />
                                                    <p
                                                        v-if="
                                                            props.requirements[
                                                                form
                                                                    .movement_type
                                                            ]?.requiresDocument
                                                        "
                                                        class="text-sm text-slate-500 dark:text-slate-400"
                                                    >
                                                        Tanggal dokumen wajib
                                                        untuk transaksi
                                                        eksternal.
                                                    </p>
                                                </div>
                                            </div>
                                            <div
                                                class="grid gap-4 @xl/faba:grid-cols-2"
                                            >
                                                <div class="grid gap-2">
                                                    <Label for="attachment"
                                                        >Lampiran</Label
                                                    >
                                                    <Input
                                                        id="attachment"
                                                        type="file"
                                                        class="bg-white dark:bg-slate-950"
                                                        @change="
                                                            updateAttachment
                                                        "
                                                    />
                                                    <InputError
                                                        :message="
                                                            form.errors
                                                                .attachment
                                                        "
                                                    />
                                                </div>
                                                <div class="grid gap-2">
                                                    <Label for="note"
                                                        >Catatan</Label
                                                    >
                                                    <Textarea
                                                        id="note"
                                                        v-model="form.note"
                                                        class="min-h-28 bg-white dark:bg-slate-950"
                                                    />
                                                </div>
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
                                            Pratinjau
                                        </p>
                                        <div class="mt-4 space-y-3">
                                            <div
                                                class="rounded-[18px] border border-slate-200/80 bg-slate-50/80 px-4 py-3 dark:bg-slate-900/70"
                                            >
                                                <p
                                                    class="text-[11px] font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400"
                                                >
                                                    Jalur
                                                </p>
                                                <p
                                                    class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    {{
                                                        formatFabaMovementType(
                                                            form.movement_type,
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
                                                    Pihak
                                                </p>
                                                <p
                                                    class="mt-2 text-sm font-semibold text-slate-950 dark:text-slate-100"
                                                >
                                                    {{
                                                        form.movement_type ===
                                                        'utilization_internal'
                                                            ? internalDestinations.find(
                                                                  (item) =>
                                                                      item.id ===
                                                                      form.internal_destination_id,
                                                              )?.name ||
                                                              'Belum dipilih'
                                                            : vendors.find(
                                                                  (item) =>
                                                                      item.id ===
                                                                      form.vendor_id,
                                                              )?.name ||
                                                              'Belum dipilih'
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
                                                    {{ form.quantity || '0' }}
                                                    {{ form.unit }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    <TransactionActions
                                        submitting
                                        label="Ajukan pemanfaatan"
                                        :processing="form.processing"
                                        :blocked="geoBlocked"
                                        :errors="form.errors"
                                        :cancel-href="
                                            hasPermission(
                                                'faba_utilization.view',
                                            )
                                                ? wasteManagementRoutes.faba.utilization.index.url()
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
        <VendorLicenseNotice
            v-if="form.movement_type !== 'utilization_internal'"
            :vendor="vendors.find((item) => item.id === form.vendor_id)"
            :reference-date="form.transaction_date"
        />
    </WasteManagementLayout>
</template>
