<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { activityTime, eventTitle } from '@/lib/activity';
import type { Activity } from '@/lib/activity';
const page = usePage();
const events = computed(() => page.props.activity as Activity[] | undefined);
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
        <h2 class="mb-4 font-semibold">Riwayat aktivitas</h2>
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
                    <strong>{{ eventTitle(event) }}</strong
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
            </li>
        </ol>
        <p v-if="events.length === 50" class="mt-4 text-sm">
            50 aktivitas terbaru
        </p>
    </section>
</template>
