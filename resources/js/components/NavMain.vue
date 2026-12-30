<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem, NavItemWithRequiredHref } from '@/types';

const props = defineProps<{
    items: NavItem[];
}>();

const { isCurrentUrl } = useCurrentUrl();
const page = usePage();
const user = computed(() => page.props.auth?.user);

// Collapsible sections state with localStorage persistence
const STORAGE_KEY = 'sidebar-sections-state';

const getStoredState = (): Record<string, boolean> => {
    if (typeof window === 'undefined') return {};
    try {
        const stored = localStorage.getItem(STORAGE_KEY);
        return stored ? JSON.parse(stored) : {};
    } catch {
        return {};
    }
};

const storeState = (state: Record<string, boolean>) => {
    if (typeof window === 'undefined') return;
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    } catch {
        // Ignore storage errors
    }
};

const collapsedSections = ref<Record<string, boolean>>(getStoredState());

// Smart default collapse states based on section importance
const getDefaultCollapsed = (title: string): boolean => {
    const stored = getStoredState();
    if (stored[title] !== undefined) {
        return stored[title];
    }

    // Smart defaults
    const alwaysExpanded = ['Dashboard', 'Operasional Limbah'];
    const alwaysCollapsed = ['Data Master', 'Administrasi'];

    if (alwaysExpanded.includes(title)) return false;
    if (alwaysCollapsed.includes(title)) return true;

    return false; // Default to expanded
};

const isSectionCollapsed = (title: string): boolean => {
    return collapsedSections.value[title] ?? getDefaultCollapsed(title);
};

const toggleSection = (title: string) => {
    collapsedSections.value = {
        ...collapsedSections.value,
        [title]: !isSectionCollapsed(title),
    };
    storeState(collapsedSections.value);
};

// Watch for changes and persist
watch(
    collapsedSections,
    (newState) => {
        storeState(newState);
    },
    { deep: true },
);

function canView(item: NavItem): boolean {
    if (
        item.roles &&
        (user.value?.is_super_admin ||
            !item.roles.includes(
                (user.value as { role_slug?: string })?.role_slug ?? '',
            ))
    )
        return false;
    if (item.capability && page.props[item.capability] !== true) {
        return false;
    }

    if (user.value?.is_super_admin === true) {
        return true;
    }

    if (item.permission && user.value?.permissions?.includes(item.permission)) {
        return true;
    }

    if (
        item.permissions &&
        item.permissions.some((permission) =>
            user.value?.permissions?.includes(permission),
        )
    ) {
        return true;
    }

    if (!item.permission && !item.permissions) {
        return true;
    }

    return false;
}

function filterVisibleItems(items: NavItem[]): NavItem[] {
    return items
        .map((item) => ({
            ...item,
            items: item.items ? filterVisibleItems(item.items) : undefined,
        }))
        .filter((item) => {
            if (item.labelOnly) {
                return !!item.items && item.items.length > 0;
            }

            if (item.items && item.items.length > 0) {
                return true;
            }

            return canView(item);
        });
}

function hasHref(item: NavItem): item is NavItemWithRequiredHref {
    return !!item.href;
}

function isDirectItem(item: NavItem): item is NavItemWithRequiredHref {
    return hasHref(item) && !item.items;
}

const visibleItems = computed(() => {
    const visible = filterVisibleItems(props.items);
    const role = (user.value as { role_slug?: string } | undefined)?.role_slug;
    const operator = role === 'operator';
    const home = operator
        ? 'Hari ini'
        : role === 'coordinator'
          ? 'Pekerjaan tim'
          : role === 'supervisor'
            ? 'Perlu ditinjau'
            : 'Dashboard';
    return visible.flatMap((item): NavItem[] => {
        if (item.title === 'Dashboard') return [{ ...item, title: home }];
        if (operator && item.title === 'Limbah B3') {
            return (item.items ?? []).map((child) => ({
                ...child,
                title:
                    child.title === 'Catatan Limbah B3'
                        ? 'Catatan saya'
                        : child.title === 'Rencana Angkut'
                          ? 'Jadwal angkut'
                          : child.title === 'Pengangkutan Limbah B3'
                            ? 'Realisasi saya'
                            : child.title,
            }));
        }
        return [item];
    });
});

const directItems = computed(() => visibleItems.value.filter(isDirectItem));

const sectionItems = computed<NavItem[]>(() =>
    visibleItems.value.filter((item) => item.items && item.items.length > 0),
);
</script>

<template>
    <div class="space-y-3 px-2 py-2">
        <SidebarMenu v-if="directItems.length > 0" class="gap-1">
            <SidebarMenuItem v-for="item in directItems" :key="item.title">
                <SidebarMenuButton
                    as-child
                    size="lg"
                    :is-active="isCurrentUrl(item.href)"
                    class="group/direct h-auto rounded-xl border border-transparent bg-transparent px-3 py-2.5 text-sidebar-foreground/88 transition-all duration-200 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground data-[active=true]:border-sidebar-primary/20 data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground data-[active=true]:shadow-lg data-[active=true]:shadow-emerald-950/20"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" class="size-4" />
                        <span
                            class="text-sm font-semibold text-current group-data-[collapsible=icon]:hidden"
                            >{{ item.title }}</span
                        >
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>

        <SidebarGroup
            v-for="section in sectionItems"
            :key="section.title"
            class="px-0 py-0"
        >
            <SidebarGroupLabel
                as="button"
                type="button"
                :aria-expanded="!isSectionCollapsed(section.title)"
                class="flex min-h-11 w-full cursor-pointer items-center justify-between px-2 text-[11px] font-semibold tracking-[0.18em] text-sidebar-foreground/75 uppercase transition-colors select-none hover:text-sidebar-foreground/88"
                @click="toggleSection(section.title)"
            >
                <span>{{ section.title }}</span>
                <component
                    :is="
                        isSectionCollapsed(section.title)
                            ? ChevronRight
                            : ChevronDown
                    "
                    class="size-3 transition-transform duration-200"
                />
            </SidebarGroupLabel>
            <SidebarMenu
                v-show="!isSectionCollapsed(section.title)"
                class="gap-1"
            >
                <SidebarMenuItem
                    v-for="item in section.items"
                    :key="`${section.title}-${item.title}`"
                >
                    <template v-if="hasHref(item)">
                        <SidebarMenuButton
                            as-child
                            :is-active="isCurrentUrl(item.href)"
                            class="group/item h-auto rounded-xl px-3 py-2 text-sidebar-foreground/78 transition-all duration-200 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-semibold data-[active=true]:text-sidebar-accent-foreground"
                        >
                            <Link :href="item.href">
                                <component :is="item.icon" class="size-4" />
                                <span
                                    class="text-sm font-medium text-current group-data-[collapsible=icon]:hidden"
                                    >{{ item.title }}</span
                                >
                            </Link>
                        </SidebarMenuButton>
                    </template>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    </div>
</template>
