<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ScanLine, ClipboardList, Plus, House } from 'lucide-vue-next';
import { ref, onBeforeUnmount } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { usePermissions } from '@/composables/usePermissions';
import { scannedRecord } from '@/lib/operations';
import { dashboard } from '@/routes';
import { index, show, create } from '@/routes/waste-management/records';
const { hasPermission } = usePermissions();
const { context, scopedUrl } = useOrganizationContext();
const modal = ref<HTMLDialogElement>(),
    video = ref<HTMLVideoElement>(),
    input = ref(''),
    message = ref('');
let stream: MediaStream | undefined,
    timer = 0,
    attempt = 0;
function stop() {
    attempt++;
    clearTimeout(timer);
    stream?.getTracks().forEach((t) => t.stop());
    stream = undefined;
}
function visit(value: string) {
    const id = scannedRecord(
        value,
        new URL(show.url('PASSPORT'), location.href).href,
        context.value?.organization?.id ?? '',
    );
    if (!id) {
        message.value = 'Periksa label dan organisasi aktif.';
        return;
    }
    stop();
    modal.value?.close();
    router.visit(scopedUrl(show.url(id)));
}
async function scan() {
    stop();
    input.value = '';
    message.value = '';
    modal.value?.showModal();
    const run = attempt;
    const Detector = (
        window as unknown as {
            BarcodeDetector?: new (o: { formats: string[] }) => {
                detect: (
                    v: HTMLVideoElement,
                ) => Promise<{ rawValue: string }[]>;
            };
        }
    ).BarcodeDetector;
    const help =
        'Gunakan kamera perangkat untuk membaca QR atau tempel tautan label.';
    if (!Detector) {
        message.value = help;
        return;
    }
    try {
        const detector = new Detector({ formats: ['qr_code'] });
        const camera = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' },
        });
        if (run !== attempt || !video.value) {
            camera.getTracks().forEach((t) => t.stop());
            return;
        }
        stream = camera;
        video.value.srcObject = camera;
        await video.value.play();
        async function tick() {
            if (run !== attempt || !video.value) return;
            try {
                const results = await detector.detect(video.value);
                if (run !== attempt) return;
                if (results.length) {
                    visit(results[0].rawValue);
                    stop();
                    return;
                }
                timer = window.setTimeout(tick, 350);
            } catch {
                if (run === attempt) {
                    stop();
                    message.value = help;
                }
            }
        }
        await tick();
    } catch {
        if (run === attempt) {
            stop();
            message.value = help;
        }
    }
}
onBeforeUnmount(stop);
</script>
<template>
    <nav
        aria-label="Mode lapangan"
        class="mx-4 my-3 flex flex-wrap items-center justify-between gap-1 rounded-xl border bg-card p-2 text-sm font-medium max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:z-40 max-md:m-0 max-md:rounded-none max-md:pb-[max(8px,env(safe-area-inset-bottom))] max-md:text-xs print:hidden [&_a]:flex [&_a]:min-h-11 [&_a]:items-center [&_a]:gap-1 [&_a]:px-2 max-md:[&_a]:flex-col max-md:[&_a]:justify-center max-md:[&_button]:px-2 [&_svg]:size-4"
    >
        <Link :href="dashboard.url()"><House /> Beranda</Link
        ><Link :href="index.url()"><ClipboardList /> Catatan</Link>
        <Link v-if="hasPermission('waste_records.create')" :href="create.url()"
            ><Plus /> Tambah</Link
        >
        <button
            type="button"
            @click="scan"
            class="flex min-h-11 items-center gap-2 rounded-lg bg-teal-700 px-3 text-white"
        >
            <ScanLine /> Pindai QR
        </button>
        <dialog
            ref="modal"
            @close="stop"
            class="fixed inset-0 m-auto w-[min(94vw,26rem)] space-y-4 rounded-xl bg-card p-5 text-card-foreground backdrop:bg-black/50"
        >
            <h2 class="text-lg font-bold">Pindai label limbah</h2>
            <video
                ref="video"
                muted
                playsinline
                class="w-full rounded-lg"
                v-show="!message"
            ></video>
            <p role="status">
                {{ message || 'Arahkan kamera ke kode QR pada label.' }}
            </p>
            <label class="block"
                >Tautan label<input
                    v-model="input"
                    type="url"
                    class="mt-1 block min-h-11 w-full rounded-md border px-2"
            /></label>
            <div class="flex justify-between">
                <button type="button" class="min-h-11" @click="modal?.close()">
                    Tutup</button
                ><button
                    type="button"
                    class="min-h-11 rounded-md bg-teal-700 px-4 text-white"
                    @click="visit(input)"
                >
                    Buka paspor
                </button>
            </div>
        </dialog>
    </nav>
</template>
<style>
@media (max-width: 47.99rem) {
    main:has(nav[aria-label='Mode lapangan']) {
        padding-bottom: calc(6rem + env(safe-area-inset-bottom));
    }
}
</style>
