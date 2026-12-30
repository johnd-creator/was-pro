<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ShieldAlert } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard as dashboardRoute } from '@/routes';
</script>

<template>
    <Head title="Akses Anda berubah" />
    <AppLayout>
        <main class="mx-auto w-full max-w-2xl px-6 py-16">
            <div class="flex items-start gap-4">
                <div
                    class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                >
                    <ShieldAlert class="size-5" aria-hidden="true" />
                </div>
                <div>
                    <h1 class="text-2xl font-semibold">Akses Anda berubah</h1>
                    <p
                        class="mt-2 leading-relaxed text-slate-600 dark:text-slate-300"
                    >
                        Halaman ini tidak tersedia untuk peran atau organisasi
                        aktif Anda saat ini. Kembali ke beranda untuk melihat
                        pekerjaan yang tersedia.
                    </p>
                    <Button as-child class="mt-6 min-h-11">
                        <Link :href="dashboardRoute.url()">
                            Kembali ke beranda
                        </Link>
                    </Button>
                </div>
            </div>
        </main>
    </AppLayout>
</template>
