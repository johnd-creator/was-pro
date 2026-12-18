<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { format } from 'date-fns';
import {
    AlertCircle,
    CalendarClock,
    ClipboardList,
    TriangleAlert,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import WasteRecordsController from '@/actions/App/Http/Controllers/WasteManagement/WasteRecordsController';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import FieldBar from '@/components/waste-management/FieldBar.vue';
import GeoCapture from '@/components/waste-management/GeoCapture.vue';
import { useFieldDraft } from '@/composables/useFieldDraft';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { formatLocalDate } from '@/lib/date';
import type { GeoInput } from '@/lib/geo';
import wasteManagementRoutes from '@/routes/waste-management';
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

type Props = {
    wasteTypes: WasteType[];
    wasteSources?: { id: string; name: string; is_active: boolean }[];
};

const props = defineProps<Props>();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Data Limbah',
        href: '/waste-management/records',
    },
    {
        title: 'Tambah Catatan',
        href: '/waste-management/records/create',
    },
];

const geoBlocked = ref(false);
const form = useForm({
    field_key: '',
    field_scope: '',
    geotag: null as GeoInput | null,
    date: formatLocalDate(),
    waste_type_id: '',
    quantity: '',
    unit: 'kg',
    source_id: '',
    notes: '',
});

const selectedWasteType = computed(() =>
    props.wasteTypes.find((type) => type.id === form.waste_type_id),
);

const calculatedExpiryDate = computed(() => {
    if (!form.waste_type_id || !form.date) {
        return null;
    }

    if (!selectedWasteType.value) {
        return null;
    }

    if (selectedWasteType.value.storage_period_days === 0) {
        return null;
    }

    const date = new Date(form.date);
    const expiryDate = new Date(date);
    expiryDate.setDate(
        date.getDate() + selectedWasteType.value.storage_period_days,
    );

    return expiryDate;
});

const expiryInfo = computed(() => {
    if (!selectedWasteType.value) {
        return null;
    }

    if (!calculatedExpiryDate.value) {
        return {
            variant: 'neutral' as const,
            title: 'Tidak ada batas masa simpan',
            summary:
                'Jenis limbah ini tidak memiliki batas masa simpan otomatis.',
            recommendation:
                'Tetap catat kondisi penyimpanan sesuai prosedur internal.',
            daysLabel: 'Tidak dibatasi',
        };
    }

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const expiryDate = new Date(calculatedExpiryDate.value);
    expiryDate.setHours(0, 0, 0, 0);

    const daysUntilExpiry = Math.ceil(
        (expiryDate.getTime() - today.getTime()) / (1000 * 60 * 60 * 24),
    );

    if (daysUntilExpiry < 0) {
        return {
            variant: 'danger' as const,
            title: 'Melewati batas masa simpan',
            summary: `Catatan ini akan melewati batas masa simpan ${Math.abs(daysUntilExpiry)} hari.`,
            recommendation:
                'Segera koordinasikan pengangkutan atau tindak lanjut penanganan limbah.',
            daysLabel: `${Math.abs(daysUntilExpiry)} hari terlewat`,
        };
    }

    if (daysUntilExpiry <= 7) {
        return {
            variant: 'warning' as const,
            title: 'Mendekati batas masa simpan',
            summary: `Limbah ini akan mencapai batas masa simpan dalam ${daysUntilExpiry} hari.`,
            recommendation:
                'Rencanakan pengangkutan lebih awal agar tidak melewati batas penyimpanan.',
            daysLabel: `${daysUntilExpiry} hari tersisa`,
        };
    }

    return {
        variant: 'safe' as const,
        title: 'Masa simpan masih aman',
        summary: `Limbah ini masih memiliki masa simpan ${daysUntilExpiry} hari.`,
        recommendation:
            'Lanjutkan pencatatan dan pemantauan sesuai jadwal operasional.',
        daysLabel: `${daysUntilExpiry} hari tersisa`,
    };
});

const draft = useFieldDraft(
    form,
    () => form.data(),
    submit,
    () => geoBlocked.value,
);
function submit(): void {
    if (
        !draft.ready.value ||
        form.processing ||
        !draft.valid() ||
        geoBlocked.value
    )
        return;
    if (draft.offline.value) {
        if (draft.available()) draft.queue();
        return;
    }
    draft.queued.value = false;
    form.transform((data) =>
        data.field_key
            ? data
            : Object.fromEntries(
                  Object.entries(data).filter(([k]) => !k.startsWith('field_')),
              ),
    );
    form.post(scopedUrl(WasteRecordsController.store().url), {
        preserveScroll: true,
        onSuccess: () => draft.clear(),
        onFinish: () => {
            if (!draft.done())
                draft.status.value =
                    'Belum tersinkron. Periksa koneksi dan isian, lalu simpan kembali.';
        },
    });
}

const { scopedUrl } = useOrganizationContext();
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Tambah Catatan Limbah"
    >
        <FieldBar /><Head title="Tambah Catatan Limbah - Manajemen Limbah" />

        <div
            class="relative mx-auto w-full max-w-2xl overflow-x-hidden p-4 md:max-w-3xl lg:max-w-5xl"
        >
            <div class="space-y-4">
                <Heading title="Tambah Catatan Limbah" />

                <Alert v-if="form.hasErrors" variant="destructive">
                    <TriangleAlert class="h-4 w-4" />
                    <AlertTitle>Catatan belum dapat disimpan</AlertTitle>
                    <AlertDescription>
                        Periksa kembali field yang ditandai lalu coba lagi.
                    </AlertDescription>
                </Alert>

                <form @submit.prevent="submit" class="space-y-4">
                    <div
                        role="status"
                        class="rounded-xl border bg-muted/40 p-4 text-sm"
                    >
                        <strong>{{
                            draft.offline.value
                                ? 'Offline · Mode lapangan'
                                : 'Terhubung · Mode lapangan'
                        }}</strong>
                        <p>
                            {{
                                draft.status.value ||
                                'Isi draf di tab ini. Tetap buka tab sampai tersinkron.'
                            }}
                        </p>
                        <p
                            v-if="form.errors.field_key"
                            class="text-destructive"
                        >
                            {{ form.errors.field_key }}
                        </p>
                        <button
                            type="button"
                            v-if="draft.queued.value"
                            class="min-h-11 underline"
                            @click="
                                draft.queued.value = false;
                                draft.status.value = 'Pengiriman dibatalkan';
                                draft.cancel();
                            "
                        >
                            Batalkan antrean
                        </button>
                    </div>
                    <AlertError
                        v-if="form.hasErrors"
                        :errors="Object.values(form.errors)"
                        title="Validasi gagal"
                    />

                    <!-- Basic Information Card -->
                    <Card
                        class="overflow-hidden rounded-[30px] border border-slate-200 bg-white shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] transition-shadow duration-300 hover:shadow-[0_28px_70px_-36px_rgba(15,23,42,0.38)] dark:bg-slate-950"
                    >
                        <CardContent class="space-y-4 px-4 py-0">
                            <div class="grid gap-4">
                                <Label for="date">Tanggal pencatatan *</Label>
                                <Input
                                    id="date"
                                    v-model="form.date"
                                    type="date"
                                    required
                                    class="w-full"
                                />
                                <p class="text-xs text-muted-foreground">
                                    Gunakan tanggal saat limbah dicatat atau
                                    diterima di area penyimpanan.
                                </p>
                                <InputError :message="form.errors.date" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="waste_type_id"
                                    >Jenis limbah *</Label
                                >
                                <Select v-model="form.waste_type_id" required>
                                    <SelectTrigger id="waste_type_id">
                                        <SelectValue
                                            placeholder="Pilih jenis limbah"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="type in props.wasteTypes"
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
                                    Pilih jenis limbah yang paling sesuai agar
                                    masa simpan dihitung dengan benar.
                                </p>
                                <InputError
                                    :message="form.errors.waste_type_id"
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Expiry Information Card -->
                    <Card
                        v-if="expiryInfo"
                        class="overflow-hidden rounded-[30px] border border-slate-200 bg-white shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] transition-shadow duration-300 hover:shadow-[0_28px_70px_-36px_rgba(15,23,42,0.38)] dark:bg-slate-950"
                        :class="{
                            'border-red-200 bg-red-50 dark:border-red-800 dark:bg-red-900/20':
                                expiryInfo.variant === 'danger',
                            'border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-900/20':
                                expiryInfo.variant === 'warning',
                            'border-green-200 bg-green-50 dark:border-green-800 dark:bg-green-900/20':
                                expiryInfo.variant === 'safe',
                            'border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900/20':
                                expiryInfo.variant === 'neutral',
                        }"
                    >
                        <CardContent class="space-y-4 px-4 py-0">
                            <div class="flex items-start gap-3">
                                <component
                                    :is="
                                        expiryInfo.variant === 'danger' ||
                                        expiryInfo.variant === 'warning'
                                            ? AlertCircle
                                            : CalendarClock
                                    "
                                    class="mt-0.5 h-5 w-5"
                                    :class="{
                                        'text-red-600 dark:text-red-400':
                                            expiryInfo.variant === 'danger',
                                        'text-amber-600 dark:text-amber-400':
                                            expiryInfo.variant === 'warning',
                                        'text-green-600 dark:text-green-400':
                                            expiryInfo.variant === 'safe',
                                        'text-slate-600 dark:text-slate-300':
                                            expiryInfo.variant === 'neutral',
                                    }"
                                />
                                <div class="flex-1 space-y-3">
                                    <div>
                                        <p
                                            class="text-lg font-semibold text-slate-900 dark:text-slate-100"
                                        >
                                            {{ expiryInfo.title }}
                                        </p>
                                        <p
                                            class="mt-1 text-base text-slate-700 dark:text-slate-200"
                                        >
                                            {{ expiryInfo.summary }}
                                        </p>
                                    </div>

                                    <div
                                        class="grid gap-4 rounded-md bg-background/70 p-4 text-base md:grid-cols-3"
                                    >
                                        <div>
                                            <p
                                                class="text-sm font-medium text-slate-600 dark:text-slate-300"
                                            >
                                                Tanggal kedaluwarsa
                                            </p>
                                            <p
                                                class="text-base font-semibold text-slate-900 dark:text-slate-100"
                                            >
                                                {{
                                                    calculatedExpiryDate
                                                        ? format(
                                                              calculatedExpiryDate,
                                                              'dd/MM/yyyy',
                                                          )
                                                        : '-'
                                                }}
                                            </p>
                                        </div>
                                        <div>
                                            <p
                                                class="text-sm font-medium text-slate-600 dark:text-slate-300"
                                            >
                                                Sisa masa simpan
                                            </p>
                                            <p
                                                class="text-base font-semibold text-slate-900 dark:text-slate-100"
                                            >
                                                {{ expiryInfo.daysLabel }}
                                            </p>
                                        </div>
                                        <div>
                                            <p
                                                class="text-sm font-medium text-slate-600 dark:text-slate-300"
                                            >
                                                Rekomendasi
                                            </p>
                                            <p
                                                class="text-base font-semibold text-slate-900 dark:text-slate-100"
                                            >
                                                {{ expiryInfo.recommendation }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Quantity & Unit Card -->
                    <Card
                        class="overflow-hidden rounded-[30px] border border-slate-200 bg-white shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] transition-shadow duration-300 hover:shadow-[0_28px_70px_-36px_rgba(15,23,42,0.38)] dark:bg-slate-950"
                    >
                        <CardContent class="space-y-4 px-4 py-0">
                            <div class="grid gap-6 md:grid-cols-2">
                                <div class="space-y-2">
                                    <Label
                                        for="quantity"
                                        class="text-sm font-medium text-slate-700 dark:text-slate-200"
                                        >Jumlah *</Label
                                    >
                                    <Input
                                        id="quantity"
                                        v-model="form.quantity"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        required
                                        placeholder="0.00"
                                        class="h-11"
                                    />
                                    <p
                                        class="text-sm text-slate-500 dark:text-slate-400"
                                    >
                                        Masukkan jumlah limbah sesuai hasil
                                        timbangan atau pencatatan lapangan.
                                    </p>
                                    <InputError
                                        :message="form.errors.quantity"
                                    />
                                </div>

                                <div class="space-y-2">
                                    <Label
                                        for="unit"
                                        class="text-sm font-medium text-slate-700 dark:text-slate-200"
                                        >Satuan *</Label
                                    >
                                    <Select v-model="form.unit" required>
                                        <SelectTrigger id="unit" class="h-11">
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
                                        class="text-sm text-slate-500 dark:text-slate-400"
                                    >
                                        Gunakan satuan yang sama dengan proses
                                        penimbangan.
                                    </p>
                                    <InputError :message="form.errors.unit" />
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- Additional Information Card -->
                    <Card
                        class="border border-slate-200 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md dark:bg-slate-950"
                    >
                        <CardContent class="space-y-4 px-4 py-0">
                            <div class="space-y-2">
                                <p class="text-sm text-muted-foreground">
                                    Dicatat oleh akan terisi otomatis dengan
                                    akun yang menyimpan catatan ini.
                                </p>
                                <Label for="source_id">Sumber limbah</Label>
                                <select
                                    id="source_id"
                                    v-model="form.source_id"
                                    class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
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
                                    Master sumber belum tersedia. Pengelola
                                    dapat menambahkannya di Master Data.
                                </p>
                                <p
                                    v-if="form.errors.source_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.source_id }}
                                </p>
                            </div>
                            <div class="space-y-2">
                                <Label
                                    for="notes"
                                    class="text-sm font-medium text-slate-700 dark:text-slate-200"
                                    >Catatan internal</Label
                                >
                                <Textarea
                                    id="notes"
                                    v-model="form.notes"
                                    placeholder="Catatan tambahan untuk tim operasional"
                                    rows="2"
                                    class="min-h-[60px]"
                                />
                                <p
                                    class="text-sm text-slate-500 dark:text-slate-400"
                                >
                                    Catatan ini dipakai untuk kebutuhan internal
                                    seperti tindak lanjut inspeksi atau kondisi
                                    penyimpanan.
                                </p>
                                <InputError :message="form.errors.notes" />
                            </div>
                        </CardContent>
                    </Card>

                    <GeoCapture
                        @blocked="geoBlocked = $event"
                        v-model="form.geotag"
                        :errors="form.errors"
                        event="record"
                    /><!-- Actions Card -->
                    <Card
                        class="border border-slate-200 bg-white shadow-sm transition-shadow duration-300 hover:shadow-md dark:bg-slate-950"
                    >
                        <CardContent class="space-y-4 px-4 py-0">
                            <div
                                class="rounded-lg border border-dashed bg-muted/30 p-6 text-base text-slate-600 dark:text-slate-300"
                            >
                                <div class="flex items-start gap-3">
                                    <ClipboardList class="mt-0.5 h-5 w-5" />
                                    <p>
                                        Setelah disimpan, catatan limbah akan
                                        berstatus draf dan dapat ditinjau
                                        sebelum diajukan untuk persetujuan.
                                    </p>
                                </div>
                            </div>

                            <div
                                class="flex flex-col gap-4 sm:flex-row sm:items-center"
                            >
                                <Button
                                    type="submit"
                                    :disabled="
                                        geoBlocked ||
                                        form.processing ||
                                        !draft.ready.value ||
                                        (draft.offline.value &&
                                            !draft.available())
                                    "
                                    class="min-h-11"
                                >
                                    <Spinner
                                        v-if="form.processing"
                                        class="mr-2"
                                    />
                                    <span v-if="form.processing"
                                        >Menyimpan...</span
                                    >
                                    <span v-else-if="draft.offline.value"
                                        >Antrekan draf</span
                                    ><span v-else>Simpan catatan</span>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    :disabled="form.processing"
                                    @click="
                                        form.get(
                                            scopedUrl(
                                                wasteManagementRoutes.records.index()
                                                    .url,
                                            ),
                                        )
                                    "
                                >
                                    Kembali ke daftar
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </form>
            </div>
        </div>
    </WasteManagementLayout>
</template>
