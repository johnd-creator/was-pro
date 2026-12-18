<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { usePermissions } from '@/composables/usePermissions';
import { operationalAccess } from '@/lib/operational-access';
import routes from '@/routes/waste-management';

const page = usePage();
const { hasPermission } = usePermissions();
const links = computed(() => {
    const a = operationalAccess(
        hasPermission,
        page.props.hauling_plans_available === true,
    );
    const section = page.component.replace(/^waste-management\//, '');
    const period = (
        section === 'faba/approvals/Review'
            ? page.props.approval
            : page.props.filters
    ) as { year?: number; month?: number } | undefined;
    const query =
        period?.year && period.month
            ? { year: period.year, month: period.month }
            : undefined;
    const steps = [
        {
            label: 'Catatan B3',
            href: routes.records.index.url(),
            allowed: a.records,
            pages: ['records/Index', 'records/Show'],
        },
        {
            label: 'Tinjau catatan',
            href: routes.records.pendingApproval.url(),
            allowed: a.reviewRecords,
            pages: ['records/PendingApproval'],
        },
        {
            label: 'Rencana angkut',
            href: routes.haulingPlans.index.url(),
            allowed: a.plans,
            pages: ['hauling-plans/Index', 'hauling-plans/Show'],
        },
        {
            label: 'Pengangkutan',
            href: routes.haulings.index.url(),
            allowed: a.haulings,
            pages: ['haulings/Index', 'haulings/Show'],
        },
        {
            label: 'Tinjau pengangkutan',
            href: routes.haulings.pendingApproval.url(),
            allowed: a.reviewHaulings,
            pages: ['haulings/PendingApproval'],
        },
        {
            label: 'Laporan B3',
            href: routes.reports.index.url(),
            allowed: a.records,
            pages: ['reports/Index', 'records/Balance'],
        },
    ];
    const faba = [
        {
            label: 'Produksi',
            href: routes.faba.production.index.url(),
            allowed: hasPermission('faba_production.view'),
            pages: ['faba/production/Index', 'faba/production/Show'],
        },
        {
            label: 'Pemanfaatan',
            href: routes.faba.utilization.index.url(),
            allowed: hasPermission('faba_utilization.view'),
            pages: ['faba/utilization/Index', 'faba/utilization/Show'],
        },
        {
            label: 'Koreksi stok',
            href: routes.faba.adjustments.index.url(),
            allowed: hasPermission('faba_adjustments.view'),
            pages: ['faba/adjustments/Index', 'faba/adjustments/Show'],
        },
        {
            label: 'Rekap bulanan',
            href: routes.faba.recaps.monthly.url({ query }),
            allowed: a.recaps,
            pages: ['faba/recaps/Monthly'],
        },
        {
            label: 'Persetujuan bulanan',
            href:
                query && section !== 'faba/approvals/Review'
                    ? routes.faba.approvals.review.url([
                          query.year,
                          query.month,
                      ])
                    : routes.faba.approvals.index.url({
                          query: query ? { year: query.year } : undefined,
                      }),
            allowed: a.periods,
            pages: [
                'faba/approvals/Index',
                'faba/approvals/Review',
                'faba/approvals/History',
            ],
        },
        {
            label: 'Laporan FABA',
            href: routes.faba.reports.index.url({ query }),
            allowed: a.reports,
            pages: ['faba/reports/Index'],
        },
    ];
    const group = section.startsWith('faba/') ? faba : steps;
    if (!group.some((step) => step.pages.includes(section))) return [];
    return group
        .filter((step) => step.allowed)
        .map((step) => ({ ...step, active: step.pages.includes(section) }));
});
</script>
<template>
    <nav
        v-if="links.length > 1"
        aria-label="Tahapan operasional"
        class="mx-4 mt-3 flex flex-wrap gap-1 rounded-xl border bg-muted/50 p-1"
    >
        <Link
            v-for="link in links"
            :key="link.href"
            :href="link.href"
            :aria-current="link.active ? 'location' : undefined"
            class="inline-flex min-h-11 flex-auto items-center justify-center rounded-lg px-2 text-center text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring md:min-h-9"
            :class="
                link.active
                    ? 'bg-background text-foreground shadow-sm'
                    : 'text-muted-foreground hover:bg-background hover:text-foreground'
            "
            >{{ link.label }}</Link
        >
    </nav>
</template>
