<script setup lang="ts">
import { usePage, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import GeoController from '@/actions/App/Http/Controllers/WasteManagement/GeoController';
import { Button } from '@/components/ui/button';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { activityTime } from '@/lib/activity';
import { labels, currentLocationIds, hasEvidenceAccess } from '@/lib/geo';
import type { GeoInput, GeoPoint, EventKey, GeoConfig } from '@/lib/geo';
import GeoCapture from './GeoCapture.vue';
const page = usePage(),
    { scopedUrl } = useOrganizationContext();
const data = computed(
    () =>
        page.props.locations as
            | { id: string; write: EventKey[]; tags: GeoPoint[] }
            | undefined,
);
const selected = ref<EventKey>(),
    focus = ref<number>();
const form = useForm({ geotag: null as GeoInput | null });
const blocked = ref(false);
const quality: Record<string, string> = {
    good: 'GPS',
    outside: 'Di luar area',
    exception: 'GPS terkendala',
    manual: 'Manual',
    low: 'Akurasi rendah',
};
const missing = computed(
    () =>
        data.value?.write.filter(
            (key) =>
                !exists(key) &&
                (page.props.geoConfig as GeoConfig | undefined)?.modes[key] ===
                    'required',
        ) ?? [],
);
const latest = computed(() => currentLocationIds(data.value?.tags ?? []));
function exists(key: EventKey) {
    return data.value?.tags.some(
        (t) => t.reference_id === data.value?.id && t.event === key,
    );
}
function selectPoint(id: number) {
    focus.value = id;
    const point = document.getElementById('lokasi-' + id);
    point?.focus({ preventScroll: true });
    point?.scrollIntoView({ block: 'nearest' });
}
function save() {
    if (
        !selected.value ||
        !data.value ||
        blocked.value ||
        form.processing ||
        !form.geotag
    )
        return;
    form.post(
        scopedUrl(GeoController.store.url([selected.value, data.value.id])),
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = undefined;
                form.reset();
            },
        },
    );
}
const points = computed(() => {
    const tags = (data.value?.tags ?? []).filter(
        (t) => t.latitude != null && t.longitude != null,
    );
    if (!tags.length) return [];
    const base = tags[0];
    const x = (lng: number) =>
        111320 *
        Math.cos((Number(base.latitude) * Math.PI) / 180) *
        (lng - Number(base.longitude));
    const y = (lat: number) => 111320 * (Number(base.latitude) - lat);
    const coords = tags.map((t) => ({
        id: t.id,
        x: x(Number(t.longitude)),
        y: y(Number(t.latitude)),
        a: t.area
            ? {
                  x: x(Number(t.area.longitude)),
                  y: y(Number(t.area.latitude)),
                  r: Number(t.area.radius),
              }
            : null,
    }));
    const scale =
        90 /
        Math.max(
            50,
            ...coords.map((p) =>
                Math.max(
                    Math.abs(p.x),
                    Math.abs(p.y),
                    p.a
                        ? Math.max(Math.abs(p.a.x), Math.abs(p.a.y)) + p.a.r
                        : 0,
                ),
            ),
        );
    return coords.map((p) => ({
        id: p.id,
        x: p.x * scale,
        y: p.y * scale,
        a: p.a
            ? { x: p.a.x * scale, y: p.a.y * scale, r: p.a.r * scale }
            : null,
    }));
});
</script>
<template>
    <section
        v-if="data && (data.tags.length || data.write.length)"
        id="lokasi-kegiatan"
        class="mx-4 my-4 scroll-mt-28 space-y-4 rounded-xl border bg-card p-4 text-sm sm:p-5"
    >
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="mr-auto text-base font-semibold">Lokasi kegiatan</h2>
            <Button
                v-for="key in data.write"
                :key="key"
                :id="'lokasi-tambah-' + key"
                :disabled="form.processing"
                :aria-expanded="selected === key"
                variant="outline"
                class="min-h-11 scroll-mt-28 target:ring-2 target:ring-teal-600"
                @click="
                    selected = selected === key ? undefined : key;
                    blocked = false;
                    form.reset();
                    form.clearErrors();
                "
                >{{ exists(key) ? 'Koreksi' : 'Tambah' }} ·
                {{ labels[key] }}</Button
            >
        </div>
        <p
            v-for="event in missing"
            :key="event"
            class="text-amber-800 dark:text-amber-300"
        >
            Lokasi wajib belum dilengkapi · {{ labels[event] }}
        </p>
        <div v-if="selected" class="space-y-2">
            <GeoCapture
                :key="selected"
                v-model="form.geotag"
                :event="selected"
                :correction="exists(selected)"
                :errors="form.errors"
                @blocked="blocked = $event"
            /><Button
                class="min-h-11"
                :disabled="blocked || form.processing || !form.geotag"
                @click="save"
                >Simpan lokasi</Button
            >
        </div>
        <p
            v-if="page.props.errors?.geotag && !selected"
            role="alert"
            class="text-destructive"
        >
            {{ page.props.errors.geotag }}
        </p>
        <div
            v-if="data.tags.length"
            class="grid gap-4"
            :class="{ 'md:grid-cols-2': points.length }"
        >
            <div v-if="points.length" class="rounded-xl bg-muted/60 p-3">
                <div class="flex justify-between">
                    <b>Sebaran titik kegiatan</b><span>↑ Utara</span>
                </div>
                <svg
                    viewBox="-160 -110 320 220"
                    class="h-60 w-full"
                    aria-label="Posisi relatif dan radius area"
                >
                    <path
                        v-for="i in 11"
                        :key="i"
                        :d="
                            'M-160 ' +
                            (i * 20 - 120) +
                            'h320 M' +
                            (i * 30 - 180) +
                            ' -110v220'
                        "
                        stroke="currentColor"
                        opacity=".08"
                    />
                    <circle
                        v-for="p in points.filter((p) => p.a)"
                        :key="'a' + p.id"
                        :cx="p.a?.x"
                        :cy="p.a?.y"
                        :r="p.a?.r"
                        fill="#14b8a6"
                        fill-opacity=".08"
                        stroke="#0d9488"
                        stroke-dasharray="4 3"
                    />
                    <g
                        v-for="(p, i) in points"
                        :key="p.id"
                        class="cursor-pointer"
                        role="button"
                        :aria-label="'Tampilkan bukti titik ' + (i + 1)"
                        tabindex="0"
                        @click="selectPoint(p.id)"
                        @keydown.enter.prevent="selectPoint(p.id)"
                        @keydown.space.prevent="selectPoint(p.id)"
                    >
                        <circle
                            :cx="p.x"
                            :cy="p.y"
                            r="10"
                            :fill="focus === p.id ? '#2563eb' : '#0f766e'"
                            stroke="white"
                        />
                        <text
                            :x="p.x"
                            :y="p.y + 4"
                            text-anchor="middle"
                            font-size="11"
                            fill="white"
                        >
                            {{ i + 1 }}
                        </text>
                    </g>
                </svg>
                <p class="text-xs text-muted-foreground">
                    Titik kegiatan dan batas area
                </p>
            </div>
            <ol class="max-h-96 space-y-2 overflow-auto">
                <li
                    v-for="t in data.tags"
                    :key="t.id"
                    :id="'lokasi-' + t.id"
                    tabindex="-1"
                    class="scroll-mt-4 space-y-1 rounded-lg border p-3 target:border-teal-600 target:ring-2 target:ring-teal-600"
                    :class="{ 'border-blue-500': focus === t.id }"
                    @focus="focus = t.id"
                >
                    <button
                        v-if="t.latitude != null"
                        type="button"
                        class="min-h-11 font-semibold"
                        @click="focus = t.id"
                    >
                        {{ points.findIndex((p) => p.id === t.id) + 1 }} ·
                        {{ labels[t.event] }}
                    </button>
                    <strong v-else>{{ labels[t.event] }}</strong>
                    · {{ quality[t.quality] }}
                    <span
                        v-if="!latest.has(t.id)"
                        class="rounded bg-muted px-1 text-xs"
                        >Sebelum koreksi</span
                    >
                    <p class="text-xs text-muted-foreground">
                        Disimpan {{ activityTime(t.created_at)
                        }}<span v-if="t.actor_name"> · {{ t.actor_name }}</span>
                    </p>
                    <p
                        v-if="!hasEvidenceAccess(t)"
                        class="text-muted-foreground"
                    >
                        Akses bukti lokasi terbatas
                    </p>
                    <template v-else>
                        <p
                            v-if="t.captured_at"
                            class="text-xs text-muted-foreground"
                        >
                            Diambil {{ activityTime(t.captured_at) }}
                        </p>
                        <p v-if="t.area">
                            {{ t.area.name }} ·
                            {{ Math.round(t.area.distance) }} m dari pusat
                        </p>
                        <p v-if="t.reason" class="break-words">
                            {{ t.reason }}
                        </p>
                        <div class="flex flex-wrap gap-x-4">
                            <a
                                v-if="t.latitude != null"
                                target="_blank"
                                rel="noreferrer"
                                class="inline-flex min-h-11 items-center underline"
                                :href="
                                    'https://www.openstreetmap.org/?mlat=' +
                                    t.latitude +
                                    '&mlon=' +
                                    t.longitude
                                "
                                >Buka peta
                                {{
                                    t.accuracy
                                        ? '±' + Math.round(t.accuracy) + ' m'
                                        : ''
                                }}
                                ↗</a
                            >
                            <a
                                v-if="t.has_photo"
                                target="_blank"
                                rel="noreferrer"
                                class="inline-flex min-h-11 items-center underline"
                                :href="scopedUrl(GeoController.photo.url(t.id))"
                                >Lihat foto</a
                            >
                        </div>
                    </template>
                </li>
            </ol>
        </div>
    </section>
</template>
