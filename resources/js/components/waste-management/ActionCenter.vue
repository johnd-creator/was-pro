<script setup lang="ts">
import { computed, ref } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { show } from '@/routes/waste-management/hauling-plans';
interface Task {
    id: string;
    title: string;
    subtitle: string;
    href: string;
    priority: string;
    age_label: string;
    task_group: string;
}
const props = defineProps<{
    plans?: {
        id: string;
        date: string;
        late: boolean;
        unit: string;
        balance: number;
    }[];
    tasks: Task[];
    section: string;
}>();
const expanded = ref(false);
const items = computed(() => {
    const rows = props.tasks
        .filter((t) => !!t.href)
        .map((t) => ({
            id: t.id,
            title: t.title,
            meta: [t.subtitle, t.age_label].filter(Boolean).join(' · '),
            href: t.href,
            rank:
                t.priority === 'danger' ? 0 : t.priority === 'warning' ? 1 : 3,
            action:
                t.task_group === 'approval'
                    ? 'Tinjau'
                    : t.task_group === 'revision'
                      ? 'Perbaiki'
                      : 'Buka',
        }));
    for (const p of props.plans ?? [])
        rows.push({
            id: p.id,
            title: p.late ? 'Jadwal angkut terlewat' : 'Pengangkutan hari ini',
            meta: p.date + ' · Sisa ' + p.balance + ' ' + p.unit,
            href: show.url(p.id),
            rank: p.late ? 0 : 2,
            action: 'Lihat rencana',
        });
    return [
        ...new Map(
            rows.sort((a, b) => a.rank - b.rank).map((t) => [t.id, t]),
        ).values(),
    ];
});
</script>
<template>
    <section
        data-testid="action-center"
        class="my-4 rounded-2xl border bg-card p-4 text-sm"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-bold">
                    Prioritas {{ section.toUpperCase() }} · {{ items.length }}
                </h2>
                <p class="text-xs text-muted-foreground">
                    Tugas aktif sesuai akses · Urgensi tertinggi di atas
                </p>
            </div>
            <button
                v-if="items.length > 3"
                type="button"
                class="min-h-11 font-medium underline"
                @click="expanded = !expanded"
            >
                {{ expanded ? 'Ringkas' : 'Lihat semua' }}
            </button>
        </div>
        <p v-if="!items.length" class="mt-3">Tidak ada tugas aktif.</p>
        <Link
            v-for="t in items.slice(0, expanded ? items.length : 3)"
            :key="t.id"
            :href="t.href"
            class="mt-3 flex min-h-12 items-center gap-3 rounded-lg border p-3 hover:bg-muted"
            ><span
                class="size-2 shrink-0 rounded-full"
                :class="
                    t.rank === 0
                        ? 'bg-red-500'
                        : t.rank === 1
                          ? 'bg-amber-500'
                          : 'bg-teal-600'
                "
            ></span>
            <div class="min-w-0 flex-1 wrap-anywhere">
                <strong>{{ t.title }}</strong>
                <p class="text-xs text-muted-foreground">{{ t.meta }}</p>
            </div>
            <span class="text-xs font-semibold text-teal-700 dark:text-teal-300"
                >{{ t.action }} →</span
            ></Link
        >
    </section>
</template>
