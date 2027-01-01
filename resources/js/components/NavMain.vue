<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import Link from '@/components/OrganizationLink.vue';
import {
    useSidebar,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavItem, NavItemWithRequiredHref } from '@/types';

const props = defineProps<{
    items: NavItem[];
}>();

const { state, isMobile, setOpenMobile } = useSidebar();
const compact = computed(() => !isMobile.value && state.value === 'collapsed');
const { currentUrl, isCurrentUrl } = useCurrentUrl();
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

const getDefaultCollapsed = (title: string) => {
    const role = (user.value as { role_slug?: string } | undefined)?.role_slug;
    return role !== 'operator' || title !== 'FABA';
};

const isSectionCollapsed = (title: string): boolean => {
    return (
        !compact.value &&
        (collapsedSections.value[title] ?? getDefaultCollapsed(title))
    );
};

const toggleSection = (title: string) => {
    collapsedSections.value = {
        ...collapsedSections.value,
        [title]: !isSectionCollapsed(title),
    };
    storeState(collapsedSections.value);
};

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
const activeItem = computed(() => {
    const items = visibleItems.value
        .flatMap((item) => item.items ?? [item])
        .filter(hasHref);
    return items
        .filter((item) => {
            const path = toUrl(item.href).split('?')[0];
            return (
                isCurrentUrl(item.href) ||
                currentUrl.value.startsWith(path + '/')
            );
        })
        .sort((a, b) => toUrl(b.href).length - toUrl(a.href).length)[0];
});

watch(
    activeItem,
    (item) => {
        if (!item) return;
        const section = sectionItems.value.find((group) =>
            group.items?.includes(item),
        );
        if (section) collapsedSections.value[section.title] = false;
    },
    { immediate: true },
);

function destination(item: NavItemWithRequiredHref) {
    return isCurrentUrl(item.href) ? page.url : item.href;
}

function closeDrawer(event: MouseEvent) {
    if (
        isMobile.value &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.shiftKey &&
        !event.altKey
    )
        setOpenMobile(false);
}
</script>

<template>
    <div class="space-y-2 px-2 py-2">
        <SidebarMenu v-if="directItems.length > 0" class="gap-1">
            <SidebarMenuItem v-for="item in directItems" :key="item.title">
                <SidebarMenuButton
                    as-child
                    size="lg"
                    :tooltip="item.title"
                    :is-active="activeItem === item"
                    class="h-auto min-h-11 rounded-lg px-3 py-2 text-sidebar-foreground/90 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground data-[active=true]:bg-sidebar-primary data-[active=true]:font-semibold data-[active=true]:text-sidebar-primary-foreground"
                >
                    <Link
                        :href="destination(item)"
                        :aria-label="item.title"
                        :aria-current="
                            activeItem === item
                                ? isCurrentUrl(item.href)
                                    ? 'page'
                                    : 'location'
                                : undefined
                        "
                        @click="closeDrawer"
                    >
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
                v-if="!compact"
                as="button"
                type="button"
                :aria-expanded="!isSectionCollapsed(section.title)"
                class="flex min-h-11 w-full cursor-pointer items-center justify-between px-2 text-xs font-semibold tracking-wider text-sidebar-foreground/75 uppercase transition-colors select-none hover:text-sidebar-foreground/88"
                @click="toggleSection(section.title)"
            >
                <span>{{ section.title }}</span>
                <component
                    :is="
                        isSectionCollapsed(section.title)
                            ? ChevronRight
                            : ChevronDown
                    "
                    class="size-4"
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
                            :tooltip="item.title"
                            :is-active="activeItem === item"
                            class="h-auto min-h-11 rounded-lg px-3 py-2 text-sidebar-foreground/90 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground data-[active=true]:bg-sidebar-primary data-[active=true]:font-semibold data-[active=true]:text-sidebar-primary-foreground"
                        >
                            <Link
                                :href="destination(item)"
                                :aria-label="item.title"
                                :aria-current="
                                    activeItem === item
                                        ? isCurrentUrl(item.href)
                                            ? 'page'
                                            : 'location'
                                        : undefined
                                "
                                @click="closeDrawer"
                            >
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
