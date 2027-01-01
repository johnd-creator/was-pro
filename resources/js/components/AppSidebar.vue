<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import AppVersion from '@/components/AppVersion.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import Link from '@/components/OrganizationLink.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useOrganizationContext } from '@/composables/useOrganizationContext';
import {
    appFooterNavigationItems,
    appNavigationItems,
} from '@/lib/app-navigation';
import { dashboard as dashboardRoute } from '@/routes';
const { context } = useOrganizationContext();
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        class="border-none bg-sidebar text-sidebar-foreground shadow-2xl shadow-slate-950/10"
    >
        <SidebarHeader
            class="border-b border-sidebar-border/70 pb-3 max-[769px]:pr-14"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link
                            aria-label="Beranda WASPRO"
                            :href="dashboardRoute()"
                        >
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <p
                class="mt-1 px-2 text-xs leading-tight font-semibold text-sidebar-foreground/70 group-data-[collapsible=icon]:hidden min-[769px]:hidden"
            >
                {{
                    context?.is_global
                        ? 'Administrasi global'
                        : (context?.organization?.name ?? 'WASPRO')
                }}
                <span v-if="context?.organization && !context.is_global">
                    · {{ context.organization.code }}</span
                >
            </p>
        </SidebarHeader>

        <SidebarContent>
            <nav aria-label="Menu utama">
                <NavMain :items="appNavigationItems" />
            </nav>
        </SidebarContent>

        <SidebarFooter>
            <NavMain :items="appFooterNavigationItems" />
            <NavUser /><AppVersion
                class="px-2 pb-1 text-sidebar-foreground/75 group-data-[collapsible=icon]:hidden"
            />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
