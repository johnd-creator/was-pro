<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { handover } from '@/routes/waste-management';
import type { ShiftPanel, Claim } from '@/types/hauling-plan';
interface Props {
    panel: ShiftPanel;
    plan: string;
    claim?: Claim | null;
}
const props = defineProps<Props>();
const open = ref(false);
const refreshNeeded = ref(false);
function refreshStatus() {
    router.reload({
        onSuccess: () => {
            refreshNeeded.value = false;
            form.clearErrors();
            open.value = false;
            form.reset();
        },
    });
}
const form = useForm({ action: '', recipient: '', reason: '', version: 0 });
function send(action: string) {
    if (form.processing || refreshNeeded.value) return;
    if (!navigator.onLine) {
        refreshNeeded.value = true;
        return;
    }
    form.action = action;
    form.version = props.claim?.version ?? 0;
    form.post(handover.url(props.plan), {
        preserveScroll: true,
        onFinish: () => {
            if (!navigator.onLine) refreshNeeded.value = true;
        },
        errorBag: 'shift' + props.plan,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}
</script>
<template>
    <div class="min-w-0 space-y-2 text-sm">
        <p class="wrap-anywhere">
            {{
                claim
                    ? 'Sedang dikerjakan · ' +
                      (claim.owner ?? 'Petugas tidak tersedia') +
                      ' · ' +
                      claim.at
                    : 'Belum diambil'
            }}
        </p>
        <p v-if="refreshNeeded" role="alert">
            Koneksi terputus. Periksa status tugas sebelum mencoba lagi.
            <button
                type="button"
                class="min-h-11 underline"
                @click="refreshStatus"
            >
                Muat ulang status
            </button>
        </p>
        <p v-if="claim?.recipient">Menunggu konfirmasi {{ claim.recipient }}</p>
        <p
            v-if="
                claim?.reason &&
                (claim.mine || claim.offered || panel.supervisor)
            "
            class="wrap-anywhere"
        >
            {{ claim.reason }}
        </p>
        <button
            v-if="!claim && !panel.supervisor"
            class="min-h-11 rounded-lg border px-3"
            :disabled="form.processing"
            @click="send('claim')"
        >
            Ambil tugas
        </button>
        <button
            v-else-if="claim?.offered"
            class="min-h-11 rounded-lg border px-3"
            :disabled="form.processing"
            @click="send('accept')"
        >
            Terima tugas
        </button>
        <template v-else-if="panel.supervisor || claim?.mine">
            <button
                class="min-h-11 underline"
                :aria-expanded="open"
                @click="open = !open"
            >
                {{
                    panel.supervisor
                        ? 'Atur petugas'
                        : claim?.recipient
                          ? 'Batalkan penyerahan'
                          : 'Serahkan tugas'
                }}
            </button>
            <form
                v-if="open"
                class="grid gap-2"
                @submit.prevent="
                    send(
                        panel.supervisor
                            ? 'assign'
                            : claim?.recipient
                              ? 'withdraw'
                              : 'offer',
                    )
                "
            >
                <select
                    v-if="panel.supervisor || !claim?.recipient"
                    v-model="form.recipient"
                    required
                    aria-label="Penerima"
                    class="min-h-11 max-w-full rounded border bg-background"
                >
                    <option value="">Pilih penerima</option>
                    <option
                        v-for="member in panel.members"
                        :key="member.id"
                        :value="member.id"
                    >
                        {{ member.name }}
                    </option>
                </select>
                <input
                    v-model="form.reason"
                    required
                    maxlength="300"
                    aria-label="Alasan"
                    class="min-h-11 rounded border px-2"
                    placeholder="Alasan perubahan"
                />
                <button
                    :disabled="form.processing"
                    class="min-h-11 rounded bg-primary px-3 text-primary-foreground"
                >
                    {{
                        panel.supervisor
                            ? 'Tetapkan petugas'
                            : claim?.recipient
                              ? 'Batalkan penyerahan'
                              : 'Serahkan tugas'
                    }}
                </button>
            </form></template
        >
        <p v-if="form.hasErrors" role="alert">
            {{ Object.values(form.errors)[0] }}
            <button class="underline" @click="router.reload()">
                Muat ulang
            </button>
        </p>
    </div>
</template>
