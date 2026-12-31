<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, computed, ref, watch } from 'vue';
import { index as haulingsIndex } from '@/actions/App/Http/Controllers/WasteManagement/WasteHaulingsController';
import InputError from '@/components/InputError.vue';
import Link from '@/components/OrganizationLink.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import PlanCalendar from '@/components/waste-management/PlanCalendar.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { displayDay, formatLocalDate } from '@/lib/date';
import {
    availablePlanRecords,
    availablePlanWasteTypes,
    haulingPlanStatus,
    matchingPlanTypes,
    remainingAfterPlan,
    planRecordsForType,
    planRecordsForDateRange,
    planQuantityError,
} from '@/lib/hauling-plan';
import { allocate } from '@/lib/operations';
import { totals } from '@/lib/schedule';
import { index, show, store } from '@/routes/waste-management/hauling-plans';
import type { HaulingPlan, HaulingPlanRecord } from '@/types/hauling-plan';

const props = defineProps<{
    plansEnabled: boolean;
    canCreatePlan: boolean;
    scheduleEnabled?: boolean;
    today: string;
    plans: HaulingPlan[];
    records: HaulingPlanRecord[];
}>();
const page = usePage();
const calendarRef = ref<InstanceType<typeof PlanCalendar>>();
const showingHistory = computed(
    () =>
        new URL(page.url, 'https://local.invalid').searchParams.get('view') ===
        'history',
);
const visiblePlans = computed(() =>
    props.plans.filter((plan) =>
        showingHistory.value
            ? plan.status !== 'pending_approval'
            : plan.status === 'pending_approval',
    ),
);

const { scopedUrl } = useOrganizationContext();
const { hasPermission } = usePermissions();
const selectableRecords = computed(() => availablePlanRecords(props.records));
const preselectedRecordId = new URL(
    page.url,
    'https://local.invalid',
).searchParams.get('waste_record');
const preselectedRecord = selectableRecords.value.find(
    (record) => record.id === preselectedRecordId,
);
const startDate = ref('');
const endDate = ref('');
const pendingStart = ref('');
const pendingEnd = ref('');
const filtersChanged = computed(
    () =>
        pendingStart.value !== startDate.value ||
        pendingEnd.value !== endDate.value,
);
const reviewing = ref(false);
const pendingInvalid = computed(
    () =>
        !!pendingStart.value &&
        !!pendingEnd.value &&
        pendingStart.value > pendingEnd.value,
);
const invalidDateRange = computed(
    () =>
        !!startDate.value && !!endDate.value && startDate.value > endDate.value,
);
const selectedWasteTypeId = ref(preselectedRecord?.waste_type_id ?? '');
const periodRecords = computed(() =>
    planRecordsForDateRange(
        selectableRecords.value,
        startDate.value,
        endDate.value,
    ),
);
const wasteTypes = computed(() => availablePlanWasteTypes(periodRecords.value));
const search = ref('');
const visibleTypes = computed(() =>
    matchingPlanTypes(wasteTypes.value, periodRecords.value, search.value),
);
const dialog = ref<HTMLDialogElement>();
const filteredRecords = computed(() =>
    planRecordsForType(periodRecords.value, selectedWasteTypeId.value)
        .slice()
        .sort((a, b) =>
            (a.expiry_date || '9999').localeCompare(b.expiry_date || '9999'),
        ),
);
type PlanItem = { waste_record_id: string; quantity: string | number };
const form = useForm({
    items: (preselectedRecord
        ? [{ waste_record_id: preselectedRecord.id, quantity: '' }]
        : []) as PlanItem[],
    planned_date: props.today || formatLocalDate(),
    notes: '',
});
function clearSelection(): void {
    form.items = [];
    capacity.value = '';
    form.clearErrors();
}
function guardTypeChange(event: Event, typeId: string): void {
    if (
        typeId !== selectedWasteTypeId.value &&
        form.items.length &&
        !window.confirm(
            'Ganti jenis limbah? ' +
                form.items.length +
                ' catatan terpilih dan jumlahnya akan dihapus dari rencana.',
        )
    )
        event.preventDefault();
}
function resetFilters(): void {
    pendingStart.value = startDate.value;
    pendingEnd.value = endDate.value;
}
function applyDateRange(): void {
    if (form.processing || pendingInvalid.value) return;
    const eligible = planRecordsForDateRange(
        selectableRecords.value,
        pendingStart.value,
        pendingEnd.value,
    );
    const ids = new Set(eligible.map((r) => r.id));
    const retained = form.items.filter((item) => ids.has(item.waste_record_id));
    const removed = form.items.length - retained.length;
    if (
        removed &&
        !window.confirm(
            removed +
                ' catatan di luar rentang akan dilepas beserta jumlahnya. ' +
                retained.length +
                ' catatan tetap dipilih. Terapkan filter?',
        )
    ) {
        resetFilters();
        return;
    }
    startDate.value = pendingStart.value;
    endDate.value = pendingEnd.value;
    if (removed) {
        form.items = retained;
        form.clearErrors();
    }
    if (!eligible.some((r) => r.waste_type_id === selectedWasteTypeId.value))
        selectedWasteTypeId.value = '';
}
watch(selectedWasteTypeId, clearSelection, { flush: 'sync' });
const selectedItems = computed(() =>
    form.items.map((item) => {
        const record = filteredRecords.value.find(
            (record) => record.id === item.waste_record_id,
        );
        return {
            item,
            record,
            error: planQuantityError(item.quantity, record),
        };
    }),
);
const capacity = ref<number | string>('');
const preferred = computed(
    () =>
        periodRecords.value
            .filter(
                (r) =>
                    r.available_quantity > 0 &&
                    r.waste_type_id === selectedWasteTypeId.value,
            )
            .sort((a, b) =>
                (a.expiry_date || '9999').localeCompare(
                    b.expiry_date || '9999',
                ),
            )[0],
);
const suggested = computed(() => {
    const start =
        [props.today, preferred.value?.date ?? ''].sort().pop() || props.today;
    for (let i = 0; i < 31; i++) {
        const day = new Date(
            new Date(start + 'T00:00:00Z').getTime() + i * 86400000,
        )
            .toISOString()
            .slice(0, 10);
        if (
            preferred.value?.expiry_date &&
            day > preferred.value.expiry_date.slice(0, 10)
        )
            return start;
        if (
            !props.plans.some(
                (p) =>
                    p.planned_date === day &&
                    ['approved', 'pending_approval'].includes(p.status),
            )
        )
            return day;
    }
    return start;
});
const collisions = computed(
    () =>
        props.plans.filter(
            (p) =>
                p.planned_date === form.planned_date &&
                ['approved', 'pending_approval'].includes(p.status),
        ).length,
);
const vehicleUnit = computed(
    () =>
        selectedItems.value[0]?.record?.unit ||
        filteredRecords.value[0]?.unit ||
        preferred.value?.unit,
);
const mixedUnits = computed(() =>
    selectedItems.value.some((i) => i.record?.unit !== vehicleUnit.value),
);
const overload = computed(
    () =>
        capacity.value !== '' &&
        (!(Number(capacity.value) > 0) ||
            selectedItems.value.some(
                (i) => i.record?.unit !== vehicleUnit.value,
            ) ||
            form.items.reduce(
                (s, i) => s + Math.round(Number(i.quantity) * 100),
                0,
            ) > Math.round(Number(capacity.value) * 100)),
);
function recommend() {
    if (
        form.items.length &&
        !window.confirm(
            'Ganti pilihan dengan alokasi berdasarkan batas simpan?',
        )
    )
        return;
    if (!selectedWasteTypeId.value && preferred.value)
        selectedWasteTypeId.value = preferred.value.waste_type_id;
    const unit = vehicleUnit.value;
    if (!unit) return;
    form.items = allocate(
        filteredRecords.value.filter(
            (r) => !r.date || r.date.slice(0, 10) <= form.planned_date,
        ),
        unit,
        capacity.value === ''
            ? Number.MAX_SAFE_INTEGER
            : Number(capacity.value),
    );
}
const canSubmit = computed(
    () =>
        !form.processing &&
        !!form.planned_date &&
        !invalidDateRange.value &&
        !filtersChanged.value &&
        !overload.value &&
        !mixedUnits.value &&
        form.items.length > 0 &&
        form.items.length <= 50 &&
        new Set(form.items.map((item) => item.waste_record_id)).size ===
            form.items.length &&
        selectedItems.value.every(({ error }) => !error),
);
function toggleRecord(recordId: string): void {
    if (form.processing) return;
    const existing = form.items.findIndex(
        (item) => item.waste_record_id === recordId,
    );
    if (existing >= 0) {
        form.items.splice(existing, 1);
    } else if (
        form.items.length < 50 &&
        filteredRecords.value.some((record) => record.id === recordId)
    ) {
        form.items.push({ waste_record_id: recordId, quantity: '' });
    }
    form.clearErrors();
}
function fieldError(
    index: number,
    field: 'quantity' | 'waste_record_id',
): string | undefined {
    return (form.errors as Record<string, string | undefined>)[
        `items.${index}.${field}`
    ];
}
const flash = computed(
    () => page.props.flash as { success?: string; error?: string } | undefined,
);
const quantity = (value: number) =>
    value.toLocaleString('id-ID', { maximumFractionDigits: 2 });
let submissionKey: string | undefined;
let submissionFingerprint: string | undefined;
const planDateLabel = computed(() =>
    form.planned_date
        ? new Date(form.planned_date + 'T12:00:00').toLocaleDateString(
              'id-ID',
              { day: 'numeric', month: 'long', year: 'numeric' },
          )
        : 'Pilih tanggal',
);
function review(enabled: boolean): void {
    reviewing.value = enabled;
    if (dialog.value) dialog.value.scrollTop = 0;
}
function openPlan(day: string) {
    if (!props.canCreatePlan) return;
    if (
        form.planned_date !== day &&
        (form.items.length || form.notes) &&
        !window.confirm(
            'Mulai baru pada tanggal ini? Pilih Batal untuk melanjutkan draf sebelumnya.',
        )
    ) {
        dialog.value?.showModal();
        return;
    }
    if (form.planned_date !== day) {
        clearSelection();
        form.notes = '';
    }
    review(false);
    form.planned_date = day;
    dialog.value?.showModal();
}
onMounted(() => {
    if (preselectedRecord || form.hasErrors) openPlan(form.planned_date);
});
const totalLabel = computed(() =>
    totals(
        selectedItems.value.map(({ item, record }) => ({
            unit: record?.unit ?? '',
            quantity: Number(item.quantity) || 0,
        })),
    ),
);
function submit(): void {
    if (!canSubmit.value) return;
    const fingerprint = JSON.stringify({
        items: form.items,
        planned_date: form.planned_date,
        notes: form.notes,
    });
    if (!submissionKey || submissionFingerprint !== fingerprint) {
        submissionKey = crypto.randomUUID();
        submissionFingerprint = fingerprint;
    }
    form.post(scopedUrl(store.url({ query: { calendar: 1 } })), {
        preserveScroll: true,
        headers: { 'Idempotency-Key': submissionKey },
        onError: () => {
            review(false);
            submissionKey = undefined;
            submissionFingerprint = undefined;
        },
        onSuccess: () => {
            review(false);
            if (!flash.value?.error) {
                submissionKey = undefined;
                submissionFingerprint = undefined;
                clearSelection();
                form.notes = '';
                search.value = '';
                calendarRef.value?.select(form.planned_date);
                dialog.value?.close();
            }
        },
    });
}
</script>

<template>
    <WasteManagementLayout
        :title="canCreatePlan ? 'Rencana Angkut' : 'Jadwal angkut'"
        :breadcrumbs="[
            {
                title: canCreatePlan ? 'Rencana Angkut' : 'Jadwal angkut',
                href: index.url(),
            },
        ]"
    >
        <Head
            :title="
                showingHistory
                    ? 'Riwayat Rencana Angkut'
                    : canCreatePlan
                      ? 'Rencana Angkut'
                      : 'Jadwal angkut'
            "
        />
        <div class="min-w-0 space-y-4 p-4">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    :title="
                        showingHistory
                            ? 'Riwayat rencana angkut'
                            : canCreatePlan
                              ? 'Rencana angkut'
                              : 'Jadwal angkut'
                    "
                />
                <Button
                    v-if="
                        hasPermission('waste_hauling.view_all') ||
                        hasPermission('waste_hauling.view_own')
                    "
                    as-child
                    variant="outline"
                    ><Link :href="haulingsIndex.url()"
                        >Pengangkutan limbah</Link
                    ></Button
                >
            </div>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline"
                    ><Link
                        :href="
                            showingHistory
                                ? index.url()
                                : index.url({ query: { view: 'history' } })
                        "
                        >{{
                            showingHistory
                                ? 'Kembali ke rencana menunggu'
                                : 'Riwayat rencana'
                        }}</Link
                    ></Button
                >
            </div>
            <p class="rounded-lg border bg-muted/40 p-4 text-sm leading-6">
                Saldo berkurang setelah realisasi disetujui supervisor.
            </p>
            <p
                v-if="flash?.success"
                role="status"
                class="text-sm text-emerald-700 dark:text-emerald-300"
            >
                {{ flash.success }}
            </p>
            <p
                v-if="flash?.error"
                role="alert"
                class="text-sm text-destructive"
            >
                {{ flash.error }}
            </p>
            <p
                v-if="
                    canCreatePlan && preselectedRecordId && !preselectedRecord
                "
                role="status"
                class="rounded-lg border bg-muted/40 p-4 text-sm"
            >
                Catatan yang dipilih tidak tersedia untuk rencana baru. Periksa
                alokasi dan hak akses pada catatan.
            </p>
            <PlanCalendar
                ref="calendarRef"
                :schedule-enabled="scheduleEnabled"
                v-if="!showingHistory && plansEnabled"
                :plans="plans"
                :today="today"
                :can-create="canCreatePlan"
                @add="openPlan"
            />
            <dialog
                ref="dialog"
                v-if="plansEnabled && canCreatePlan"
                aria-label="Buat rencana angkut"
                class="m-auto max-h-[95dvh] w-full max-w-3xl overflow-y-auto rounded-xl bg-background text-foreground backdrop:bg-slate-950/50"
                @cancel="form.processing && $event.preventDefault()"
            >
                <Card
                    ><div
                        class="sticky top-0 z-10 flex items-center justify-between border-b bg-card px-5 py-2"
                    >
                        <strong>Rencana · {{ planDateLabel }}</strong
                        ><Button
                            variant="outline"
                            type="button"
                            class="h-11"
                            :disabled="form.processing"
                            @click="dialog?.close()"
                            >Tutup</Button
                        >
                    </div>
                    <CardHeader
                        ><CardTitle>{{
                            reviewing
                                ? 'Tinjau rencana angkut'
                                : 'Buat rencana angkut'
                        }}</CardTitle
                        ><CardDescription
                            >Saldo berkurang setelah realisasi
                            disetujui.</CardDescription
                        ></CardHeader
                    >
                    <CardContent>
                        <section
                            v-if="reviewing"
                            class="space-y-4 text-sm"
                            aria-live="polite"
                            aria-label="Ringkasan pengajuan"
                        >
                            <div
                                class="rounded-lg bg-teal-50 p-4 dark:bg-teal-950/40"
                            >
                                <p class="font-semibold">
                                    {{ planDateLabel }} ·
                                    {{ form.items.length }} catatan
                                </p>
                                <p class="mt-1 text-xl font-semibold">
                                    {{ totalLabel }}
                                </p>
                                <p v-if="form.notes" class="mt-2 wrap-anywhere">
                                    {{ form.notes }}
                                </p>
                            </div>
                            <ul class="divide-y rounded-lg border px-3">
                                <li
                                    v-for="{
                                        item,
                                        record,
                                        error,
                                    } in selectedItems"
                                    :key="item.waste_record_id"
                                    class="space-y-1 py-3"
                                >
                                    <div
                                        class="flex flex-wrap justify-between gap-2"
                                    >
                                        <strong class="wrap-anywhere">{{
                                            record?.record_number ||
                                            'Catatan tidak tersedia'
                                        }}</strong
                                        ><span>{{
                                            record?.source ||
                                            'Sumber belum tercatat'
                                        }}</span
                                        ><b
                                            >{{
                                                quantity(Number(item.quantity))
                                            }}
                                            {{ record?.unit }}</b
                                        >
                                    </div>
                                    <p
                                        v-if="error"
                                        role="alert"
                                        class="text-destructive"
                                    >
                                        {{ error }}
                                    </p>
                                    <template v-else-if="record">
                                        <p>
                                            <span v-if="record.waste_type?.name"
                                                >{{
                                                    record.waste_type.name
                                                }}
                                                · </span
                                            >Setelah diajukan,
                                            {{
                                                quantity(
                                                    remainingAfterPlan(
                                                        record.available_quantity,
                                                        item.quantity,
                                                    ),
                                                )
                                            }}
                                            {{ record.unit }} masih bisa
                                            direncanakan.
                                        </p>
                                        <p
                                            v-if="record.expiry_date"
                                            :class="
                                                record.expiry_date <
                                                form.planned_date
                                                    ? 'font-medium text-amber-800 dark:text-amber-300'
                                                    : 'text-muted-foreground'
                                            "
                                        >
                                            {{
                                                record.expiry_date <
                                                form.planned_date
                                                    ? 'Jadwal melewati batas simpan'
                                                    : 'Batas simpan'
                                            }}
                                            {{ displayDay(record.expiry_date) }}
                                        </p>
                                    </template>
                                </li>
                            </ul>
                            <div
                                class="sticky bottom-0 flex flex-wrap justify-between gap-3 border-t bg-card py-3"
                            >
                                <Button
                                    variant="outline"
                                    class="min-h-11"
                                    type="button"
                                    :disabled="form.processing"
                                    @click="review(false)"
                                    >Ubah isian</Button
                                >
                                <Button
                                    type="button"
                                    class="min-h-11"
                                    :disabled="!canSubmit"
                                    @click="submit"
                                    >{{
                                        form.processing
                                            ? 'Mengajukan…'
                                            : 'Ajukan rencana'
                                    }}</Button
                                >
                            </div>
                        </section>
                        <form
                            v-else
                            class="grid gap-5 md:grid-cols-2"
                            @submit.prevent="canSubmit && review(true)"
                        >
                            <p
                                v-if="flash?.error"
                                class="text-destructive md:col-span-2"
                                role="alert"
                            >
                                {{ flash.error }}
                            </p>
                            <div class="space-y-2 md:col-span-2">
                                <Label for="planned-date">Tanggal angkut</Label
                                ><Input
                                    id="planned-date"
                                    v-model="form.planned_date"
                                    :disabled="form.processing"
                                    type="date"
                                    required
                                    class="h-11"
                                /><InputError
                                    :message="form.errors.planned_date"
                                />
                            </div>

                            <details
                                class="min-w-0 md:col-span-2"
                                :open="
                                    !!startDate || !!endDate || filtersChanged
                                "
                            >
                                <summary
                                    class="min-h-11 cursor-pointer py-2 text-sm font-medium"
                                >
                                    Filter tanggal limbah masuk
                                </summary>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="space-y-2">
                                        <Label for="plan-start"
                                            >Limbah masuk sejak</Label
                                        >
                                        <Input
                                            id="plan-start"
                                            v-model="pendingStart"
                                            type="date"
                                            :disabled="form.processing"
                                            class="h-11"
                                        />
                                    </div>
                                    <div class="space-y-2">
                                        <Label for="plan-end"
                                            >Limbah masuk sampai</Label
                                        >
                                        <Input
                                            id="plan-end"
                                            v-model="pendingEnd"
                                            type="date"
                                            :disabled="form.processing"
                                            class="h-11"
                                            :min="pendingStart || undefined"
                                        />
                                    </div>
                                    <p
                                        v-if="pendingInvalid"
                                        class="text-sm text-destructive md:col-span-2"
                                        role="alert"
                                    >
                                        Tanggal akhir tidak boleh sebelum
                                        tanggal awal.
                                    </p>
                                    <p
                                        v-else
                                        class="text-sm text-muted-foreground md:col-span-2"
                                    >
                                        Semua tanggal jika kosong.
                                        <InfoHint label="filter tanggal masuk"
                                            >Rentang tanggal menyaring catatan
                                            masuk yang masih tersedia. Kosongkan
                                            untuk melihat semua
                                            tanggal.</InfoHint
                                        >
                                    </p>
                                    <div
                                        class="flex flex-wrap items-center gap-2 sm:col-span-2"
                                    >
                                        <Button
                                            type="button"
                                            class="h-11"
                                            :disabled="
                                                !filtersChanged ||
                                                pendingInvalid ||
                                                form.processing
                                            "
                                            @click="applyDateRange"
                                            >Terapkan filter</Button
                                        >
                                        <Button
                                            v-if="filtersChanged"
                                            type="button"
                                            variant="outline"
                                            class="h-11"
                                            @click="resetFilters"
                                            >Batal</Button
                                        >
                                    </div>
                                </div>
                            </details>
                            <h3 class="font-semibold md:col-span-2">
                                1. Pilih catatan
                            </h3>
                            <div class="min-w-0 space-y-2">
                                <p
                                    v-if="search && !visibleTypes.length"
                                    class="text-sm text-muted-foreground"
                                    role="status"
                                >
                                    Tidak ada hasil. Ubah nama, kode, atau nomor
                                    catatan.
                                </p>
                                <Label for="plan-waste-type"
                                    >Jenis limbah</Label
                                >
                                <Input
                                    id="plan-waste-type"
                                    v-model="search"
                                    :disabled="
                                        form.processing || !wasteTypes.length
                                    "
                                    placeholder="Cari nama, kode, atau nomor catatan"
                                    class="h-11"
                                />
                                <div
                                    class="mt-2 max-h-40 overflow-auto rounded-lg border empty:hidden"
                                >
                                    <label
                                        v-for="type in visibleTypes"
                                        :key="type.id"
                                        class="flex min-h-11 cursor-pointer items-center gap-2 px-3 text-sm hover:bg-muted"
                                        ><input
                                            v-model="selectedWasteTypeId"
                                            name="plan-kind"
                                            @click="
                                                guardTypeChange($event, type.id)
                                            "
                                            type="radio"
                                            :disabled="form.processing"
                                            :value="type.id"
                                        />{{ type.label }}</label
                                    >
                                </div>

                                <p
                                    v-if="
                                        !hasPermission('waste_hauling.view_all')
                                    "
                                    class="text-sm text-muted-foreground"
                                >
                                    Pengajuan memakai catatan Anda.
                                    <InfoHint label="pengajuan rencana"
                                        >Pengajuan memakai catatan Anda. Buka
                                        jadwal yang disetujui untuk
                                        realisasi.</InfoHint
                                    >
                                </p>
                                <p
                                    v-if="
                                        !invalidDateRange &&
                                        !periodRecords.length
                                    "
                                    role="status"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{
                                        selectableRecords.length
                                            ? 'Tidak ada catatan tersedia pada rentang tanggal ini. Kosongkan atau ubah rentang tanggal.'
                                            : 'Belum ada catatan yang dapat Anda ajukan: catatan harus disetujui dan masih memiliki saldo untuk alokasi baru.'
                                    }}
                                </p>
                            </div>
                            <fieldset
                                class="min-w-0 space-y-2"
                                :disabled="form.processing"
                            >
                                <legend class="text-sm font-medium">
                                    Catatan limbah
                                </legend>
                                <p class="text-sm text-muted-foreground">
                                    Maks. 50 catatan sejenis. Persetujuan dan
                                    realisasi per catatan.
                                </p>
                                <p
                                    v-if="!selectedWasteTypeId"
                                    class="text-sm text-muted-foreground"
                                >
                                    Pilih jenis limbah terlebih dahulu.
                                </p>
                                <div
                                    v-else
                                    class="max-h-64 space-y-2 overflow-y-auto rounded-md border p-3"
                                >
                                    <label
                                        v-for="record in filteredRecords"
                                        v-show="
                                            !search.trim() ||
                                            [
                                                record.record_number,
                                                record.waste_type?.name,
                                                record.waste_type?.code,
                                            ]
                                                .join(' ')
                                                .toLowerCase()
                                                .includes(
                                                    search.trim().toLowerCase(),
                                                )
                                        "
                                        :key="record.id"
                                        class="flex min-h-11 cursor-pointer items-start gap-3 rounded p-2 wrap-anywhere hover:bg-muted/50"
                                    >
                                        <input
                                            type="checkbox"
                                            class="mt-1 size-4 shrink-0"
                                            :checked="
                                                form.items.some(
                                                    (item) =>
                                                        item.waste_record_id ===
                                                        record.id,
                                                )
                                            "
                                            :disabled="
                                                form.processing ||
                                                (form.items.length >= 50 &&
                                                    !form.items.some(
                                                        (item) =>
                                                            item.waste_record_id ===
                                                            record.id,
                                                    ))
                                            "
                                            @change="toggleRecord(record.id)"
                                        />
                                        <span class="text-sm"
                                            >{{ record.record_number }} ·
                                            {{
                                                record.source ||
                                                'Sumber belum tercatat'
                                            }}
                                            · masuk
                                            {{ displayDay(record.date) }}
                                            <span v-if="record.expiry_date"
                                                >· Batas
                                                {{
                                                    displayDay(
                                                        record.expiry_date,
                                                    )
                                                }}</span
                                            >
                                            &bull; tersedia
                                            {{
                                                quantity(
                                                    record.available_quantity,
                                                )
                                            }}
                                            {{ record.unit }}</span
                                        >
                                    </label>
                                </div>
                                <h3 class="font-semibold md:col-span-2">
                                    2. Tentukan jumlah
                                </h3>
                                <details
                                    v-if="selectedWasteTypeId && preferred"
                                    class="rounded-lg border p-3 text-sm md:col-span-2"
                                >
                                    <summary
                                        class="min-h-11 cursor-pointer font-semibold"
                                    >
                                        Pilihan lanjutan · Kapasitas dan
                                        pemilihan otomatis
                                    </summary>
                                    <strong
                                        >Prioritas batas simpan ·
                                        {{ preferred.record_number }}</strong
                                    >
                                    <p>
                                        {{ preferred.waste_type?.name }} ·
                                        {{ preferred.available_quantity }}
                                        {{ preferred.unit }} ·
                                        {{
                                            displayDay(preferred.expiry_date) ||
                                            'Tanpa batas'
                                        }}
                                    </p>
                                    <p
                                        v-if="
                                            suggested &&
                                            suggested !== form.planned_date
                                        "
                                    >
                                        Saran berdasarkan batas simpan dan
                                        ketersediaan jadwal.
                                        <button
                                            type="button"
                                            class="min-h-11 underline"
                                            @click="
                                                form.planned_date = suggested
                                            "
                                        >
                                            Pakai tanggal saran ·
                                            {{ displayDay(suggested) }}
                                        </button>
                                    </p>
                                    <label class="block"
                                        >Kapasitas kendaraan ({{ vehicleUnit }},
                                        opsional)<input
                                            v-model="capacity"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            placeholder="Tanpa batas kapasitas"
                                            class="mt-1 block h-11 w-full rounded-md border bg-background px-3"
                                    /></label>
                                    <Button
                                        type="button"
                                        :disabled="filtersChanged"
                                        @click="recommend"
                                        >Pilih otomatis berdasarkan batas
                                        simpan</Button
                                    >
                                    <p class="text-xs">
                                        Maksimal 50 catatan sejenis dengan
                                        satuan sama. Pilihan bisa diubah.
                                    </p>
                                </details>

                                <InputError :message="form.errors.items" />
                                <p
                                    class="text-sm text-muted-foreground"
                                    role="status"
                                >
                                    {{ form.items.length }} catatan dipilih.
                                    {{ totalLabel }}
                                </p>
                            </fieldset>
                            <div
                                v-for="(
                                    { item, record, error }, itemIndex
                                ) in selectedItems"
                                :key="item.waste_record_id"
                                class="min-w-0 space-y-2 rounded-md border p-3 wrap-anywhere md:col-span-2"
                            >
                                <Label
                                    :for="`plan-quantity-${item.waste_record_id}`"
                                    >Jumlah rencana
                                    {{
                                        record?.record_number ||
                                        'catatan tidak tersedia'
                                    }}
                                    {{
                                        record ? `(${record.unit})` : ''
                                    }}</Label
                                >
                                <Button
                                    v-if="record"
                                    class="my-2 h-11"
                                    type="button"
                                    variant="outline"
                                    :disabled="form.processing"
                                    @click="
                                        item.quantity =
                                            record.available_quantity
                                    "
                                    >Gunakan semua</Button
                                ><Input
                                    :id="`plan-quantity-${item.waste_record_id}`"
                                    v-model="item.quantity"
                                    inputmode="decimal"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    :max="record?.available_quantity"
                                    :disabled="form.processing"
                                    required
                                    class="h-11"
                                    :aria-invalid="
                                        !!error && item.quantity !== ''
                                    "
                                    :aria-describedby="`plan-error-${item.waste_record_id}`"
                                />
                                <InputError
                                    :message="
                                        fieldError(itemIndex, 'waste_record_id')
                                    "
                                />
                                <InputError
                                    :id="`plan-error-${item.waste_record_id}`"
                                    role="alert"
                                    :message="
                                        fieldError(itemIndex, 'quantity') ||
                                        (item.quantity !== '' ? error : '')
                                    "
                                />
                                <p
                                    v-if="record"
                                    class="text-sm text-muted-foreground"
                                >
                                    Saldo tercatat
                                    {{ quantity(record.remaining_quantity) }}
                                    {{ record.unit }} · tersedia untuk alokasi
                                    baru
                                    {{ quantity(record.available_quantity) }}
                                    {{ record.unit }}. Satuan tidak dikonversi
                                    otomatis.
                                </p>
                                <p
                                    v-if="record && !error"
                                    class="text-sm font-medium text-teal-800 dark:text-teal-300"
                                >
                                    Setelah diajukan,
                                    {{
                                        quantity(
                                            remainingAfterPlan(
                                                record.available_quantity,
                                                item.quantity,
                                            ),
                                        )
                                    }}
                                    {{ record.unit }} masih bisa direncanakan.
                                </p>
                                <Button
                                    type="button"
                                    class="min-h-11 max-w-full wrap-anywhere whitespace-normal"
                                    variant="outline"
                                    :disabled="form.processing"
                                    @click="toggleRecord(item.waste_record_id)"
                                    >Hapus pilihan
                                    {{ record?.record_number }}</Button
                                >
                            </div>
                            <div class="space-y-2 md:col-span-2">
                                <Label for="plan-notes">Catatan rencana</Label
                                ><Textarea
                                    id="plan-notes"
                                    v-model="form.notes"
                                    :disabled="form.processing"
                                    rows="3"
                                /><InputError :message="form.errors.notes" />
                            </div>
                            <p
                                v-if="collisions"
                                class="font-medium text-amber-800 dark:text-amber-300"
                            >
                                Ada {{ collisions }} rencana pada tanggal ini.
                                Pastikan kendaraan tersedia.
                            </p>
                            <p
                                v-if="overload"
                                role="alert"
                                class="text-destructive"
                            >
                                Sesuaikan jumlah dan satuan dengan kapasitas
                                kendaraan.
                            </p>

                            <div
                                class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t bg-card py-3 md:col-span-2"
                            >
                                <strong class="text-sm"
                                    >{{ form.items.length }} catatan ·
                                    {{ totalLabel || 'Belum dipilih' }}</strong
                                >
                                <Button
                                    class="min-h-11"
                                    type="submit"
                                    :disabled="!canSubmit"
                                    >3. Tinjau rencana</Button
                                >
                                <p
                                    v-if="mixedUnits"
                                    role="alert"
                                    class="w-full text-sm text-destructive"
                                >
                                    Pilih catatan dengan satuan yang sama. Buat
                                    rencana terpisah untuk satuan lain.
                                </p>
                                <p
                                    v-else-if="
                                        !canSubmit &&
                                        !filtersChanged &&
                                        selectableRecords.length &&
                                        !form.processing
                                    "
                                    class="w-full text-sm"
                                >
                                    {{
                                        !form.planned_date
                                            ? 'Pilih tanggal angkut.'
                                            : !form.items.length
                                              ? 'Pilih jenis dan catatan limbah.'
                                              : overload
                                                ? 'Periksa kapasitas kendaraan.'
                                                : 'Periksa jumlah setiap catatan.'
                                    }}
                                </p>
                                <p
                                    v-if="filtersChanged"
                                    class="w-full text-sm text-muted-foreground"
                                    role="status"
                                >
                                    Terapkan atau batalkan filter tanggal masuk
                                    sebelum meninjau.
                                </p>
                                <p
                                    v-if="!selectableRecords.length"
                                    class="mt-2 text-sm text-muted-foreground"
                                >
                                    Belum ada catatan limbah disetujui dengan
                                    saldo tersedia untuk alokasi baru.
                                </p>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </dialog>
            <section class="space-y-4" aria-labelledby="plan-list-title">
                <h2 id="plan-list-title" class="text-lg font-semibold">
                    {{
                        showingHistory
                            ? 'Riwayat rencana'
                            : 'Menunggu persetujuan'
                    }}
                    <span class="text-sm font-normal text-muted-foreground"
                        >({{ visiblePlans.length }})</span
                    >
                </h2>
                <p
                    v-if="!visiblePlans.length"
                    role="status"
                    class="rounded-lg border p-6 text-sm text-muted-foreground"
                >
                    {{
                        showingHistory
                            ? 'Belum ada riwayat rencana.'
                            : 'Tidak ada rencana yang menunggu persetujuan.'
                    }}
                </p>
                <div
                    v-else
                    class="overflow-x-auto rounded-lg border"
                    role="region"
                    aria-labelledby="plan-list-title"
                    tabindex="0"
                >
                    <table class="w-full min-w-[720px] text-sm">
                        <thead class="border-b bg-muted/40 text-left">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Nomor catatan
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Tanggal rencana
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-3 text-right font-medium"
                                >
                                    Jumlah
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Pembuat
                                </th>
                                <th
                                    v-if="showingHistory"
                                    scope="col"
                                    class="px-4 py-3 font-medium"
                                >
                                    Status
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="plan in visiblePlans" :key="plan.id">
                                <td class="px-4 py-3 font-medium">
                                    <Link
                                        :href="show.url(plan.id)"
                                        class="underline underline-offset-4"
                                        >{{ plan.record_number }}</Link
                                    >
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    {{ displayDay(plan.planned_date) }}
                                    <span
                                        v-if="plan.claim"
                                        class="block text-xs"
                                        >Petugas ·
                                        {{
                                            plan.claim.owner ?? 'Tidak tersedia'
                                        }}</span
                                    >
                                    <span
                                        v-else-if="
                                            plan.claim_required &&
                                            plan.status === 'approved' &&
                                            plan.remaining_plan_quantity > 0
                                        "
                                        class="block text-xs"
                                        >Belum diambil</span
                                    >
                                </td>
                                <td
                                    class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                                >
                                    {{ quantity(plan.quantity) }}
                                    {{ plan.unit }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ plan.created_by?.name ?? '-' }}
                                </td>
                                <td v-if="showingHistory" class="px-4 py-3">
                                    {{ haulingPlanStatus(plan.status) }}
                                </td>
                                <td class="px-4 py-3">
                                    <Button as-child size="sm" variant="outline"
                                        ><Link :href="show.url(plan.id)">{{
                                            showingHistory
                                                ? 'Lihat detail'
                                                : 'Tinjau'
                                        }}</Link></Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </WasteManagementLayout>
</template>
