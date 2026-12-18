<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { QrCode, Printer } from 'lucide-vue-next';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
const page = usePage();
const modal = ref<HTMLDialogElement>();
defineProps<{
    record: {
        record_number: string;
        quantity: number;
        unit: string;
        expiry_date: string | null;
        source: string | null;
        waste_type?: { name: string | null } | null;
    };
}>();
function print() {
    window.print();
}
</script>
<template>
    <div class="mx-4 mt-3 print:m-0">
        <Button
            variant="outline"
            class="min-h-11 print:hidden"
            @click="modal?.showModal()"
            ><QrCode /> Paspor dan label QR</Button
        >
        <Teleport to="body"
            ><dialog
                ref="modal"
                aria-label="Paspor limbah"
                class="fixed inset-0 m-auto w-[min(94vw,26rem)] rounded-2xl bg-card p-6 text-card-foreground backdrop:bg-black/50 print:static print:border-0"
            >
                <div class="text-center">
                    <p class="text-xs font-bold tracking-widest text-teal-700">
                        WASPRO · PASPOR LIMBAH B3
                    </p>
                    <h2 class="mt-2 text-xl font-bold">
                        {{ record.record_number }}
                    </h2>
                    <img
                        class="mx-auto size-56"
                        :src="String(page.props.passportQr)"
                        alt="QR untuk membuka detail catatan"
                    />
                    <strong
                        >{{ record.waste_type?.name }} · {{ record.quantity }}
                        {{ record.unit }}</strong
                    >
                    <p class="text-sm">{{ record.source }}</p>
                    <p class="mt-2 text-sm">
                        Batas simpan ·
                        {{
                            record.expiry_date?.slice(0, 10) ||
                            'Tidak ditetapkan'
                        }}
                    </p>
                    <p class="mt-3 text-xs">
                        Pindai untuk melihat saldo, riwayat dan bukti sesuai
                        izin akun.
                    </p>
                </div>
                <div class="mt-5 flex justify-center gap-3 print:hidden">
                    <Button variant="outline" @click="modal?.close()"
                        >Tutup</Button
                    ><Button @click="print"><Printer /> Cetak label</Button>
                </div>
            </dialog></Teleport
        >
    </div>
</template>
<style>
@media print {
    body:has(dialog[open][aria-label='Paspor limbah']) > :not(dialog) {
        display: none !important;
    }
    dialog[open][aria-label='Paspor limbah']::backdrop {
        background: white;
    }
}
</style>
