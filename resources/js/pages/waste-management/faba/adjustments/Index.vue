<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
import FabaTransactionFilters from '@/components/waste-management/FabaTransactionFilters.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import {
    formatFabaDate,
    formatFabaMaterial,
    formatFabaMovementType,
    formatFabaStatus,
    matchesFabaTransaction,
} from '@/lib/faba';
import { displayQuantity } from '@/lib/quantity';
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    entries: Array<{
        id: string;
        display_number: string;
        transaction_date: string;
        material_type: string;
        movement_type: string;
        quantity: number;
        unit: string;
        note: string | null;
        period_label: string;
        approval_status: string;
        can_edit?: boolean;
    }>;
    filters: { materials: string[]; movementTypes: string[] };
}>();

const { hasPermission } = usePermissions();
const search = ref('');
const material = ref('all');
const movementType = ref('all');

const status = ref('all');
const hasFilters = computed(
    () =>
        status.value !== 'all' ||
        search.value !== '' ||
        movementType.value !== 'all' ||
        material.value !== 'all',
);
function resetFilters(): void {
    status.value = 'all';
    search.value = '';
    movementType.value = 'all';
    material.value = 'all';
}

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Koreksi Stok FABA',
        href: wasteManagementRoutes.faba.adjustments.index.url(),
    },
];

const filteredEntries = computed(() =>
    props.entries.filter((entry) => {
        return (
            (status.value === 'all' ||
                entry.approval_status === status.value) &&
            matchesFabaTransaction(entry, search.value, entry.note) &&
            (material.value === 'all' ||
                entry.material_type === material.value) &&
            (movementType.value === 'all' ||
                entry.movement_type === movementType.value)
        );
    }),
);

const totalQuantity = computed(() =>
    filteredEntries.value.reduce(
        (total, entry) => total + Number(entry.quantity),
        0,
    ),
);
const { scopedUrl } = useOrganizationContext();
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Koreksi Stok FABA"
    >
        <Head title="Koreksi Stok FABA" />
        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="space-y-4">
                <section class="space-y-4">
                    <div
                        class="grid gap-4"
                        :class="{
                            'lg:grid-cols-[minmax(0,1fr)_260px]': hasPermission(
                                'faba_adjustments.create',
                            ),
                        }"
                    >
                        <div class="space-y-4">
                            <div class="space-y-3">
                                <Heading title="Koreksi stok" />
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                <div
                                    class="wm-hero-stat-card wm-hero-stat-neutral"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Jumlah transaksi
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ filteredEntries.length }}
                                    </p>
                                </div>
                                <div
                                    class="wm-hero-stat-card wm-hero-stat-orange"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-orange-700 uppercase dark:text-orange-300"
                                    >
                                        Total koreksi masuk dan keluar
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ totalQuantity }}
                                    </p>
                                    <p
                                        class="text-sm text-slate-500 dark:text-slate-400"
                                    >
                                        ton
                                    </p>
                                </div>
                                <div
                                    class="wm-hero-stat-card wm-surface-subtle"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-slate-500 uppercase dark:text-slate-400"
                                    >
                                        Jenis material
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{
                                            new Set(
                                                filteredEntries.map(
                                                    (entry) =>
                                                        entry.material_type,
                                                ),
                                            ).size
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="hasPermission('faba_adjustments.create')"
                            class="flex flex-col justify-center gap-2"
                        >
                            <Button
                                class="w-full justify-between"
                                @click="
                                    router.get(
                                        scopedUrl(
                                            wasteManagementRoutes.faba.adjustments.create(),
                                        ),
                                    )
                                "
                            >
                                Tambah koreksi
                                <Plus class="h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                </section>

                <section class="space-y-4">
                    <FabaTransactionFilters
                        v-model:search="search"
                        v-model:material="material"
                        v-model:movement-type="movementType"
                        v-model:status="status"
                        :filters="filters"
                        placeholder="Nomor atau catatan"
                    />
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"
                    >
                        <span role="status"
                            >{{ filteredEntries.length }} dari
                            {{ entries.length }} transaksi</span
                        >
                        <Button
                            v-if="hasFilters"
                            variant="outline"
                            class="min-h-11"
                            @click="resetFilters"
                            >Atur ulang filter</Button
                        >
                    </div>
                    <div
                        v-if="filteredEntries.length === 0"
                        class="rounded-xl border border-dashed bg-card px-4 py-10 text-center text-sm text-muted-foreground"
                    >
                        {{
                            entries.length
                                ? 'Tidak ada transaksi yang cocok. Ubah atau hapus filter.'
                                : 'Belum ada transaksi.'
                        }}
                    </div>

                    <div
                        v-else
                        class="overflow-hidden rounded-xl border bg-card text-card-foreground shadow-sm"
                    >
                        <div
                            class="flex items-center justify-between border-b border-slate-200/80 bg-slate-50/90 px-5 py-4 dark:bg-slate-900/80"
                        >
                            <div>
                                <p
                                    class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                                >
                                    Daftar Koreksi
                                </p>
                            </div>
                        </div>

                        <Table label="Daftar koreksi FABA">
                            <TableHeader class="bg-muted/50">
                                <TableRow>
                                    <TableHead>Nomor</TableHead>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead>Material</TableHead>
                                    <TableHead>Jenis transaksi</TableHead>
                                    <TableHead>Jumlah</TableHead>
                                    <TableHead>Status persetujuan</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="entry in filteredEntries"
                                    :key="entry.id"
                                >
                                    <TableCell
                                        class="font-medium text-slate-900 dark:text-slate-100"
                                        >{{ entry.display_number }}</TableCell
                                    >
                                    <TableCell>{{
                                        formatFabaDate(entry.transaction_date)
                                    }}</TableCell>
                                    <TableCell>{{
                                        formatFabaMaterial(entry.material_type)
                                    }}</TableCell>
                                    <TableCell>{{
                                        formatFabaMovementType(
                                            entry.movement_type,
                                        )
                                    }}</TableCell>
                                    <TableCell>{{
                                        displayQuantity(
                                            entry.quantity,
                                            entry.unit,
                                        )
                                    }}</TableCell>
                                    <TableCell
                                        ><Badge
                                            variant="secondary"
                                            class="rounded-full border bg-muted text-foreground"
                                            >{{
                                                formatFabaStatus(
                                                    entry.approval_status,
                                                )
                                            }}</Badge
                                        ></TableCell
                                    >
                                    <TableCell>
                                        <div
                                            class="flex items-center gap-2 text-sm"
                                        >
                                            <Link
                                                :href="
                                                    wasteManagementRoutes.faba.adjustments.show(
                                                        entry.id,
                                                    ).url
                                                "
                                                class="inline-flex min-h-11 items-center rounded-lg border bg-background px-3 font-medium text-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                                                :aria-label="
                                                    'Detail ' +
                                                    entry.display_number
                                                "
                                                >Detail</Link
                                            >
                                            <Link
                                                v-if="entry.can_edit"
                                                :href="
                                                    wasteManagementRoutes.faba.adjustments.edit(
                                                        entry.id,
                                                    ).url
                                                "
                                                class="inline-flex min-h-11 items-center rounded-lg border bg-background px-3 font-medium text-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                                                :aria-label="
                                                    'Ubah ' +
                                                    entry.display_number
                                                "
                                                >Ubah</Link
                                            >
                                        </div>
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </section>
            </div>
        </div>
    </WasteManagementLayout>
</template>
