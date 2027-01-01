<script setup lang="ts">
import Link from '@/components/OrganizationLink.vue';
interface Props {
    items: {
        id: string;
        kind: string;
        title: string;
        author: string | null;
        quantity: number | null;
        unit: string | null;
        age: string | null;
        href: string;
    }[];
    kinds: Record<string, string>;
}
defineProps<Props>();
</script>
<template>
    <table class="block w-full text-left text-sm md:table md:table-fixed">
        <caption class="sr-only">
            Pengajuan yang perlu keputusan
        </caption>
        <thead
            class="sr-only bg-slate-50 text-xs text-slate-600 md:not-sr-only md:table-header-group dark:bg-slate-800 dark:text-slate-200"
        >
            <tr>
                <th scope="col" class="w-[30%] px-4 py-2">Pengajuan</th>
                <th scope="col" class="w-[22%] p-2">Pembuat</th>
                <th scope="col" class="w-[16%] p-2 text-right">Jumlah</th>
                <th scope="col" class="w-[19%] p-2">Diajukan</th>
                <th scope="col" class="text-right">
                    <span class="sr-only">Tindakan</span>
                </th>
            </tr>
        </thead>
        <tbody class="block divide-y md:table-row-group">
            <tr
                v-for="task in items"
                :key="task.kind + task.id"
                class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1 px-3 py-3 wrap-anywhere focus-within:bg-muted hover:bg-muted/60 md:table-row"
            >
                <th scope="row" class="font-semibold md:px-4 md:py-2">
                    {{ kinds[task.kind] }} · {{ task.title }}
                </th>
                <td
                    class="col-start-1 row-start-2 text-muted-foreground md:p-2"
                >
                    {{ task.author || 'Pembuat belum tercatat' }}
                </td>
                <td
                    class="col-start-2 row-start-1 text-right font-medium tabular-nums md:p-2"
                >
                    {{
                        task.quantity === null
                            ? '—'
                            : task.quantity.toLocaleString('id-ID', {
                                  minimumFractionDigits: 2,
                                  maximumFractionDigits: 3,
                              }) +
                              ' ' +
                              (task.unit ?? '')
                    }}
                </td>
                <td
                    class="col-start-1 row-start-3 text-xs text-muted-foreground md:p-2 md:text-sm"
                >
                    {{ task.age || 'Waktu pengajuan belum tercatat' }}
                </td>
                <td
                    class="col-start-2 row-span-2 row-start-2 text-right md:pr-4"
                >
                    <Link
                        :href="task.href"
                        class="inline-flex min-h-11 items-center rounded px-1 font-semibold text-emerald-800 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600 dark:text-emerald-300"
                        >Tinjau<span class="sr-only">
                            {{ kinds[task.kind] }} {{ task.title }}</span
                        ><span aria-hidden="true" class="ml-1">›</span></Link
                    >
                </td>
            </tr>
        </tbody>
    </table>
</template>
