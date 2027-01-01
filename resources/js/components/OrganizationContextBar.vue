<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { onMounted, onUnmounted } from 'vue';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import { appNavigationItems } from '@/lib/app-navigation';
import { organizationDestination } from '@/lib/organization-context';
import { dashboard } from '@/routes';

defineProps<{ roleLabel: string }>();
const page = usePage();
const { context, scopedUrl } = useOrganizationContext();
let removeListener: (() => void) | undefined;
onMounted(() => {
    removeListener = router.on('before', (event) => {
        const url = event.detail.visit.url;
        event.detail.visit.url = new URL(
            scopedUrl(url.href),
            window.location.origin,
        );
    });
});
onUnmounted(() => removeListener?.());

function selectOrganization(event: Event): void {
    const select = event.target as HTMLSelectElement;
    const id = select.value;
    const current = context.value;
    select.value = current?.organization?.id ?? '';
    if (
        !current?.can_select ||
        id === current.organization?.id ||
        !current.choices.some((choice) => choice.id === id)
    )
        return;
    const destinations = current.is_global
        ? []
        : appNavigationItems.flatMap(
              (group) =>
                  group.items?.flatMap((item) =>
                      typeof item.href === 'string' ? [item.href] : [],
                  ) ?? [],
          );
    router.get(
        organizationDestination(page.url, destinations, dashboard.url(), id),
        {},
        { preserveState: false, preserveScroll: false, replace: true },
    );
}
</script>

<template>
    <section aria-label="Konteks organisasi" class="contents">
        <div
            class="order-1 min-w-0 flex-1 text-sm leading-tight text-foreground"
        >
            <p v-if="context?.is_global" class="font-semibold">
                Administrasi global
            </p>
            <p
                v-else-if="context?.organization"
                class="font-semibold wrap-anywhere"
            >
                {{ context.organization.name }}
                <span class="font-normal text-muted-foreground"
                    >({{ context.organization.code }})</span
                >
            </p>
            <p
                v-else-if="context"
                class="text-xs font-medium text-amber-800 dark:text-amber-200"
            >
                {{
                    context.can_select
                        ? 'Pilih organisasi'
                        : 'Organisasi belum ditetapkan'
                }}
            </p>
            <p class="text-xs text-muted-foreground">
                {{ roleLabel === 'Coordinator' ? 'Koordinator' : roleLabel }}
            </p>
        </div>
        <label
            v-if="context?.can_select && page.component !== 'Dashboard'"
            class="order-3 flex w-full min-w-0 items-center gap-2 sm:order-1 sm:w-auto sm:max-w-[42%]"
        >
            <span class="shrink-0 text-xs font-medium text-muted-foreground">{{
                context.is_global ? 'B3 dan FABA' : 'Ganti unit'
            }}</span>
            <select
                aria-label="Pilih organisasi operasional"
                :value="context.organization?.id ?? ''"
                class="min-h-11 w-full max-w-72 min-w-0 truncate rounded-lg border border-input bg-card px-1 text-base sm:px-2 sm:text-sm"
                @change="selectOrganization"
            >
                <option value="" disabled>Pilih organisasi</option>
                <option
                    v-for="organization in context.choices"
                    :key="organization.id"
                    :value="organization.id"
                >
                    {{ organization.name }} ({{ organization.code }})
                </option>
            </select>
        </label>
    </section>
</template>
