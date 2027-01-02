<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { AlertCircle, CircleCheck } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import WasteHaulingsController from '@/actions/App/Http/Controllers/WasteManagement/WasteHaulingsController';
import Link from '@/components/OrganizationLink.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import ActivityTimeline from '@/components/waste-management/ActivityTimeline.vue';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import ExpiryBadge from '@/components/waste-management/ExpiryBadge.vue';
import GeoHistory from '@/components/waste-management/GeoHistory.vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { displayDay } from '@/lib/date';
import { displayQuantity } from '@/lib/quantity';
import { show as showPlan } from '@/routes/waste-management/hauling-plans';
import type { BreadcrumbItem } from '@/types';

interface HaulingItem {
    metadata_available?: boolean;
    record_kind?: string;
    waste_hauling_plan_id?: string | null;
    can_view_plan?: boolean;
    vendor_name?: string | null;
    vehicle_number?: string | null;
    driver_name?: string | null;
    document_number?: string | null;
    destination?: string | null;
    receiver?: string | null;
    has_attachment?: boolean;
    id: string;
    hauling_number: string;
    hauling_date: string;
    quantity: number;
    unit: string;
    notes: string | null;
    status: string;
    status_label: string;
    submitted_at: string | null;
    approved_at: string | null;
    approval_notes: string | null;
    rejection_reason: string | null;
    created_by: { name: string } | null;
    submitted_by: { name: string } | null;
    approved_by: { name: string } | null;
}

interface RecordItem {
    id: string;
    record_number: string;
    expiry_date: string | null;
    quantity: number;
    unit: string;
    approved_hauled_quantity: number;
    remaining_quantity: number;
    operational_status_label: string;
    waste_type: {
        name: string | null;
        category: { name: string | null } | null;
    };
    hauling_history: HaulingItem[];
}

const props = defineProps<{
    hauling: HaulingItem;
    plansEnabled?: boolean;
    record: RecordItem;
    abilities: {
        can_approve: boolean;
        can_reject: boolean;
        can_cancel: boolean;
    };
}>();
const page = usePage();

const breadcrumbItems: BreadcrumbItem[] = [
    { title: 'Pengangkutan Limbah', href: WasteHaulingsController.index().url },
    {
        title: props.hauling.hauling_number,
        href: WasteHaulingsController.show(props.hauling.id).url,
    },
];

const approveForm = useForm({
    approval_notes: props.hauling.approval_notes ?? '',
});

const rejectForm = useForm({
    rejection_reason: props.hauling.rejection_reason ?? '',
});

const isPending = computed(() => props.hauling.status === 'pending_approval');
const statusMessage = ref<string | null>(null);
const errorMessage = ref<string | null>(null);
const flash = computed(
    () => page.props.flash as { success?: string; error?: string } | undefined,
);

function resetMessages(): void {
    statusMessage.value = null;
    errorMessage.value = null;
}

function formatDate(value: string | null): string {
    if (!value) {
        return '-';
    }

    return new Date(value).toLocaleString('id-ID', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function approve(): void {
    if (
        !window.confirm(
            'Setujui ' +
                'realisasi ' +
                props.hauling.hauling_number +
                ' · ' +
                props.hauling.quantity +
                ' ' +
                props.hauling.unit +
                '?',
        )
    )
        return;
    resetMessages();
    approveForm.post(
        scopedUrl(WasteHaulingsController.approve(props.hauling.id).url),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.success) {
                    statusMessage.value = flash.value.success;
                } else if (flash.value?.error) {
                    errorMessage.value = flash.value.error;
                } else {
                    statusMessage.value =
                        'Pengajuan pengangkutan berhasil diproses.';
                }
            },
            onError: () => {
                errorMessage.value =
                    'Pengajuan pengangkutan tidak dapat disetujui saat ini.';
            },
        },
    );
}

function reject(): void {
    if (
        !window.confirm(
            'Tolak ' +
                'realisasi ' +
                props.hauling.hauling_number +
                ' · ' +
                props.hauling.quantity +
                ' ' +
                props.hauling.unit +
                '?',
        )
    )
        return;
    resetMessages();
    rejectForm.post(
        scopedUrl(WasteHaulingsController.reject(props.hauling.id).url),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.success) {
                    statusMessage.value = flash.value.success;
                } else if (flash.value?.error) {
                    errorMessage.value = flash.value.error;
                } else {
                    statusMessage.value =
                        'Pengajuan pengangkutan berhasil ditolak.';
                }
            },
            onError: () => {
                errorMessage.value =
                    'Pengajuan pengangkutan tidak dapat ditolak saat ini.';
            },
        },
    );
}

function cancel(): void {
    resetMessages();
    useForm({}).post(
        scopedUrl(WasteHaulingsController.cancel(props.hauling.id).url),
        {
            preserveScroll: true,
            onSuccess: () => {
                if (flash.value?.success) {
                    statusMessage.value = flash.value.success;
                } else if (flash.value?.error) {
                    errorMessage.value = flash.value.error;
                } else {
                    statusMessage.value =
                        'Pengajuan pengangkutan berhasil dibatalkan.';
                }
            },
            onError: () => {
                errorMessage.value =
                    'Pengajuan pengangkutan tidak dapat dibatalkan saat ini.';
            },
        },
    );
}
const { scopedUrl } = useOrganizationContext();
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Detail Pengangkutan"
    >
        <Head :title="`${hauling.hauling_number} - Pengangkutan Limbah`" />

        <div class="min-w-0 space-y-4 p-4">
            <Heading title="Detail Pengangkutan" />
            <div class="space-y-2 rounded-lg border bg-muted/40 p-4 text-sm">
                <p v-if="hauling.record_kind === 'legacy_actual'">
                    Catatan lama tanpa rencana angkut.
                    <InfoHint label="catatan lama"
                        >Catatan tanpa tautan rencana (alur lama). Persetujuan
                        historis dipertahankan untuk saldo tercatat; status ini
                        sendiri bukan bukti verifikasi fisik.</InfoHint
                    >
                </p>
                <p v-else>
                    Saldo berkurang saat realisasi disetujui.
                    <InfoHint label="persetujuan realisasi"
                        >Persetujuan realisasi terpisah dari persetujuan rencana
                        dan mengurangi saldo tercatat.</InfoHint
                    >
                </p>
                <Link
                    v-if="
                        plansEnabled &&
                        hauling.can_view_plan &&
                        hauling.waste_hauling_plan_id
                    "
                    :href="showPlan.url(hauling.waste_hauling_plan_id)"
                    class="underline underline-offset-4"
                    >Buka rencana angkut terkait</Link
                >
            </div>

            <Alert
                v-if="statusMessage || flash?.success"
                class="border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100"
            >
                <CircleCheck class="h-4 w-4" />
                <AlertTitle>Aksi berhasil</AlertTitle>
                <AlertDescription>{{
                    statusMessage ?? flash?.success
                }}</AlertDescription>
            </Alert>

            <Alert v-if="errorMessage || flash?.error" variant="destructive">
                <AlertCircle class="h-4 w-4" />
                <AlertTitle>Aksi gagal</AlertTitle>
                <AlertDescription>{{
                    errorMessage ?? flash?.error
                }}</AlertDescription>
            </Alert>

            <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr]">
                <Card>
                    <CardHeader>
                        <CardTitle>{{ hauling.hauling_number }}</CardTitle>
                        <CardDescription>{{
                            hauling.status_label
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div>
                            <span class="text-muted-foreground"
                                >Tanggal aktual angkut:</span
                            >
                            {{ displayDay(hauling.hauling_date) }}
                        </div>
                        <div>
                            <span class="text-muted-foreground">Jumlah:</span>
                            {{
                                displayQuantity(hauling.quantity, hauling.unit)
                            }}
                        </div>
                        <div>
                            <span class="text-muted-foreground">Operator:</span>
                            {{ hauling.created_by?.name || '-' }}
                        </div>
                        <div>
                            <span class="text-muted-foreground">Diajukan:</span>
                            {{ formatDate(hauling.submitted_at) }}
                        </div>
                        <div>
                            <span class="text-muted-foreground"
                                >Diputuskan:</span
                            >
                            {{ formatDate(hauling.approved_at) }}
                        </div>
                        <div>
                            <span class="text-muted-foreground">Catatan:</span>
                            {{ hauling.notes || '-' }}
                        </div>
                        <div v-if="hauling.approval_notes">
                            <span class="text-muted-foreground"
                                >Catatan approval:</span
                            >
                            {{ hauling.approval_notes }}
                        </div>
                        <div v-if="hauling.rejection_reason">
                            <span class="text-muted-foreground"
                                >Alasan penolakan:</span
                            >
                            {{ hauling.rejection_reason }}
                        </div>

                        <section
                            v-if="hauling.metadata_available"
                            aria-label="Dokumen dan pelaksana pengangkutan"
                            class="space-y-3 border-t pt-3"
                            data-testid="hauling-operational-metadata"
                        >
                            <dl class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
                                <div>
                                    <dt class="text-muted-foreground">
                                        Vendor
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ hauling.vendor_name || '-' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Kendaraan
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ hauling.vehicle_number || '-' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Pengemudi
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ hauling.driver_name || '-' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Manifest / dokumen
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ hauling.document_number || '-' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Tujuan
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ hauling.destination || '-' }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        Penerima
                                    </dt>
                                    <dd class="font-medium break-words">
                                        {{ hauling.receiver || '-' }}
                                    </dd>
                                </div>
                            </dl>
                            <a
                                v-if="hauling.has_attachment"
                                :href="
                                    scopedUrl(
                                        WasteHaulingsController.attachment(
                                            hauling.id,
                                        ).url,
                                    )
                                "
                                class="inline-flex min-h-11 items-center py-2 text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2"
                                >Unduh bukti pengangkutan</a
                            >
                        </section></CardContent
                    >
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Ringkasan catatan limbah</CardTitle>
                        <CardDescription>{{
                            record.record_number
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div>
                            <span class="text-muted-foreground">Jenis:</span>
                            {{ record.waste_type.name || '-' }}
                        </div>
                        <div>
                            <span class="text-muted-foreground">Kategori:</span>
                            {{ record.waste_type.category?.name || '-' }}
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="text-muted-foreground"
                                >Masa simpan:</span
                            >
                            <ExpiryBadge
                                :expiry-date="record.expiry_date"
                                :remaining-quantity="record.remaining_quantity"
                                :simulated="
                                    record.hauling_history.some(
                                        (entry) =>
                                            entry.status === 'approved' &&
                                            entry.hauling_number.startsWith(
                                                'SIMULASI-',
                                            ),
                                    )
                                "
                                size="sm"
                            />
                        </div>
                        <div>
                            <span class="text-muted-foreground">Total:</span>
                            {{ displayQuantity(record.quantity, record.unit) }}
                        </div>
                        <div>
                            <span class="text-muted-foreground"
                                >Realisasi disetujui:</span
                            >
                            {{ record.approved_hauled_quantity }}
                            {{ record.unit }}
                        </div>
                        <div>
                            <span class="text-muted-foreground"
                                >Saldo tercatat:</span
                            >
                            {{ record.remaining_quantity }} {{ record.unit }}
                        </div>
                        <div>
                            <span class="text-muted-foreground"
                                >Status operasional:</span
                            >
                            {{ record.operational_status_label }}
                        </div>
                        <Button as-child variant="outline" size="sm">
                            <Link
                                :href="`/waste-management/records/${record.id}`"
                                >Buka catatan limbah</Link
                            >
                        </Button>
                    </CardContent>
                </Card>
            </div>

            <div
                v-if="
                    isPending && (abilities.can_approve || abilities.can_reject)
                "
                class="grid gap-6 lg:grid-cols-2"
            >
                <Card v-if="abilities.can_approve">
                    <CardHeader>
                        <CardTitle>Setujui realisasi</CardTitle>
                        <CardDescription
                            >Persetujuan realisasi mengurangi saldo tercatat.
                            Tinjau jumlah aktual dan bukti yang
                            tersedia.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="space-y-2">
                            <Label for="approval_notes">Catatan approval</Label>
                            <Textarea
                                id="approval_notes"
                                v-model="approveForm.approval_notes"
                                rows="4"
                            />
                            <p
                                v-if="approveForm.errors.approval_notes"
                                class="text-sm text-destructive"
                            >
                                {{ approveForm.errors.approval_notes }}
                            </p>
                        </div>
                        <Button
                            :disabled="approveForm.processing"
                            @click="approve"
                            >Setujui</Button
                        >
                    </CardContent>
                </Card>

                <Card v-if="abilities.can_reject">
                    <CardHeader>
                        <CardTitle>Tolak pengajuan</CardTitle>
                        <CardDescription
                            >Gunakan alasan yang jelas agar operator bisa
                            menindaklanjuti.</CardDescription
                        >
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="space-y-2">
                            <Label for="rejection_reason"
                                >Alasan penolakan</Label
                            >
                            <Textarea
                                id="rejection_reason"
                                v-model="rejectForm.rejection_reason"
                                rows="4"
                            />
                            <p
                                v-if="rejectForm.errors.rejection_reason"
                                class="text-sm text-destructive"
                            >
                                {{ rejectForm.errors.rejection_reason }}
                            </p>
                        </div>
                        <Button
                            :disabled="rejectForm.processing"
                            variant="destructive"
                            @click="reject"
                            >Tolak dan minta perbaikan</Button
                        >
                    </CardContent>
                </Card>
            </div>

            <Card v-if="abilities.can_cancel">
                <CardHeader>
                    <CardTitle>Batalkan pengajuan</CardTitle>
                    <CardDescription
                        >Hanya operator pemilik pengajuan yang bisa membatalkan
                        sebelum diputuskan.</CardDescription
                    >
                </CardHeader>
                <CardContent>
                    <Button
                        variant="outline"
                        :disabled="!isPending"
                        @click="cancel"
                        >Batalkan</Button
                    >
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Riwayat pengangkutan catatan ini</CardTitle>
                    <CardDescription>
                        <InfoHint label="riwayat pengangkutan"
                            >Daftar ini mencakup semua pengajuan angkut untuk
                            catatan limbah yang sama.</InfoHint
                        ></CardDescription
                    >
                </CardHeader>
                <CardContent class="space-y-3">
                    <div
                        v-for="history in record.hauling_history"
                        :key="history.id"
                        class="rounded-lg border p-4 text-sm"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="font-medium">
                                {{ history.hauling_number }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ history.status_label }}
                            </div>
                        </div>
                        <div class="mt-1 text-muted-foreground">
                            {{ displayDay(history.hauling_date) }}
                            &bull;
                            {{
                                displayQuantity(history.quantity, history.unit)
                            }}
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
        <GeoHistory /><ActivityTimeline
    /></WasteManagementLayout>
</template>
