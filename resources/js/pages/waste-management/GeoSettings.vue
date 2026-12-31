<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import GeoController from '@/actions/App/Http/Controllers/WasteManagement/GeoController';
import { Button } from '@/components/ui/button';
import InfoHint from '@/components/waste-management/InfoHint.vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { labels } from '@/lib/geo';
import type { GeoConfig, EventKey } from '@/lib/geo';
type Area = {
    event: EventKey;
    name: string;
    latitude: number | string;
    longitude: number | string;
    radius: number;
};
const props = defineProps<{
    settings: GeoConfig & { areas: Area[]; roles: string[] };
    roles: { id: string; name: string }[];
}>();
const form = useForm(props.settings);
const { scopedUrl } = useOrganizationContext();
</script>
<template>
    <WasteManagementLayout
        title="Pengaturan lokasi"
        :breadcrumbs="[
            { title: 'Pengaturan lokasi', href: GeoController.settings.url() },
        ]"
        ><Head title="Pengaturan lokasi" />
        <form
            class="mx-auto max-w-5xl space-y-5 p-5 text-sm [&_input]:rounded-md [&_input]:border [&_input]:bg-background [&_input]:px-2 [&_input:not([type=checkbox])]:h-11 [&_select]:h-11 [&_select]:rounded-md [&_select]:border [&_select]:bg-background [&_select]:px-2"
            @submit.prevent="
                form.put(scopedUrl(GeoController.save.url()), {
                    preserveScroll: true,
                })
            "
        >
            <h1 class="text-xl font-semibold">Pengaturan lokasi</h1>
            <section class="space-y-4 rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Kebijakan per kegiatan</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <label
                        v-for="(label, key) in labels"
                        :key="key"
                        class="grid gap-1"
                        >{{ label
                        }}<select v-model="form.modes[key]">
                            <option value="off">Nonaktif</option>
                            <option value="optional">Opsional</option>
                            <option value="required">Wajib</option>
                        </select></label
                    >
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <label
                        >Batas akurasi (m)
                        <input
                            v-model.number="form.accuracy"
                            type="number"
                            min="1"
                            max="5000"
                            class="w-24" /></label
                    ><label
                        ><input v-model="form.exceptions" type="checkbox" />
                        Izinkan tanpa GPS dengan alasan</label
                    >
                </div>
            </section>
            <section class="space-y-4 rounded-xl border bg-card p-5">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">Batas area</h2>
                    <Button
                        type="button"
                        variant="outline"
                        @click="
                            form.areas.push({
                                event: 'record',
                                name: '',
                                latitude: '',
                                longitude: '',
                                radius: 200,
                            })
                        "
                        >Tambah area</Button
                    >
                </div>
                <div
                    v-for="(area, i) in form.areas"
                    :key="i"
                    class="grid gap-2 border-t pt-3 sm:grid-cols-3 [&_input]:w-full"
                >
                    <label
                        >Nama area<input v-model="area.name" required /></label
                    ><label
                        >Kegiatan<select v-model="area.event" class="w-full">
                            <option
                                v-for="(label, key) in labels"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select></label
                    ><label
                        >Lintang<input
                            v-model.number="area.latitude"
                            type="number"
                            step="any"
                            required /></label
                    ><label
                        >Bujur<input
                            v-model.number="area.longitude"
                            type="number"
                            step="any"
                            required /></label
                    ><label
                        >Radius (m)<input
                            v-model.number="area.radius"
                            type="number"
                            min="1"
                            required /></label
                    ><Button
                        type="button"
                        class="self-end"
                        variant="outline"
                        @click="form.areas.splice(i, 1)"
                        >Hapus</Button
                    >
                </div>
            </section>
            <section class="space-y-3 rounded-xl border bg-card p-5">
                <h2 class="font-semibold">Akses koordinat dan foto</h2>
                <p>
                    Pilih peran yang boleh melihat bukti.
                    <InfoHint label="akses bukti lokasi"
                        >Selain pengambil lokasi dan super admin, pilih peran
                        yang boleh melihat bukti pada data yang dapat mereka
                        akses.</InfoHint
                    >
                </p>
                <div class="flex flex-wrap gap-4">
                    <label v-for="role in roles" :key="role.id"
                        ><input
                            v-model="form.roles"
                            type="checkbox"
                            :value="role.id"
                        />
                        {{ role.name }}</label
                    >
                </div>
            </section>
            <p v-if="form.hasErrors" class="text-destructive">
                {{ Object.values(form.errors)[0] }}
            </p>
            <Button :disabled="form.processing">Simpan pengaturan</Button
            ><span v-if="form.recentlySuccessful" class="ml-3">Tersimpan</span>
        </form></WasteManagementLayout
    >
</template>
