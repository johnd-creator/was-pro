<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    CircleCheck,
    CircleX,
    FilePenLine,
    LoaderCircle,
    RotateCcw,
    Send,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import WasteRecordsController from '@/actions/App/Http/Controllers/WasteManagement/WasteRecordsController';
import Link from '@/components/OrganizationLink.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import ActivityTimeline from '@/components/waste-management/ActivityTimeline.vue';
import BatchProgress from '@/components/waste-management/BatchProgress.vue';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import ExpiryBadge from '@/components/waste-management/ExpiryBadge.vue';
import FieldBar from '@/components/waste-management/FieldBar.vue';
import GeoHistory from '@/components/waste-management/GeoHistory.vue';
import StatusBadge from '@/components/waste-management/StatusBadge.vue';
import WastePassport from '@/components/waste-management/WastePassport.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { batchState } from '@/lib/batch-journey';
import { displayDay } from '@/lib/date';
import { displayQuantity } from '@/lib/quantity';
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';

interface WasteRecord {
    id: string;
    source_name?: string | null;
    record_number: string;
    date: string;
    expiry_date: string | null;
    quantity: number;
    unit: string;
    source: string | null;
    description: string | null;
    notes: string | null;
    status: 'draft' | 'pending_review' | 'approved' | 'rejected';
    operational_status: 'not_hauled' | 'partially_hauled' | 'completed';
    operational_status_label: string;
    approved_hauled_quantity: number;
    pending_actual_quantity?: number;
    plan_reserved_quantity?: number;
    available_quantity?: number;
    can_plan?: boolean;
    remaining_quantity: number;
    hauling_action?: 'plan' | 'actual' | null;
    has_simulated_hauling: boolean;
    reserved_quantity: number;
    rejection_reason: string | null;
    submitted_at: string | null;
    approved_at: string | null;
    approval_notes: string | null;
    waste_type?: {
        name: string;
        code: string;
        category?: {
            name: string;
        };
        characteristic?: {
            name: string;
            is_hazardous: boolean;
        };
    };
    created_by?: {
        name: string;
    };
    submitted_by_user?: {
        name: string;
    };
    approved_by_user?: {
        name: string;
    };
    hauling_history?: Array<{
        id: string;
        hauling_number: string;
        hauling_date: string;
        quantity: number;
        unit: string;
        status: string;
        status_label: string;
        notes: string | null;
        submitted_at: string | null;
        approved_at: string | null;
        approval_notes: string | null;
        rejection_reason: string | null;
        created_by?: { name: string } | null;
        approved_by?: { name: string } | null;
    }>;
}

type Props = {
    activePlans?: {
        id: string;
        day: string;
        remaining: number;
        waiting: boolean;
    }[];
    wasteRecord: WasteRecord;
    abilities: {
        can_edit: boolean;
        can_delete: boolean;
        can_submit: boolean;
        can_approve: boolean;
        can_reject: boolean;
        needs_location?: boolean;
        can_return_to_draft: boolean;
    };
};

const props = defineProps<Props>();
const page = usePage();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Catatan Limbah',
        href: WasteRecordsController.index().url,
    },
    {
        title: props.wasteRecord.record_number,
        href: WasteRecordsController.show(props.wasteRecord.id).url,
    },
];

const submitForm = useForm({});
const reviewForm = useForm({
    approval_notes: props.wasteRecord.approval_notes ?? '',
    rejection_reason: props.wasteRecord.rejection_reason ?? '',
});
const returnForm = useForm({});
const deleteForm = useForm({});

const statusMessage = ref<string | null>(null);
const errorMessage = ref<string | null>(null);

const flash = computed(
    () => page.props.flash as { error?: string } | undefined,
);

const canApprove = computed(() => props.abilities.can_approve);
const canReject = computed(() => props.abilities.can_reject);
const locationMissing = computed(() => props.abilities.needs_location);
const canAddLocation = computed(() =>
    (page.props.locations as { write: string[] } | undefined)?.write.includes(
        'record',
    ),
);
function openLocation() {
    const button = document.getElementById('lokasi-tambah-record');
    if (button) {
        button.focus();
        if (button.getAttribute('aria-expanded') !== 'true') button.click();
    }
}
const canSubmit = computed(() => props.abilities.can_submit);
const canEdit = computed(() => props.abilities.can_edit);
const canReturnToDraft = computed(() => props.abilities.can_return_to_draft);

function resetMessages(): void {
    statusMessage.value = null;
    errorMessage.value = null;
}

function formatDate(date: string | null): string {
    if (!date) {
        return '-';
    }

    return new Date(date).toLocaleString('id-ID', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function haulingStatusClass(status: WasteRecord['operational_status']): string {
    if (status === 'completed') {
        return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200';
    }

    if (status === 'partially_hauled') {
        return 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200';
    }

    return 'bg-slate-100 text-slate-800 dark:bg-slate-900/40 dark:text-slate-200';
}

function submitForApproval(): void {
    resetMessages();
    submitForm.post(
        scopedUrl(WasteRecordsController.submit(props.wasteRecord.id).url),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.error) return;
                statusMessage.value =
                    'Catatan berhasil diajukan untuk ditinjau.';
            },
            onError: (errors) => {
                errorMessage.value =
                    Object.values(errors)[0] ||
                    'Catatan belum dapat diajukan. Periksa kembali data lalu coba lagi.';
            },
        },
    );
}

function approveRecord(): void {
    if (
        !window.confirm(
            'Setujui ' +
                'catatan ' +
                props.wasteRecord.record_number +
                ' · ' +
                props.wasteRecord.quantity +
                ' ' +
                props.wasteRecord.unit +
                '?',
        )
    )
        return;
    resetMessages();
    reviewForm.clearErrors('rejection_reason');
    reviewForm.post(
        scopedUrl(WasteRecordsController.approve(props.wasteRecord.id).url),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.error) return;
                statusMessage.value = 'Catatan berhasil disetujui.';
            },
            onError: () => {
                errorMessage.value =
                    'Persetujuan gagal diproses. Periksa kembali data lalu coba lagi.';
            },
        },
    );
}

function rejectRecord(): void {
    if (
        !window.confirm(
            'Tolak ' +
                'catatan ' +
                props.wasteRecord.record_number +
                ' · ' +
                props.wasteRecord.quantity +
                ' ' +
                props.wasteRecord.unit +
                '?',
        )
    )
        return;
    resetMessages();
    reviewForm.clearErrors('approval_notes');
    reviewForm.post(
        scopedUrl(WasteRecordsController.reject(props.wasteRecord.id).url),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.error) return;
                statusMessage.value =
                    'Catatan berhasil ditolak dan alasan penolakan telah disimpan.';
            },
            onError: () => {
                errorMessage.value =
                    'Penolakan belum dapat diproses. Periksa alasan penolakan lalu coba lagi.';
            },
        },
    );
}

function returnToDraft(): void {
    resetMessages();
    returnForm.post(
        scopedUrl(
            WasteRecordsController.returnToDraft(props.wasteRecord.id).url,
        ),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.error) return;
                statusMessage.value =
                    'Catatan berhasil dikembalikan ke draf untuk diperbaiki.';
            },
            onError: () => {
                errorMessage.value =
                    'Catatan belum dapat dikembalikan ke draf saat ini.';
            },
        },
    );
}
const { scopedUrl } = useOrganizationContext();

function deleteRecord(): void {
    if (
        !window.confirm(
            'Hapus catatan ' + props.wasteRecord.record_number + '?',
        )
    ) {
        return;
    }

    deleteForm.delete(
        scopedUrl(WasteRecordsController.destroy(props.wasteRecord.id).url),
    );
}
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Detail Catatan Limbah"
    >
        <Head
            :title="`${wasteRecord.record_number} - Catatan Limbah`" /><FieldBar />
        <section
            v-if="
                wasteRecord.status === 'draft' ||
                wasteRecord.status === 'pending_review'
            "
            class="mx-4 my-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"
            role="status"
        >
            <template v-if="wasteRecord.status === 'draft'"
                ><strong
                    >Draf {{ wasteRecord.record_number }} tersimpan. Belum
                    diajukan.</strong
                >
                <Button
                    v-if="canSubmit && !locationMissing"
                    class="min-h-11"
                    :disabled="submitForm.processing"
                    @click="submitForApproval"
                    >Ajukan untuk diperiksa</Button
                ></template
            >
            <strong v-else
                >Menunggu pemeriksaan · {{ wasteRecord.record_number }} ·
                {{ formatDate(wasteRecord.submitted_at) }}</strong
            >
        </section>
        <WastePassport :record="wasteRecord" /><BatchProgress
            :record="wasteRecord" />
        <section
            v-if="activePlans?.length"
            class="mx-4 mb-4 rounded-xl border bg-card p-4"
        >
            <h2 class="mb-2 font-semibold">Rencana aktif</h2>
            <Link
                v-for="plan in activePlans"
                :key="plan.id"
                :href="wasteManagementRoutes.haulingPlans.show.url(plan.id)"
                class="flex min-h-12 flex-wrap items-center justify-between gap-2 border-t py-2 text-sm"
                ><span
                    >{{ formatDate(plan.day) }} ·
                    {{ plan.remaining.toLocaleString('id-ID') }}
                    {{ wasteRecord.unit }} ·
                    {{
                        plan.waiting ? 'Menunggu persetujuan' : 'Disetujui'
                    }}</span
                ><span
                    class="font-medium text-teal-800 underline dark:text-teal-300"
                    >Lihat rencana</span
                ></Link
            >
        </section>

        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="space-y-4">
                <Alert
                    v-if="statusMessage"
                    class="border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-100"
                >
                    <CircleCheck
                        class="h-4 w-4 !text-emerald-600 dark:!text-emerald-300"
                    />
                    <AlertTitle>Aksi berhasil</AlertTitle>
                    <AlertDescription>{{ statusMessage }}</AlertDescription>
                </Alert>

                <Alert
                    v-if="errorMessage || flash?.error"
                    variant="destructive"
                >
                    <CircleX class="h-4 w-4" />
                    <AlertTitle>Aksi gagal</AlertTitle>
                    <AlertDescription>{{
                        errorMessage || flash?.error
                    }}</AlertDescription>
                </Alert>

                <section
                    class="grid gap-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(320px,0.8fr)]"
                >
                    <Card
                        class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-sky-50/20 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-sky-950/18 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                    >
                        <CardContent
                            class="space-y-4 p-4 text-slate-900 lg:p-4 dark:text-slate-100"
                        >
                            <div
                                class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
                            >
                                <div class="space-y-4">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <StatusBadge
                                            :status="wasteRecord.status"
                                            size="lg"
                                        />
                                    </div>
                                    <Heading
                                        :title="wasteRecord.record_number"
                                    />
                                </div>
                            </div>

                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:flex-wrap"
                            >
                                <Button variant="outline" as-child>
                                    <Link
                                        :href="
                                            WasteRecordsController.index().url
                                        "
                                    >
                                        Kembali ke daftar
                                    </Link>
                                </Button>
                                <Button
                                    v-if="abilities.can_delete"
                                    variant="destructive"
                                    :disabled="deleteForm.processing"
                                    @click="deleteRecord"
                                >
                                    <Trash2 class="mr-2 h-4 w-4" />
                                    Hapus catatan
                                </Button>
                                <Button
                                    v-if="
                                        canSubmit &&
                                        locationMissing &&
                                        canAddLocation
                                    "
                                    @click="openLocation"
                                    class="min-h-11"
                                    >Lengkapi lokasi untuk mengajukan</Button
                                >
                                <p
                                    v-if="
                                        canSubmit &&
                                        locationMissing &&
                                        !canAddLocation
                                    "
                                    class="text-sm text-muted-foreground"
                                >
                                    Minta petugas yang berwenang melengkapi
                                    lokasi pencatatan.
                                </p>
                                <Button v-if="canEdit" as-child>
                                    <Link
                                        :href="
                                            WasteRecordsController.edit(
                                                wasteRecord.id,
                                            ).url
                                        "
                                    >
                                        <FilePenLine class="mr-2 h-4 w-4" />
                                        {{
                                            wasteRecord.status === 'rejected'
                                                ? 'Perbaiki catatan'
                                                : 'Edit catatan'
                                        }}
                                    </Link>
                                </Button>
                                <Button
                                    v-if="
                                        canSubmit &&
                                        !locationMissing &&
                                        wasteRecord.status !== 'draft'
                                    "
                                    :disabled="submitForm.processing"
                                    @click="submitForApproval"
                                >
                                    <LoaderCircle
                                        v-if="submitForm.processing"
                                        class="mr-2 h-4 w-4 animate-spin"
                                    />
                                    <Send v-else class="mr-2 h-4 w-4" />
                                    {{
                                        wasteRecord.status === 'rejected'
                                            ? 'Ajukan ulang'
                                            : 'Ajukan untuk ditinjau'
                                    }}
                                </Button>
                                <Button
                                    v-if="canReturnToDraft"
                                    variant="secondary"
                                    :disabled="returnForm.processing"
                                    @click="returnToDraft"
                                >
                                    <LoaderCircle
                                        v-if="returnForm.processing"
                                        class="mr-2 h-4 w-4 animate-spin"
                                    />
                                    <RotateCcw v-else class="mr-2 h-4 w-4" />
                                    Kembalikan ke draf
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <Card
                        class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-slate-100/45 text-slate-900 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-slate-800/70 dark:text-slate-100 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                    >
                        <CardHeader class="space-y-3">
                            <CardTitle
                                class="text-xl text-slate-900 dark:text-slate-100"
                            >
                                Status dan waktu
                            </CardTitle>
                        </CardHeader>
                        <CardContent
                            class="space-y-4 text-sm text-slate-900 dark:text-slate-100"
                        >
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div
                                    class="rounded-xl border border-slate-200/80 bg-white/75 p-4 dark:border-slate-800/80 dark:bg-slate-950/60"
                                >
                                    <p
                                        class="text-xs text-slate-500 dark:text-slate-400"
                                    >
                                        Diajukan pada
                                    </p>
                                    <p
                                        class="mt-2 font-medium text-slate-900 dark:text-slate-100"
                                    >
                                        {{
                                            formatDate(wasteRecord.submitted_at)
                                        }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-slate-200/80 bg-white/75 p-4 dark:border-slate-800/80 dark:bg-slate-950/60"
                                >
                                    <p
                                        class="text-xs text-slate-500 dark:text-slate-400"
                                    >
                                        Diputuskan pada
                                    </p>
                                    <p
                                        class="mt-2 font-medium text-slate-900 dark:text-slate-100"
                                    >
                                        {{
                                            formatDate(wasteRecord.approved_at)
                                        }}
                                    </p>
                                </div>
                            </div>
                            <div
                                v-if="
                                    wasteRecord.status === 'rejected' &&
                                    wasteRecord.rejection_reason
                                "
                                class="rounded-xl border border-red-900/40 bg-red-950/30 p-4"
                            >
                                <p
                                    class="text-xs tracking-[0.18em] text-red-200/80 uppercase"
                                >
                                    Alasan penolakan
                                </p>
                                <p class="mt-2 leading-6 text-red-100">
                                    {{ wasteRecord.rejection_reason }}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </section>

                <section class="space-y-4">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <p
                                class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                            >
                                Detail Catatan
                            </p>
                            <h3
                                class="mt-2 flex items-center gap-3 text-lg font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                            >
                                <span
                                    class="h-px w-8 bg-slate-300 dark:bg-slate-700"
                                />
                                Informasi inti dan jejak keputusan
                            </h3>
                        </div>
                    </div>

                    <div class="grid gap-6 xl:grid-cols-2">
                        <Card
                            class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-sky-50/16 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-sky-950/14 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                        >
                            <CardHeader>
                                <CardTitle>Informasi catatan</CardTitle>
                            </CardHeader>
                            <CardContent
                                class="grid gap-4 text-sm text-slate-900 sm:grid-cols-2 dark:text-slate-100"
                            >
                                <div>
                                    <p class="font-medium">
                                        Tanggal pencatatan
                                    </p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{ formatDate(wasteRecord.date) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">
                                        Tanggal batas simpan
                                    </p>
                                    <div class="mt-1">
                                        <ExpiryBadge
                                            :expiry-date="
                                                wasteRecord.expiry_date
                                            "
                                            :remaining-quantity="
                                                wasteRecord.remaining_quantity
                                            "
                                            :simulated="
                                                wasteRecord.has_simulated_hauling
                                            "
                                        />
                                    </div>
                                </div>
                                <div>
                                    <p class="font-medium">Jenis limbah</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            wasteRecord.waste_type?.name || '-'
                                        }}
                                        ({{
                                            wasteRecord.waste_type?.code || '-'
                                        }})
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">Sumber limbah</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            wasteRecord.source_name ||
                                            'Belum tercatat'
                                        }}
                                    </p>
                                </div>

                                <div>
                                    <p class="font-medium">Jumlah</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            displayQuantity(
                                                wasteRecord.quantity,
                                            )
                                        }}
                                        {{ wasteRecord.unit }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">Sudah diangkut</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            displayQuantity(
                                                wasteRecord.approved_hauled_quantity,
                                            )
                                        }}
                                        {{ wasteRecord.unit }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">Sisa limbah</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            displayQuantity(
                                                wasteRecord.remaining_quantity,
                                            )
                                        }}
                                        {{ wasteRecord.unit }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">
                                        Status pengangkutan
                                    </p>
                                    <div class="mt-1">
                                        <span
                                            class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                                            :class="
                                                haulingStatusClass(
                                                    wasteRecord.operational_status,
                                                )
                                            "
                                        >
                                            {{
                                                wasteRecord.operational_status_label
                                            }}
                                        </span>
                                    </div>
                                </div>

                                <div
                                    v-if="
                                        wasteRecord.status === 'approved' &&
                                        batchState(wasteRecord).canAllocate &&
                                        (wasteRecord.hauling_action !==
                                            'plan' ||
                                            wasteRecord.can_plan) &&
                                        wasteRecord.hauling_action
                                    "
                                    class="sm:col-span-2"
                                >
                                    <Button
                                        as-child
                                        size="sm"
                                        variant="outline"
                                    >
                                        <Link
                                            :href="
                                                (wasteRecord.hauling_action ===
                                                'plan'
                                                    ? wasteManagementRoutes
                                                          .haulingPlans.index
                                                    : wasteManagementRoutes
                                                          .haulings.create
                                                ).url({
                                                    query: {
                                                        waste_record:
                                                            wasteRecord.id,
                                                    },
                                                })
                                            "
                                        >
                                            {{
                                                wasteRecord.hauling_action ===
                                                'plan'
                                                    ? 'Rencanakan ' +
                                                      batchState(
                                                          wasteRecord,
                                                      ).free.toLocaleString(
                                                          'id-ID',
                                                      ) +
                                                      ' ' +
                                                      wasteRecord.unit
                                                    : 'Catat pengangkutan'
                                            }}
                                        </Link>
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>

                        <Card
                            class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-slate-100/45 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-slate-800/70 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                        >
                            <CardHeader>
                                <CardTitle>Jejak keputusan</CardTitle>
                            </CardHeader>
                            <CardContent
                                class="grid gap-4 text-sm text-slate-900 sm:grid-cols-2 dark:text-slate-100"
                            >
                                <div>
                                    <p class="font-medium">Dicatat oleh</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            wasteRecord.created_by?.name || '-'
                                        }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">Diajukan oleh</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            wasteRecord.submitted_by_user
                                                ?.name || '-'
                                        }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">
                                        Disetujui / ditolak oleh
                                    </p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            wasteRecord.approved_by_user
                                                ?.name || '-'
                                        }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium">Waktu keputusan</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            formatDate(wasteRecord.approved_at)
                                        }}
                                    </p>
                                </div>
                                <div class="sm:col-span-2">
                                    <p class="font-medium">
                                        Catatan persetujuan
                                    </p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{ wasteRecord.approval_notes || '-' }}
                                    </p>
                                </div>
                                <div class="sm:col-span-2">
                                    <p class="font-medium">Alasan penolakan</p>
                                    <p
                                        class="text-slate-600 dark:text-slate-300"
                                    >
                                        {{
                                            wasteRecord.rejection_reason || '-'
                                        }}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </section>

                <Card
                    v-if="
                        wasteRecord.status === 'pending_review' &&
                        (canApprove || canReject)
                    "
                    class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-sky-50/16 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-sky-950/14 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                >
                    <CardHeader>
                        <CardTitle>Keputusan</CardTitle>
                    </CardHeader>
                    <CardContent class="grid gap-6 lg:grid-cols-2">
                        <div
                            v-if="canApprove"
                            class="space-y-4 rounded-xl border border-slate-200/80 bg-white/75 p-4 dark:border-slate-800/80 dark:bg-slate-950/60"
                        >
                            <div class="space-y-1">
                                <h3 class="font-medium text-foreground">
                                    Setujui catatan
                                </h3>
                            </div>
                            <div class="space-y-2">
                                <Label for="approval_notes"
                                    >Catatan (opsional)</Label
                                >
                                <Textarea
                                    id="approval_notes"
                                    v-model="reviewForm.approval_notes"
                                    rows="4"
                                    placeholder="Tambahkan catatan persetujuan bila diperlukan."
                                />
                            </div>
                            <Button
                                :disabled="reviewForm.processing"
                                @click="approveRecord"
                            >
                                <LoaderCircle
                                    v-if="reviewForm.processing"
                                    class="mr-2 h-4 w-4 animate-spin"
                                />
                                Setujui catatan
                            </Button>
                        </div>

                        <div
                            v-if="canReject"
                            class="space-y-4 rounded-xl border border-slate-200/80 bg-white/75 p-4 dark:border-slate-800/80 dark:bg-slate-950/60"
                        >
                            <div class="space-y-1">
                                <h3 class="font-medium text-foreground">
                                    Tolak dan minta perbaikan
                                </h3>
                            </div>

                            <Alert
                                v-if="reviewForm.errors.rejection_reason"
                                variant="destructive"
                            >
                                <AlertCircle class="h-4 w-4" />
                                <AlertTitle
                                    >Alasan penolakan belum valid</AlertTitle
                                >
                                <AlertDescription>
                                    {{ reviewForm.errors.rejection_reason }}
                                </AlertDescription>
                            </Alert>

                            <div class="space-y-2">
                                <Label for="rejection_reason"
                                    >Alasan penolakan (min. 10 karakter)</Label
                                >
                                <Textarea
                                    id="rejection_reason"
                                    v-model="reviewForm.rejection_reason"
                                    rows="4"
                                    placeholder="Jelaskan apa yang perlu diperbaiki sebelum catatan dapat diajukan kembali."
                                />
                            </div>
                            <Button
                                variant="destructive"
                                :disabled="
                                    reviewForm.processing ||
                                    reviewForm.rejection_reason.trim().length <
                                        10
                                "
                                @click="rejectRecord"
                            >
                                <LoaderCircle
                                    v-if="reviewForm.processing"
                                    class="mr-2 h-4 w-4 animate-spin"
                                />
                                Tolak dan minta perbaikan
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card
                    class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-emerald-50/16 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-emerald-950/14 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                >
                    <CardHeader>
                        <CardTitle>Catatan internal</CardTitle>
                    </CardHeader>
                    <CardContent
                        class="grid gap-4 text-sm text-slate-900 lg:grid-cols-2 dark:text-slate-100"
                    >
                        <div>
                            <p class="font-medium">Catatan internal</p>
                            <p
                                class="mt-1 leading-6 text-slate-600 dark:text-slate-300"
                            >
                                {{ wasteRecord.notes || '-' }}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card
                    class="overflow-hidden rounded-[30px] border-slate-200/70 bg-linear-to-br from-white via-slate-50/60 to-slate-100/45 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.35)] dark:border-slate-800/80 dark:from-slate-950 dark:via-slate-900 dark:to-slate-800/70 dark:shadow-[0_24px_60px_-36px_rgba(2,6,23,0.9)]"
                >
                    <CardHeader>
                        <CardTitle>Riwayat pengangkutan</CardTitle>
                    </CardHeader>
                    <CardContent
                        class="space-y-3 text-sm text-slate-900 dark:text-slate-100"
                    >
                        <div
                            v-if="!wasteRecord.hauling_history?.length"
                            class="text-slate-600 dark:text-slate-300"
                        >
                            Belum ada pengajuan pengangkutan untuk catatan ini.
                        </div>
                        <div
                            v-for="hauling in wasteRecord.hauling_history"
                            :key="hauling.id"
                            class="rounded-2xl border border-slate-200/70 bg-white/70 p-4 shadow-sm shadow-slate-100/70 dark:border-slate-800/80 dark:bg-slate-950/60 dark:shadow-none"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="font-medium">
                                    {{ hauling.hauling_number }}
                                </div>
                                <div class="text-slate-500 dark:text-slate-400">
                                    {{ hauling.status_label }}
                                </div>
                            </div>
                            <div
                                class="mt-2 text-slate-600 dark:text-slate-300"
                            >
                                {{ displayDay(hauling.hauling_date) }} &bull;
                                {{
                                    displayQuantity(
                                        hauling.quantity,
                                        hauling.unit,
                                    )
                                }}
                            </div>
                            <div
                                v-if="hauling.notes"
                                class="mt-1 text-slate-600 dark:text-slate-300"
                            >
                                {{ hauling.notes }}
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
        <GeoHistory /><ActivityTimeline id="riwayat-batch" journey
    /></WasteManagementLayout>
</template>
