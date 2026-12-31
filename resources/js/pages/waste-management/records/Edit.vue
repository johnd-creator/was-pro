<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { parseISO, differenceInCalendarDays } from 'date-fns';
import { AlertCircle, CircleCheck, CircleX } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import WasteRecordsController from '@/actions/App/Http/Controllers/WasteManagement/WasteRecordsController';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import type { BreadcrumbItem } from '@/types';

interface WasteType {
    id: string;
    name: string;
    code: string;
    storage_period_days: number;
    category?: {
        name: string;
    };
    characteristic?: {
        name: string;
        is_hazardous: boolean;
    };
}

interface WasteRecord {
    id: string;
    source_id?: string | null;
    record_number: string;
    date: string;
    waste_type_id: string;
    quantity: number;
    unit: string;
    notes: string | null;
    status: string;
    rejection_reason?: string | null;
}

type Props = {
    canRevise?: boolean;
    needsLocation?: boolean;
    wasteRecord: WasteRecord;
    wasteTypes: WasteType[];
    wasteSources?: { id: string; name: string; is_active: boolean }[];
};

const props = defineProps<Props>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Catatan Limbah',
        href: WasteRecordsController.index().url,
    },
    {
        title: props.wasteRecord.record_number,
        href: WasteRecordsController.show(props.wasteRecord.id).url,
    },
    {
        title: 'Ubah',
        href: WasteRecordsController.edit(props.wasteRecord.id).url,
    },
];

const form = useForm({
    revision_action: props.canRevise ? 'draft' : (null as string | null),
    date: props.wasteRecord.date?.split('T')[0] ?? '',
    waste_type_id: props.wasteRecord.waste_type_id,
    quantity: String(props.wasteRecord.quantity),
    unit: props.wasteRecord.unit,
    source_id: props.wasteRecord.source_id ?? '',
    notes: props.wasteRecord.notes ?? '',
});

const statusMessage = ref<string | null>(null);
const errorMessage = ref<string | null>(null);

const selectedWasteType = computed(
    () =>
        props.wasteTypes.find(
            (wasteType) => wasteType.id === form.waste_type_id,
        ) ?? null,
);

const calculatedExpiryDate = computed(() => {
    if (!form.waste_type_id || !form.date) {
        return null;
    }

    if (
        !selectedWasteType.value ||
        selectedWasteType.value.storage_period_days === 0
    ) {
        return null;
    }

    const date = parseISO(form.date);
    if (Number.isNaN(date.getTime())) return null;
    const expiryDate = new Date(date);
    expiryDate.setDate(
        date.getDate() + selectedWasteType.value.storage_period_days,
    );

    return expiryDate;
});

const expiryInfo = computed(() => {
    if (!calculatedExpiryDate.value) {
        return {
            hasExpiry: false,
            message: 'Jenis limbah ini tidak memiliki batas masa simpan.',
        };
    }

    const daysUntilExpiry = differenceInCalendarDays(
        calculatedExpiryDate.value,
        new Date(),
    );

    if (daysUntilExpiry < 0) {
        return {
            hasExpiry: true,
            isExpired: true,
            message: `Batas simpan terlewati ${Math.abs(daysUntilExpiry)} hari lalu.`,
        };
    }

    if (daysUntilExpiry === 0)
        return {
            hasExpiry: true,
            isExpiringSoon: true,
            message: 'Batas simpan hari ini.',
        };
    if (daysUntilExpiry <= 7) {
        return {
            hasExpiry: true,
            isExpiringSoon: true,
            message: `Batas simpan dalam ${daysUntilExpiry} hari.`,
        };
    }

    return {
        hasExpiry: true,
        isFresh: true,
        message: `Batas simpan dalam ${daysUntilExpiry} hari.`,
    };
});

function resetMessages(): void {
    statusMessage.value = null;
    errorMessage.value = null;
}

const queuePage = new URL(usePage().url, 'https://localhost').searchParams.get(
    'queue_page',
);
function submit(): void {
    resetMessages();
    form.put(
        scopedUrl(
            WasteRecordsController.update(
                props.wasteRecord.id,
                queuePage ? { query: { queue_page: queuePage } } : undefined,
            ).url,
        ),
        {
            preserveScroll: true,
            onSuccess: () => {
                statusMessage.value = 'Catatan limbah berhasil diperbarui.';
            },
            onError: () => {
                errorMessage.value =
                    'Periksa isian yang ditandai lalu coba lagi.';
            },
        },
    );
}
const { scopedUrl } = useOrganizationContext();
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Ubah Catatan Limbah"
    >
        <Head :title="`Ubah ${wasteRecord.record_number}`" />

        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="space-y-4">
                <Alert
                    v-if="statusMessage"
                    class="border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-100"
                >
                    <CircleCheck
                        class="h-4 w-4 !text-emerald-600 dark:!text-emerald-300"
                    />
                    <AlertTitle>Perubahan tersimpan</AlertTitle>
                    <AlertDescription>{{ statusMessage }}</AlertDescription>
                </Alert>

                <Alert v-if="errorMessage" variant="destructive">
                    <CircleX class="h-4 w-4" />
                    <AlertTitle>Pembaruan gagal</AlertTitle>
                    <AlertDescription>{{ errorMessage }}</AlertDescription>
                </Alert>

                <Heading :title="'Ubah catatan ' + wasteRecord.record_number" />
                <Alert
                    v-if="wasteRecord.status === 'rejected'"
                    class="border-amber-300 bg-amber-50 text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100"
                >
                    <AlertCircle />
                    <AlertTitle>Catatan ditolak</AlertTitle>
                    <AlertDescription
                        class="break-words whitespace-pre-wrap text-inherit"
                        >{{
                            wasteRecord.rejection_reason ||
                            'Periksa kembali data catatan sebelum mengajukan ulang.'
                        }}</AlertDescription
                    >
                </Alert>
                <form
                    @submit.prevent="submit"
                    class="space-y-4 [&_[data-slot=select-trigger]]:min-h-11 [&_[data-slot=select-trigger]]:w-full [&_input]:min-h-11"
                >
                    <Card class="min-w-0 rounded-xl shadow-sm">
                        <CardHeader>
                            <CardTitle>Data utama catatan</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-6 lg:grid-cols-2">
                            <div
                                v-if="selectedWasteType && form.date"
                                role="status"
                                class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3 text-sm lg:col-span-2"
                                :class="
                                    expiryInfo.isExpired
                                        ? 'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-950/40 dark:text-red-100'
                                        : expiryInfo.isExpiringSoon
                                          ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100'
                                          : 'bg-muted text-foreground'
                                "
                            >
                                <strong v-if="calculatedExpiryDate"
                                    >Batas simpan
                                    {{
                                        calculatedExpiryDate.toLocaleDateString(
                                            'id-ID',
                                            {
                                                day: 'numeric',
                                                month: 'long',
                                                year: 'numeric',
                                            },
                                        )
                                    }}</strong
                                >
                                {{ expiryInfo.message }}
                            </div>

                            <div class="grid min-w-0 gap-2">
                                <Label for="date">Tanggal pencatatan</Label>
                                <Input
                                    id="date"
                                    v-model="form.date"
                                    type="date"
                                    required
                                    class="w-full"
                                />
                                <p class="text-xs text-muted-foreground">
                                    Gunakan tanggal saat limbah dicatat atau
                                    diterima.
                                </p>
                                <p
                                    v-if="form.errors.date"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.date }}
                                </p>
                            </div>

                            <div class="grid min-w-0 gap-2">
                                <Label for="waste_type_id">Jenis limbah</Label>
                                <Select v-model="form.waste_type_id" required>
                                    <SelectTrigger id="waste_type_id">
                                        <SelectValue
                                            placeholder="Pilih jenis limbah"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="type in wasteTypes"
                                            :key="type.id"
                                            :value="type.id"
                                        >
                                            <div
                                                class="flex items-center justify-between gap-2"
                                            >
                                                <span
                                                    >{{ type.name }} ({{
                                                        type.code
                                                    }})</span
                                                >
                                            </div>
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-xs text-muted-foreground">
                                    Pemilihan jenis limbah akan menentukan batas
                                    masa simpan.
                                </p>
                                <p
                                    v-if="form.errors.waste_type_id"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.waste_type_id }}
                                </p>
                            </div>

                            <div class="grid min-w-0 gap-2">
                                <Label for="quantity">Jumlah</Label>
                                <Input
                                    id="quantity"
                                    v-model="form.quantity"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    required
                                    placeholder="0.00"
                                />

                                <p
                                    v-if="form.errors.quantity"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.quantity }}
                                </p>
                            </div>

                            <div class="grid min-w-0 gap-2">
                                <Label for="unit">Satuan</Label>
                                <Select v-model="form.unit" required>
                                    <SelectTrigger id="unit">
                                        <SelectValue
                                            placeholder="Pilih satuan"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="kg"
                                            >Kilogram (kg)</SelectItem
                                        >
                                        <SelectItem value="ton"
                                            >Ton metrik (ton)</SelectItem
                                        >
                                        <SelectItem value="lb"
                                            >Pound (lb)</SelectItem
                                        >
                                        <SelectItem value="g"
                                            >Gram (g)</SelectItem
                                        >
                                    </SelectContent>
                                </Select>
                                <p
                                    v-if="form.errors.unit"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.unit }}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card class="min-w-0 rounded-xl shadow-sm">
                        <CardHeader>
                            <CardTitle>Keterangan tambahan</CardTitle>
                        </CardHeader>
                        <CardContent class="grid gap-6 lg:grid-cols-2">
                            <div class="space-y-2">
                                <Label for="source_id">Sumber limbah</Label>
                                <select
                                    id="source_id"
                                    v-model="form.source_id"
                                    class="h-11 w-full rounded-md border border-input bg-background px-3 text-sm"
                                    :disabled="!props.wasteSources?.length"
                                >
                                    <option value="">Belum tercatat</option>
                                    <option
                                        v-for="source in props.wasteSources"
                                        :key="source.id"
                                        :value="source.id"
                                    >
                                        {{ source.name
                                        }}{{
                                            source.is_active
                                                ? ''
                                                : ' (nonaktif)'
                                        }}
                                    </option>
                                </select>
                                <p
                                    v-if="!props.wasteSources?.length"
                                    class="text-xs text-muted-foreground"
                                >
                                    Sumber belum tersedia (opsional).
                                    <InfoHint label="sumber limbah"
                                        >Koordinator atau Supervisor dapat
                                        menambahkan sumber di Data
                                        Master.</InfoHint
                                    >
                                </p>
                                <p
                                    v-if="form.errors.source_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.source_id }}
                                </p>
                            </div>
                            <div class="grid min-w-0 gap-2">
                                <Label for="notes">Catatan internal</Label>
                                <Textarea
                                    id="notes"
                                    v-model="form.notes"
                                    rows="4"
                                    placeholder="Tambahkan catatan internal untuk kebutuhan tim."
                                />

                                <p
                                    v-if="form.errors.notes"
                                    class="text-xs text-destructive"
                                >
                                    {{ form.errors.notes }}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <fieldset
                        v-if="canRevise"
                        class="rounded-xl border bg-card p-4"
                    >
                        <legend class="font-medium">Setelah diperbaiki</legend>
                        <label class="flex min-h-11 items-center gap-2"
                            ><input
                                type="radio"
                                v-model="form.revision_action"
                                value="draft"
                            />Simpan sebagai draf</label
                        ><label class="flex min-h-11 items-center gap-2"
                            ><input
                                type="radio"
                                v-model="form.revision_action"
                                :disabled="needsLocation"
                                value="resubmit"
                            />Ajukan ulang untuk ditinjau</label
                        >
                        <p
                            v-if="needsLocation"
                            class="text-sm text-amber-800 dark:text-amber-300"
                        >
                            Simpan sebagai draf dan lengkapi lokasi di detail
                            catatan sebelum mengajukan ulang.
                        </p>
                    </fieldset>
                    <TransactionActions
                        :label="
                            canRevise
                                ? form.revision_action === 'resubmit'
                                    ? 'Simpan dan ajukan ulang'
                                    : 'Simpan draf'
                                : 'Simpan perubahan'
                        "
                        :processing="form.processing"
                        :errors="form.errors"
                        :cancel-href="
                            WasteRecordsController.show(wasteRecord.id).url
                        "
                    />
                </form>
            </div>
        </div>
    </WasteManagementLayout>
</template>
