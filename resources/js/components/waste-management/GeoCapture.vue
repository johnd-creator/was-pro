<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { LocateFixed, MapPin } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { activityTime } from '@/lib/activity';
import { captureBlocked, exceptionInput, gpsFailure } from '@/lib/geo';
import type { GeoInput, EventKey, GeoConfig } from '@/lib/geo';
const model = defineModel<GeoInput | null>({ required: true });
const emit = defineEmits<{ blocked: [blocked: boolean] }>();
const props = defineProps<{
    event: EventKey;
    errors?: Record<string, string>;
    correction?: boolean;
}>();
const config = computed(
    () => usePage().props.geoConfig as GeoConfig | undefined,
);
const mode = computed(() => config.value?.modes[props.event]);
const busy = ref(false),
    error = ref('');
const stale = ref(false);
const root = ref<HTMLElement>();
const blocked = computed(() => captureBlocked(busy.value, stale.value));
watch(blocked, (value) => emit('blocked', value), { flush: 'sync' });
function guardSubmit(e: Event) {
    if (!blocked.value) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    root.value?.focus();
}
watch(root, (el, _, onCleanup) => {
    const form = el?.closest('form');
    form?.addEventListener('submit', guardSubmit, true);
    onCleanup(() => form?.removeEventListener('submit', guardSubmit, true));
});
let requestId = 0;
onBeforeUnmount(() => {
    requestId++;
    emit('blocked', false);
});
const low = computed(
    () => (model.value?.accuracy ?? 0) > (config.value?.accuracy ?? 100),
);
const reasonRequired = computed(
    () => props.correction || model.value?.method === 'exception' || low.value,
);
const errors = computed(() =>
    Object.entries(props.errors ?? {})
        .filter(([key]) => key.startsWith('geotag'))
        .map(([, v]) => v),
);
function clearFailure() {
    stale.value = false;
    error.value = '';
}
function useException() {
    model.value = exceptionInput(model.value);
    clearFailure();
}
function reset() {
    requestId++;
    busy.value = false;
    model.value = null;
    clearFailure();
}
function locate() {
    if (busy.value) return;
    const attempt = ++requestId;
    busy.value = true;
    clearFailure();
    function fail(message: string) {
        if (attempt !== requestId) return;
        stale.value = model.value?.method === 'gps';
        error.value = message;
        busy.value = false;
    }
    if (!navigator.geolocation) {
        fail('GPS tidak tersedia di perangkat ini.');
        return;
    }
    try {
        navigator.geolocation.getCurrentPosition(
            ({ coords, timestamp }) => {
                if (attempt !== requestId) return;
                model.value = {
                    ...model.value,
                    method: 'gps',
                    latitude: coords.latitude,
                    longitude: coords.longitude,
                    accuracy: Math.max(0.01, coords.accuracy),
                    captured_at: new Date(timestamp).toISOString(),
                };
                busy.value = false;
            },
            (reason) => fail(gpsFailure(reason.code)),
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    } catch {
        fail(gpsFailure());
    }
}
function photo(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (model.value && file) model.value.photo = file;
    input.value = '';
}
</script>
<template>
    <section
        v-if="mode && mode !== 'off'"
        ref="root"
        tabindex="-1"
        :aria-busy="busy"
        aria-label="Lokasi kegiatan"
        class="scroll-mt-28 space-y-3 rounded-xl border bg-card p-4 text-sm focus-visible:ring-2 focus-visible:ring-teal-600 [&_button]:min-h-11"
    >
        <div class="flex flex-wrap items-center gap-2">
            <MapPin class="size-4 text-teal-600" /><b>Lokasi kegiatan</b
            ><span class="text-muted-foreground">{{
                mode === 'required'
                    ? event === 'record'
                        ? 'Wajib sebelum diajukan'
                        : 'Wajib'
                    : 'Opsional'
            }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                variant="outline"
                :disabled="busy"
                @click="locate"
                ><LocateFixed class="size-4" />{{
                    busy
                        ? 'Mencari lokasi…'
                        : model?.method === 'gps'
                          ? 'Ambil ulang'
                          : error
                            ? 'Coba ambil lokasi lagi'
                            : 'Ambil lokasi'
                }}</Button
            >
            <Button
                v-if="config?.exceptions"
                type="button"
                variant="ghost"
                :disabled="busy"
                @click="useException"
                >GPS terkendala</Button
            >
            <Button
                v-if="model || busy || error"
                type="button"
                variant="ghost"
                :disabled="busy && !!model"
                @click="reset"
                >{{ model ? 'Hapus isian lokasi' : 'Batal' }}</Button
            >
        </div>
        <p v-if="busy" role="status">Tunggu hasil GPS sebelum menyimpan.</p>
        <div
            v-if="error"
            role="alert"
            class="space-y-2 rounded-lg border border-amber-500/40 bg-amber-50 p-3 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
        >
            <p>{{ error }}</p>
            <template v-if="stale">
                <p>
                    Titik lama belum dipilih. Ambil ulang atau konfirmasi waktu
                    titik sebelumnya.
                </p>
                <Button
                    variant="outline"
                    type="button"
                    class="whitespace-normal text-foreground"
                    @click="clearFailure"
                    >Gunakan titik
                    {{ activityTime(model?.captured_at ?? '') }}</Button
                >
            </template>
        </div>
        <template v-if="model"
            ><div
                v-if="model.method === 'gps' && !blocked"
                class="rounded-lg bg-muted p-3"
            >
                <p
                    v-if="model.captured_at"
                    class="mb-1 text-muted-foreground"
                    role="status"
                >
                    Diambil {{ activityTime(model.captured_at) }}
                </p>
                <b
                    >{{ model.latitude?.toFixed(6) }},
                    {{ model.longitude?.toFixed(6) }}</b
                >
                · ±{{ Math.round(model.accuracy ?? 0) }} m
                <a
                    class="ml-2 underline"
                    target="_blank"
                    rel="noreferrer"
                    :href="
                        'https://www.openstreetmap.org/?mlat=' +
                        model.latitude +
                        '&mlon=' +
                        model.longitude
                    "
                    >Lihat peta ↗</a
                >
                <p v-if="low">
                    Akurasi rendah. Ambil ulang atau jelaskan alasannya.
                </p>
            </div>
            <label class="block"
                >{{
                    correction
                        ? 'Alasan koreksi'
                        : model.method === 'exception'
                          ? 'Kendala GPS'
                          : low
                            ? 'Alasan akurasi rendah'
                            : 'Keterangan lokasi'
                }}
                <span v-if="reasonRequired" class="text-muted-foreground"
                    >· wajib, minimal 5 karakter</span
                ><input
                    v-model="model.reason"
                    :required="reasonRequired"
                    minlength="5"
                    maxlength="500"
                    class="mt-1 block h-11 w-full rounded-md border bg-background px-3"
            /></label>
            <label class="block"
                ><span class="block">Foto kegiatan · maks. 4 MB</span> </label
            ><label
                class="mt-2 mr-2 inline-flex min-h-11 cursor-pointer items-center rounded-md border px-3 py-2 focus-within:ring-2"
                >Buka kamera<input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    capture="environment"
                    class="sr-only"
                    @change="photo" /></label
            ><label>
                <span
                    class="mt-2 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3 py-2 focus-within:ring-2"
                    ><span>{{ model.photo ? 'Ganti foto' : 'Pilih foto' }}</span
                    ><input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="sr-only"
                        @change="photo" /></span
                ><span
                    v-if="model.photo"
                    class="ml-2 break-all"
                    role="status"
                    >{{ model.photo.name }}</span
                ></label
            >
            <Button
                v-if="model.photo"
                type="button"
                variant="outline"
                @click="model.photo = undefined"
                >Hapus foto</Button
            >
        </template>
        <p
            v-for="message in errors"
            :key="message"
            class="text-destructive"
            role="alert"
        >
            {{ message }}
        </p>
    </section>
</template>
