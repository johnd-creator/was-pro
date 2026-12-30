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
function remedy(issue: string) {
    const options = [
        [
            /terkunci/i,
            'Tinjau periode',
            'faba_approvals.view',
            routes.faba.approvals.index.url(),
        ],
        [
            /kategori limbah/i,
            'Kategori',
            'waste_categories.view',
            routes.masterData.categories.index.url(),
        ],
        [
            /jenis/i,
            'Jenis limbah',
            'waste_types.view',
            routes.masterData.types.index.url(),
        ],
        [/sumber limbah/i, 'Sumber', 'waste_sources.view', sources.url()],
        [
            /vendor|perjanjian/i,
            'Vendor dan perjanjian',
            'vendors.view',
            routes.masterData.vendors.index.url(),
        ],
        [
            /tujuan internal/i,
            'Tujuan internal',
            'faba_master.view',
            faba.url('destinations'),
        ],
        [/peruntukan/i, 'Peruntukan', 'faba_master.view', faba.url('purposes')],
    ] as const;
    return options.find(
        ([match, , permission]) =>
            match.test(issue) && hasPermission(permission),
    );
}
function problems(label: string, issue: string) {
    return label.startsWith('B3') && !issue.includes('Admin')
        ? issue
              .split(/(?<=\.) /)
              .filter((text) => !text.includes('bersifat opsional'))
        : [issue];
}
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
                        v-if="!issue"
                        class="text-emerald-700 dark:text-emerald-300"
                    >
                        Siap
                    </p>
                    <div
                        v-else
                        v-for="problem in problems(String(label), issue)"
                        :key="problem"
                        class="mt-2 text-sm"
                    >
                        <b class="text-amber-800 dark:text-amber-300">{{
                            problem.includes('Admin')
                                ? 'Hubungi admin'
                                : /sumber limbah|peruntukan/i.test(problem)
                                  ? 'Opsional'
                                  : 'Menghambat transaksi'
                        }}</b>
                        <p>{{ problem }}</p>
                        <Link
                            v-if="remedy(problem)"
                            :href="remedy(problem)![3]"
                            class="inline-flex min-h-11 items-center underline"
                            >{{ remedy(problem)![1] }}</Link
                        >
                    </div>
                </section>
            </div>
        </div></WasteManagementLayout
    >
</template>
