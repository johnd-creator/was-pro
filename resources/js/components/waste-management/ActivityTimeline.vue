<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { activityTime, eventTitle } from '@/lib/activity';
import type { Activity } from '@/lib/activity';
import { locationEvidence } from '@/lib/geo';
import type { GeoPoint } from '@/lib/geo';
defineProps<{ journey?: boolean }>();
const modules: Record<string, string> = {
    waste_records: 'Catatan',
    waste_hauling_plans: 'Rencana',
    waste_haulings: 'Pengangkutan',
};
const page = usePage();
type JourneyEvent = Activity & { module?: string; reference_id?: string };
const events = computed(() => {
    const findEvidence = locationEvidence(
        (page.props.locations as { tags?: GeoPoint[] } | undefined)?.tags ?? [],
    );
    const activity = page.props.activity as JourneyEvent[] | undefined;
    return activity?.map((event) => ({
        ...event,
        evidence: findEvidence(event),
    }));
});
function note(event: Activity) {
    const a = event.after;
    if (a?.schedule_decision !== event.before?.schedule_decision)
        return [
            a?.requested_date ?? a?.planned_date,
            a?.reschedule_reason,
            a?.schedule_note,
        ]
            .filter(Boolean)
            .join(' · ');
    return a?.rejection_reason || a?.closure_reason || a?.approval_notes;
}
</script>
<template>
    <section
        v-if="events?.length"
        class="mx-4 mb-6 rounded-xl border bg-card p-5"
    >
        <h2 class="mb-4 font-semibold">
            {{ journey ? 'Perjalanan limbah' : 'Riwayat aktivitas' }}
        </h2>
        <ol class="ml-1 border-l pl-5">
            <li
                v-for="event in events"
                :key="event.id"
                class="relative pb-5 text-sm last:pb-0"
            >
                <span
                    class="absolute top-1 -left-[25px] size-2.5 rounded-full bg-teal-600 ring-4 ring-background"
                ></span>
                <div class="flex flex-wrap justify-between gap-1">
                    <strong
                        ><span v-if="journey"
                            >{{ modules[event.module ?? ''] }} · </span
                        >{{ eventTitle(event)
                        }}<span v-if="journey && event.after?.quantity">
                            ·
                            {{
                                Number(event.after.quantity).toLocaleString(
                                    'id-ID',
                                )
                            }}
                            {{ event.after.unit }}</span
                        ></strong
                    ><time class="text-xs text-muted-foreground">{{
                        activityTime(event.occurred_at)
                    }}</time>
                </div>
                <p>
                    {{ event.actor_name || 'Pelaku tidak tercatat' }}
                    <span v-if="event.actor_role" class="text-muted-foreground"
                        >· {{ event.actor_role }}</span
                    >
                </p>
                <p
                    v-if="note(event)"
                    class="mt-1 break-words text-muted-foreground"
                >
                    {{ note(event) }}
                </p>
                <div
                    v-if="event.evidence"
                    class="flex flex-wrap items-center gap-x-2"
                >
                    <template v-if="event.evidence.id != null">
                        <a
                            class="inline-flex min-h-11 items-center font-medium text-teal-700 underline underline-offset-4 dark:text-teal-400"
                            :href="'#lokasi-' + event.evidence.id"
                            >{{ event.evidence.label }}</a
                        >
                        <span
                            v-if="event.evidence.later"
                            class="text-xs text-muted-foreground"
                            >Ditambahkan setelah kejadian</span
                        >
                    </template>
                    <span v-else class="mt-1 text-xs text-muted-foreground"
                        >Akses bukti lokasi terbatas</span
                    >
                </div>
            </li>
        </ol>
        <p v-if="!journey && events.length === 50" class="mt-4 text-sm">
            50 aktivitas terbaru
        </p>
    </section>
</template>
