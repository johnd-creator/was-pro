<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { LocateFixed, MapPin } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { GeoInput, EventKey, GeoConfig } from '@/lib/geo';
const model = defineModel<GeoInput | null>({ required: true });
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
const errors = computed(() =>
    Object.entries(props.errors ?? {})
        .filter(([key]) => key.startsWith('geotag'))
        .map(([, v]) => v),
);
function locate() {
    error.value = '';
    if (!navigator.geolocation) {
        error.value = 'GPS tidak tersedia di perangkat ini.';
        return;
    }
    busy.value = true;
    navigator.geolocation.getCurrentPosition(
        ({ coords, timestamp }) => {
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
        () => {
            busy.value = false;
            error.value =
                'Lokasi tidak terbaca. Periksa izin lokasi lalu coba lagi.';
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    );
}
function photo(e: Event) {
    if (model.value)
        model.value.photo = (e.target as HTMLInputElement).files?.[0];
}
</script>
<template>
    <section
        v-if="mode && mode !== 'off'"
        class="space-y-3 rounded-xl border bg-card p-4 text-sm"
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
                          : 'Ambil lokasi'
                }}</Button
            >
            <Button
                v-if="config?.exceptions"
                type="button"
                variant="ghost"
                :disabled="busy"
                @click="model = { method: 'exception' }"
                >GPS terkendala</Button
            >
            <Button
                v-if="model"
                type="button"
                variant="ghost"
                :disabled="busy"
                @click="model = null"
                >Batal</Button
            >
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <template v-if="model"
            ><div v-if="model.method === 'gps'" class="rounded-lg bg-muted p-3">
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
                <p v-if="(model.accuracy ?? 0) > (config?.accuracy ?? 100)">
                    Akurasi rendah. Ambil ulang atau jelaskan alasannya.
                </p>
            </div>
            <label class="block"
                >{{
                    correction
                        ? 'Alasan koreksi'
                        : model.method === 'exception'
                          ? 'Kendala GPS'
                          : 'Keterangan lokasi'
                }}<input
                    v-model="model.reason"
                    maxlength="500"
                    class="mt-1 block h-11 w-full rounded-md border bg-background px-3"
            /></label>
            <label class="block"
                ><span class="block">Foto kegiatan · maks. 4 MB</span>
                <span
                    class="mt-2 inline-flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 focus-within:ring-2"
                    ><span>{{ model.photo ? 'Ganti foto' : 'Pilih foto' }}</span
                    ><input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="sr-only"
                        @change="photo" /></span
                ><span v-if="model.photo" class="ml-2 break-all">{{
                    model.photo.name
                }}</span></label
            ></template
        >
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
