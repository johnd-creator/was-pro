<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import Link from '@/components/OrganizationLink.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import routes from '@/routes/waste-management';

interface Props {
    entry: {
        id: string;
        document_number?: string | null;
        quantity?: number | string;
        unit?: string;
        material_type?: string;
        transaction_date?: string;
        can_approve?: boolean;
        can_reject?: boolean;
        can_edit?: boolean;
        rejection_note?: string | null;
    };
    editHref: string;
}
const props = defineProps<Props>();
const { scopedUrl } = useOrganizationContext();
const approval = useForm({ approval_note: '' });
const rejection = useForm({ rejection_note: '' });
const processing = computed(() => approval.processing || rejection.processing);

function approve(): void {
    if (processing.value || !props.entry.can_approve) return;
    if (
        !window.confirm(
            'Setujui ' +
                'transaksi ' +
                (props.entry.document_number || props.entry.id.slice(-12)) +
                ' · ' +
                props.entry.quantity +
                ' ' +
                props.entry.unit +
                '?',
        )
    )
        return;
    approval.post(scopedUrl(routes.faba.movements.approve(props.entry.id)));
}

function reject(): void {
    if (processing.value || !props.entry.can_reject) return;
    if (!rejection.rejection_note.trim()) {
        rejection.setError('rejection_note', 'Alasan penolakan wajib diisi.');
        return;
    }
    if (
        !window.confirm(
            'Tolak ' +
                'transaksi ' +
                (props.entry.document_number || props.entry.id.slice(-12)) +
                ' · ' +
                props.entry.quantity +
                ' ' +
                props.entry.unit +
                '?',
        )
    )
        return;
    rejection.post(scopedUrl(routes.faba.movements.reject(props.entry.id)));
}
</script>
<template>
    <Card
        v-if="entry.can_approve || entry.can_reject || entry.rejection_note"
        class="rounded-xl shadow-sm"
    >
        <CardHeader><CardTitle>Persetujuan transaksi</CardTitle></CardHeader>
        <CardContent class="space-y-4">
            <div v-if="entry.rejection_note" class="space-y-2">
                <p class="font-medium">Alasan penolakan</p>
                <p
                    class="break-words whitespace-pre-wrap text-muted-foreground"
                >
                    {{ entry.rejection_note }}
                </p>
                <Button v-if="entry.can_edit" as-child class="min-h-11"
                    ><Link :href="editHref">Perbaiki transaksi</Link></Button
                >
            </div>
            <Button
                v-if="entry.can_approve"
                class="min-h-11 w-full sm:w-auto"
                :disabled="processing || !!rejection.rejection_note.trim()"
                @click="approve"
            >
                {{ approval.processing ? 'Menyetujui…' : 'Setujui transaksi' }}
            </Button>
            <InputError role="alert" :message="approval.errors.approval_note" />
            <form
                v-if="entry.can_reject"
                class="grid gap-3 border-t pt-4"
                @submit.prevent="reject"
            >
                <Label for="rejection_note"
                    >Alasan penolakan (wajib jika menolak)</Label
                >
                <Textarea
                    id="rejection_note"
                    v-model="rejection.rejection_note"
                    aria-describedby="rejection-error"
                    :aria-invalid="!!rejection.errors.rejection_note"
                    :disabled="processing"
                    @input="rejection.clearErrors('rejection_note')"
                />
                <InputError
                    id="rejection-error"
                    role="alert"
                    :message="rejection.errors.rejection_note"
                />
                <p
                    v-if="entry.can_approve && rejection.rejection_note.trim()"
                    class="text-sm text-muted-foreground"
                >
                    Hapus alasan penolakan jika ingin menyetujui transaksi.
                </p>
                <Button
                    class="min-h-11 sm:justify-self-start"
                    variant="destructive"
                    type="submit"
                    :disabled="processing"
                >
                    {{
                        rejection.processing
                            ? 'Menolak…'
                            : 'Tolak dan minta perbaikan'
                    }}
                </Button>
            </form>
        </CardContent>
    </Card>
</template>
