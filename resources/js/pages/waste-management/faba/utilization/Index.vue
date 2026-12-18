<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { DownloadIcon, Plus, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import Heading from '@/components/waste-management/CompactPageHeading.vue';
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
import wasteManagementRoutes from '@/routes/waste-management';
import type { BreadcrumbItem } from '@/types';
import type { FabaUtilizationMovement, FabaVendor } from '@/types/faba';

const { download, scopedUrl } = useOrganizationContext();

const props = defineProps<{
    entries: FabaUtilizationMovement[];
    vendors: FabaVendor[];
    initialMovementType?: string | null;
    filters: { materials: string[]; movementTypes: string[] };
}>();

const { hasPermission } = usePermissions();
const search = ref('');
const movementType = ref(props.initialMovementType ?? 'all');

const hasFilters = computed(
    () => search.value !== '' || movementType.value !== 'all',
);
function resetFilters(): void {
    search.value = '';
    movementType.value = 'all';
}

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Pemanfaatan FABA',
        href: wasteManagementRoutes.faba.utilization.index.url(),
    },
];

const filteredEntries = computed(() =>
    props.entries.filter((entry) => {
        return (
            matchesFabaTransaction(
                entry,
                search.value,
                entry.vendor?.name,
                entry.internal_destination?.name,
            ) &&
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

const externalCount = computed(
    () =>
        filteredEntries.value.filter(
            (entry) => entry.movement_type === 'utilization_external',
        ).length,
);
</script>

<template>
    <WasteManagementLayout
        :breadcrumbs="breadcrumbItems"
        title="Pemanfaatan FABA"
    >
        <Head title="Pemanfaatan FABA" />
        <div class="relative min-w-0 overflow-x-hidden p-4">
            <div class="space-y-4">
                <section class="space-y-4">
                    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_260px]">
                        <div class="space-y-4">
                            <div class="space-y-3">
                                <Heading title="Pemanfaatan FABA" />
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
                                    class="wm-hero-stat-card wm-hero-stat-emerald"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-emerald-700/80 uppercase"
                                    >
                                        Volume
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
                                    class="wm-hero-stat-card wm-hero-stat-amber"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-amber-700/80 uppercase"
                                    >
                                        Eksternal
                                    </p>
                                    <p
                                        class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 dark:text-slate-100"
                                    >
                                        {{ externalCount }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col justify-center gap-2">
                            <Button
                                variant="outline"
                                class="w-full justify-between border-white/90 bg-white/85 shadow-sm dark:bg-slate-950/80"
                                @click="
                                    download(
                                        wasteManagementRoutes.faba.utilization.export.csv.url(),
                                    )
                                "
                            >
                                Ekspor semua (CSV)
                                <DownloadIcon class="h-4 w-4" />
                            </Button>
                            <Button
                                v-if="hasPermission('faba_utilization.create')"
                                class="h-auto w-full justify-between text-left whitespace-normal"
                                @click="
                                    router.get(
                                        scopedUrl(
                                            movementType !== 'all'
                                                ? wasteManagementRoutes.faba.utilization.create.url(
                                                      {
                                                          query: {
                                                              movement_type:
                                                                  movementType,
                                                          },
                                                      },
                                                  )
                                                : wasteManagementRoutes.faba.utilization.create(),
                                        ),
                                    )
                                "
                            >
                                {{
                                    movementType === 'all'
                                        ? 'Tambah pemanfaatan'
                                        : `Tambah ${formatFabaMovementType(movementType).toLowerCase()}`
                                }}
                                <Plus class="h-4 w-4" />
                            </Button>
                        </div>
                    </div>
                </section>

                <section class="space-y-4">
                    <div
                        class="grid gap-4 rounded-[28px] border border-slate-200/80 bg-white/90 p-5 shadow-[0_22px_45px_-32px_rgba(15,23,42,0.28)] md:grid-cols-2 dark:bg-slate-950/85"
                    >
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                            />
                            <Input
                                v-model="search"
                                type="search"
                                aria-label="Cari transaksi"
                                class="h-11 pl-9"
                                placeholder="Cari nomor / vendor / material"
                            />
                        </div>
                        <Select v-model="movementType">
                            <SelectTrigger
                                aria-label="Jenis transaksi"
                                class="h-11 w-full"
                            >
                                <SelectValue placeholder="Semua tipe" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua tipe</SelectItem>
                                <SelectItem
                                    v-for="item in filters.movementTypes"
                                    :key="item"
                                    :value="item"
                                >
                                    {{ formatFabaMovementType(item) }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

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
                            size="sm"
                            @click="resetFilters"
                            >Hapus filter</Button
                        >
                    </div>
                    <div
                        v-if="filteredEntries.length === 0"
                        class="rounded-[26px] border border-dashed border-slate-200 bg-white/80 px-6 py-12 text-center text-sm text-slate-500 shadow-sm dark:text-slate-400"
                    >
                        {{
                            entries.length
                                ? 'Tidak ada transaksi yang cocok. Ubah atau hapus filter.'
                                : 'Belum ada transaksi.'
                        }}
                    </div>

                    <div
                        v-else
                        class="wm-surface-elevated overflow-hidden rounded-[28px]"
                    >
                        <div
                            class="flex items-center justify-between border-b border-slate-200/80 bg-slate-50/90 px-5 py-4 dark:bg-slate-900/80"
                        >
                            <div>
                                <p
                                    class="text-[11px] font-semibold tracking-[0.16em] text-slate-500 uppercase dark:text-slate-400"
                                >
                                    Daftar Pemanfaatan
                                </p>
                            </div>
                        </div>

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nomor</TableHead>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead>Material</TableHead>
                                    <TableHead>Tipe</TableHead>
                                    <TableHead>Vendor</TableHead>
                                    <TableHead>Qty</TableHead>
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
                                        entry.vendor?.name ||
                                        entry.internal_destination?.name ||
                                        '-'
                                    }}</TableCell>
                                    <TableCell
                                        >{{ entry.quantity }}
                                        {{ entry.unit }}</TableCell
                                    >
                                    <TableCell>
                                        <Badge
                                            variant="secondary"
                                            class="rounded-full border border-slate-200/80 bg-white/90 text-slate-700 dark:text-slate-200"
                                        >
                                            {{
                                                formatFabaStatus(
                                                    entry.approval_status,
                                                )
                                            }}
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        <div
                                            class="flex flex-wrap gap-3 text-sm"
                                        >
                                            <Link
                                                :href="
                                                    wasteManagementRoutes.faba.utilization.show(
                                                        entry.id,
                                                    ).url
                                                "
                                                class="font-medium text-slate-900 underline-offset-4 hover:underline dark:text-slate-100"
                                                >Detail</Link
                                            >
                                            <Link
                                                v-if="entry.can_edit"
                                                :href="
                                                    wasteManagementRoutes.faba.utilization.edit(
                                                        entry.id,
                                                    ).url
                                                "
                                                class="text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-100"
                                                >Edit</Link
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
