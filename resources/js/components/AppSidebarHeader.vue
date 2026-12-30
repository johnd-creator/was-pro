<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Bell, ChevronDown, Moon, Sun } from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { index as notificationIndex } from '@/actions/App/Http/Controllers/WasteManagement/OperationalInboxController';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import Link from '@/components/OrganizationLink.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { SidebarTrigger } from '@/components/ui/sidebar';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useAppearance } from '@/composables/useAppearance';
import { getInitials } from '@/composables/useInitials';
import { dashboard as dashboardRoute } from '@/routes';
import type { BreadcrumbItem, User } from '@/types';

const page = usePage();
const { resolvedAppearance, updateAppearance } = useAppearance();

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

// Clock state
const currentTime = ref('');
const currentDate = ref('');

const updateClock = () => {
    const now = new Date();
    currentTime.value = now.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
    currentDate.value = now.toLocaleDateString('id-ID', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
};

let clockInterval: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    updateClock();
    clockInterval = setInterval(updateClock, 1000);
});

onUnmounted(() => {
    if (clockInterval) {
        clearInterval(clockInterval);
    }
});

// Get header metadata from page props
const header = computed(
    () =>
        page.props?.header as
            | {
                  organization_name: string;
                  timezone: string;
                  current_date: string;
                  current_time: string;
                  risk_status: 'normal' | 'warning' | 'critical';
                  user: {
                      name: string;
                      email: string;
                      role: string;
                  };
              }
            | undefined,
);

// Get notification summary
const notificationSummary = computed(
    () =>
        page.props?.notificationSummary as
            | {
                  total_count: number;
                  expired_waste_count: number;
                  expiring_soon_waste_count: number;
                  pending_waste_approvals_count: number;
                  pending_faba_approvals_count: number;
                  faba_warnings_count: number;
              }
            | undefined,
);

const notificationContext = computed(
    () =>
        page.props.notificationContext as
            | { month: string; as_of: string; organization_id: string }
            | null
            | undefined,
);

// Get user from page props
const user = computed(() => page.props?.auth?.user as User | undefined);

const isDashboardPage = computed(() => page.component === 'Dashboard');
const isOperatorDashboard = computed(
    () => isDashboardPage.value && page.props?.taskContext === 'operator',
);
const isSuperAdmin = computed(() => user.value?.is_super_admin === true);
const organizationContext = computed(
    () =>
        page.props?.organizationContext as
            | {
                  organization: {
                      id: string;
                      name: string;
                      code: string;
                  } | null;
                  can_select: boolean;
              }
            | undefined,
);
const userRoleLabel = computed(
    () =>
        (user.value as { role_name?: string | null } | undefined)?.role_name ??
        header.value?.user?.role ??
        'User',
);
const userContextLabel = computed(() => {
    const orgName =
        organizationContext.value?.organization?.name ??
        header.value?.organization_name;
    return orgName
        ? `${orgName} · ${userRoleLabel.value}`
        : userRoleLabel.value;
});
const isDarkAppearance = computed(() => resolvedAppearance.value === 'dark');
const appearanceToggleLabel = computed(() =>
    isDarkAppearance.value ? 'Ubah ke mode terang' : 'Ubah ke mode gelap',
);
const appearanceToggleIcon = computed(() =>
    isDarkAppearance.value ? Sun : Moon,
);

const dashboardFilters = computed(
    () =>
        page.props?.filters as
            | {
                  month: string | null;
                  organization_id: string | null;
              }
            | undefined,
);

const availableMonths = computed(
    () =>
        (page.props?.availableMonths as
            | Array<{
                  value: string;
                  label: string;
              }>
            | undefined) ?? [],
);

const availableOrganizations = computed(
    () =>
        (page.props?.availableOrganizations as
            | Array<{
                  id: string;
                  name: string;
                  code: string;
              }>
            | undefined) ?? [],
);

const snapshotForm = reactive({
    month: '',
    organization_id: '',
});

const monthPickerOpen = ref(false);
const activePickerYear = ref<number>(new Date().getFullYear());

const availableYearMonths = computed(() => {
    return availableMonths.value.reduce<Record<number, Set<number>>>(
        (accumulator, month) => {
            const [year, monthNumber] = month.value.split('-').map(Number);

            if (!accumulator[year]) {
                accumulator[year] = new Set<number>();
            }

            accumulator[year].add(monthNumber);

            return accumulator;
        },
        {},
    );
});

const availableYears = computed(() =>
    Object.keys(availableYearMonths.value)
        .map(Number)
        .sort((left, right) => right - left),
);

const monthGrid = computed(() => {
    const formatter = new Intl.DateTimeFormat('id-ID', { month: 'short' });

    return Array.from({ length: 12 }, (_, index) => {
        const monthNumber = index + 1;
        const isAvailable =
            availableYearMonths.value[activePickerYear.value]?.has(
                monthNumber,
            ) ?? false;
        const value = `${activePickerYear.value}-${String(monthNumber).padStart(2, '0')}`;

        return {
            value,
            monthNumber,
            label: formatter.format(new Date(activePickerYear.value, index, 1)),
            isAvailable,
            isSelected: snapshotForm.month === value,
        };
    });
});

watch(
    dashboardFilters,
    (filters) => {
        snapshotForm.month = filters?.month ?? '';
        snapshotForm.organization_id = filters?.organization_id ?? '';

        if (filters?.month) {
            // Handle both string format (YYYY-MM) and numeric month values
            const monthValue = String(filters.month);
            const yearMatch = monthValue.match(/^(\d{4})-/);
            if (yearMatch) {
                // String format: YYYY-MM
                activePickerYear.value = Number(yearMatch[1]);
            } else if (!isNaN(Number(monthValue))) {
                // Numeric month format - use current year or first available year
                activePickerYear.value =
                    availableYears.value.length > 0
                        ? availableYears.value[0]
                        : new Date().getFullYear();
            }
        } else if (availableYears.value.length > 0) {
            activePickerYear.value = availableYears.value[0];
        }
    },
    { immediate: true },
);

function applyDashboardFilters(): void {
    const payload: Record<string, string> = {};

    if (snapshotForm.month) {
        payload.month = snapshotForm.month;
    }

    if (isSuperAdmin.value && snapshotForm.organization_id) {
        payload.organization_id = snapshotForm.organization_id;
    }

    router.get(dashboardRoute(), payload, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function selectMonth(value: string): void {
    snapshotForm.month = value;
    monthPickerOpen.value = false;
    applyDashboardFilters();
}

function selectOrganization(value: unknown): void {
    snapshotForm.organization_id = value == null ? '' : String(value);
    applyDashboardFilters();
}

function showPreviousYear(): void {
    const currentYearIndex = availableYears.value.indexOf(
        activePickerYear.value,
    );

    if (
        currentYearIndex === -1 ||
        currentYearIndex === availableYears.value.length - 1
    ) {
        return;
    }

    activePickerYear.value = availableYears.value[currentYearIndex + 1];
}

function showNextYear(): void {
    const currentYearIndex = availableYears.value.indexOf(
        activePickerYear.value,
    );

    if (currentYearIndex <= 0) {
        return;
    }

    activePickerYear.value = availableYears.value[currentYearIndex - 1];
}

function monthButtonClass(isSelected: boolean, isAvailable: boolean): string {
    if (isSelected) {
        return 'bg-slate-900 text-white shadow-sm shadow-slate-300/60 dark:bg-slate-100 dark:text-slate-950 dark:shadow-slate-950/20';
    }

    if (isAvailable) {
        return 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800';
    }

    return 'cursor-not-allowed bg-slate-50 text-slate-300 dark:bg-slate-950 dark:text-slate-700';
}

function toggleAppearance(): void {
    updateAppearance(isDarkAppearance.value ? 'light' : 'dark');
}
</script>

<template>
    <header
        class="flex min-h-16 shrink-0 flex-wrap items-center justify-between gap-x-2 gap-y-2 border-b border-sidebar-border/70 bg-white px-4 py-2 md:px-5 lg:gap-x-4 dark:bg-slate-950"
    >
        <div class="contents">
            <div
                class="order-1 flex min-w-0 flex-1 items-center gap-2 overflow-hidden text-slate-500 dark:text-slate-300"
            >
                <SidebarTrigger class="-ml-1" />
                <template v-if="breadcrumbs && breadcrumbs.length > 0">
                    <Breadcrumbs :breadcrumbs="breadcrumbs" />
                </template>
            </div>

            <div
                v-if="isDashboardPage && !isOperatorDashboard && isSuperAdmin"
                class="order-3 flex w-full min-w-0 flex-wrap items-center gap-2 lg:order-2 lg:ml-2 lg:w-auto lg:justify-end"
            >
                <DropdownMenu v-model:open="monthPickerOpen">
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="sm"
                            class="h-11 min-w-0 flex-1 justify-between sm:w-[170px] sm:flex-none"
                        >
                            <span class="truncate">
                                {{
                                    availableMonths.find(
                                        (month) =>
                                            month.value === snapshotForm.month,
                                    )?.label ?? 'Pilih bulan'
                                }}
                            </span>
                            <ChevronDown class="h-4 w-4 text-slate-500" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        class="wm-dropdown-surface w-[280px] rounded-xl p-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <Button
                                variant="ghost"
                                size="sm"
                                class="h-8 px-2"
                                :disabled="
                                    availableYears.indexOf(activePickerYear) ===
                                    availableYears.length - 1
                                "
                                @click="showPreviousYear"
                            >
                                Tahun -
                            </Button>
                            <div
                                class="text-sm font-semibold text-slate-900 dark:text-slate-100"
                            >
                                {{ activePickerYear }}
                            </div>
                            <Button
                                variant="ghost"
                                size="sm"
                                class="h-8 px-2"
                                :disabled="
                                    availableYears.indexOf(activePickerYear) <=
                                    0
                                "
                                @click="showNextYear"
                            >
                                Tahun +
                            </Button>
                        </div>

                        <div class="mt-3 grid grid-cols-3 gap-2">
                            <button
                                v-for="month in monthGrid"
                                :key="month.value"
                                type="button"
                                class="rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                                :class="
                                    monthButtonClass(
                                        month.isSelected,
                                        month.isAvailable,
                                    )
                                "
                                :disabled="!month.isAvailable"
                                @click="selectMonth(month.value)"
                            >
                                {{ month.label }}
                            </button>
                        </div>
                    </DropdownMenuContent>
                </DropdownMenu>

                <Select
                    v-if="isSuperAdmin"
                    :model-value="snapshotForm.organization_id"
                    @update:model-value="selectOrganization"
                >
                    <SelectTrigger class="h-11 w-full min-w-0 sm:w-[220px]">
                        <SelectValue placeholder="Pilih organisasi" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="organization in availableOrganizations"
                            :key="organization.id"
                            :value="organization.id"
                        >
                            {{ organization.name }} ({{ organization.code }})
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>

        <div
            class="order-2 flex shrink-0 items-center gap-1 sm:gap-3 lg:order-3"
        >
            <div class="hidden flex-col items-end text-xs xl:flex">
                <div
                    class="font-semibold text-slate-900 tabular-nums dark:text-slate-100"
                >
                    {{ currentTime }}
                </div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400">
                    {{ currentDate }} · {{ header?.timezone ?? 'WIB' }}
                </div>
            </div>

            <Button
                variant="ghost"
                size="icon"
                class="wm-trigger-ghost size-11 shrink-0 rounded-full"
                :aria-label="appearanceToggleLabel"
                :title="appearanceToggleLabel"
                @click="toggleAppearance"
            >
                <component :is="appearanceToggleIcon" class="h-4 w-4" />
                <span class="sr-only">{{ appearanceToggleLabel }}</span>
            </Button>

            <Button
                v-if="notificationContext?.organization_id"
                as-child
                variant="ghost"
                size="icon"
                class="wm-trigger-ghost relative size-11 shrink-0 rounded-full"
            >
                <Link
                    :href="
                        notificationIndex.url({
                            query: { month: notificationContext.month },
                        })
                    "
                    :aria-label="`Notifikasi operasional, ${notificationSummary?.total_count ?? 0} indikator aktif`"
                    title="Buka notifikasi operasional"
                >
                    <Bell class="h-4 w-4" aria-hidden="true" />
                    <span
                        v-if="
                            notificationSummary &&
                            notificationSummary.total_count > 0
                        "
                        class="absolute -top-1 -right-1 flex h-4 w-4 items-center justify-center rounded-full bg-red-500 text-[10px] font-bold text-white"
                        >{{
                            notificationSummary.total_count > 99
                                ? '99+'
                                : notificationSummary.total_count
                        }}</span
                    >
                </Link>
            </Button>

            <!-- User menu -->
            <DropdownMenu v-if="user">
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        class="wm-trigger-ghost flex items-center gap-3 rounded-full px-2"
                    >
                        <div
                            class="hidden flex-col items-end text-left text-xs xl:flex"
                        >
                            <span
                                class="font-semibold text-slate-900 dark:text-slate-100"
                                >{{ user.name }}</span
                            >
                            <span
                                class="text-[10px] text-slate-500 dark:text-slate-400"
                            >
                                {{ userContextLabel }}
                            </span>
                        </div>
                        <Avatar
                            class="size-9 border border-blue-200 bg-blue-50 dark:border-blue-900/70 dark:bg-blue-950/60"
                        >
                            <AvatarFallback
                                class="bg-blue-50 text-xs font-semibold text-blue-700 dark:bg-blue-950/60 dark:text-blue-200"
                            >
                                {{ getInitials(user.name) }}
                            </AvatarFallback>
                        </Avatar>
                        <ChevronDown class="h-4 w-4 text-muted-foreground" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    class="wm-dropdown-surface w-56"
                    align="end"
                >
                    <UserMenuContent :user="user" />
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </header>
</template>
