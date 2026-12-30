<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { index as faba } from '@/actions/App/Http/Controllers/WasteManagement/MasterData/FabaMastersController';
import { index as sources } from '@/actions/App/Http/Controllers/WasteManagement/MasterData/SourcesController';
import { usePermissions } from '@/composables/usePermissions';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import routes from '@/routes/waste-management';
interface Props {
    organizationName: string;
    readiness: {
        label: string;
        processes?: Record<string, string | null>;
        issues: string[];
    };
}
defineProps<Props>();
const { hasPermission } = usePermissions();
const links = [
    [
        'Kategori',
        'waste_categories.view',
        routes.masterData.categories.index.url(),
        'B3',
    ],
    [
        'Jenis limbah',
        'waste_types.view',
        routes.masterData.types.index.url(),
        'B3',
    ],
    ['Sumber', 'waste_sources.view', sources.url(), 'B3'],
    [
        'Vendor dan perjanjian',
        'vendors.view',
        routes.masterData.vendors.index.url(),
        'Mitra',
    ],
    [
        'Tujuan internal',
        'faba_master.view',
        faba.url('destinations'),
        'internal',
    ],
    ['Peruntukan', 'faba_master.view', faba.url('purposes'), 'opsional'],
    [
        'Vendor',
        'vendors.view',
        routes.masterData.vendors.index.url(),
        'eksternal',
    ],
];
</script>
<template>
    <WasteManagementLayout
        :breadcrumbs="[{ title: 'Data master', href: routes.readiness.url() }]"
        title="Data master"
    >
        <Head title="Kesiapan data master" />
        <div class="mx-auto max-w-5xl space-y-5 p-4 sm:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm text-muted-foreground">
                        {{ organizationName }}
                    </p>
                    <h1 class="text-xl font-semibold">Kesiapan data master</h1>
                </div>
                <button
                    class="min-h-11 rounded-lg border px-4 text-sm"
                    @click="router.reload()"
                >
                    Periksa lagi
                </button>
            </header>
            <p v-if="!readiness.processes" role="alert">
                {{ readiness.issues.join(' ') }}
            </p>
            <div class="grid gap-4 md:grid-cols-2">
                <section
                    v-for="(issue, label) in readiness.processes"
                    :key="label"
                    class="rounded-xl border bg-card p-4"
                >
                    <h2 class="font-semibold">{{ label }}</h2>
                    <p
                        class="mt-2 text-sm"
                        :class="
                            issue
                                ? 'text-amber-800 dark:text-amber-300'
                                : 'text-emerald-700 dark:text-emerald-300'
                        "
                    >
                        {{ issue ?? 'Siap' }}
                    </p>
                    <div class="flex flex-wrap gap-x-4">
                        <Link
                            v-for="link in links.filter(
                                (l) =>
                                    String(label).includes(l[3]) &&
                                    hasPermission(l[1]),
                            )"
                            :key="link[0]"
                            class="inline-flex min-h-11 items-center text-sm underline"
                            :href="link[2]"
                            >{{ link[0] }}</Link
                        >
                    </div>
                </section>
            </div>
        </div></WasteManagementLayout
    >
</template>
