<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CircleAlert,
    CircleCheck,
    KeyRound,
    Search,
    Users,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import WasteManagementLayout from '@/layouts/waste-management/Layout.vue';
import { index, sendPasswordReset } from '@/routes/waste-management/team';
import type { BreadcrumbItem } from '@/types';

interface TeamMember {
    id: string;
    name: string;
    role: string | null;
    role_slug: string | null;
    active: boolean;
    email_verified?: boolean;
    masked_email: string;
    can_send_reset: boolean;
    reset_blocked_reason?: string | null;
}

interface Props {
    organizationName: string;
    members: TeamMember[];
    directory?: {
        total: number;
        page: number;
        pages: number;
        roles: string[];
        active: number;
        resettable: number;
        search: string;
        role: string;
        status: string;
    };
    canSendReset: boolean;
}

const props = defineProps<Props>();
const page = usePage();

const flash = computed(
    () => page.props.flash as { success?: string; error?: string } | undefined,
);

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Tim',
        href: '',
    },
];

const search = ref(props.directory?.search ?? '');
const roleFilter = ref(props.directory?.role ?? 'all');
const statusFilter = ref(props.directory?.status ?? 'all');
const confirmTarget = ref<TeamMember | null>(null);
const confirmOpen = ref(false);
const isSending = ref(false);
const activeCount = computed(
    () =>
        props.directory?.active ?? props.members.filter((m) => m.active).length,
);
const resettableCount = computed(
    () =>
        props.directory?.resettable ??
        props.members.filter((m) => m.can_send_reset).length,
);
const roleOptions = computed(() => props.directory?.roles ?? []);
const filteredMembers = computed(() => props.members);
function go(pageNumber: number) {
    router.get(
        index.url(),
        {
            search: search.value,
            role: roleFilter.value,
            status: statusFilter.value,
            page: pageNumber,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}
watch([search, roleFilter, statusFilter], (_, __, cleanup) => {
    const timer = setTimeout(() => go(1), 300);
    cleanup(() => clearTimeout(timer));
});
function shortBlockedReason(member: TeamMember): string {
    const reason = member.reset_blocked_reason ?? '';
    if (reason.includes('akun sendiri')) {
        return 'Akun sendiri';
    }
    if (reason.includes('belum terverifikasi')) {
        return 'Email belum terverifikasi';
    }
    if (reason.includes('tidak aktif')) {
        return 'Peran nonaktif';
    }
    if (reason.includes('Super Admin')) {
        return 'Akun Super Admin';
    }
    if (reason.includes('Operator dan Koordinator')) {
        return 'Di luar wewenang peran';
    }
    return reason || 'Tidak tersedia';
}

function openConfirm(member: TeamMember): void {
    confirmTarget.value = member;
    confirmOpen.value = true;
}

function submitReset(): void {
    if (!confirmTarget.value || isSending.value) {
        return;
    }

    const memberId = confirmTarget.value.id;
    isSending.value = true;
    router.post(
        sendPasswordReset.url(memberId),
        { user_id: memberId },
        {
            preserveScroll: true,
            onFinish: () => {
                isSending.value = false;
                confirmOpen.value = false;
                confirmTarget.value = null;
            },
        },
    );
}
</script>

<template>
    <Head title="Tim" />
    <WasteManagementLayout :breadcrumbs="breadcrumbs" title="Tim">
        <div class="mx-auto w-full max-w-[1680px] space-y-5 p-4 sm:p-6">
            <Alert
                v-if="flash?.success"
                class="border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100"
            >
                <CircleCheck class="size-4" />
                <AlertTitle>Permintaan diterima</AlertTitle>
                <AlertDescription>{{ flash.success }}</AlertDescription>
            </Alert>

            <Alert v-if="flash?.error" variant="destructive">
                <CircleAlert class="size-4" />
                <AlertTitle>Permintaan gagal</AlertTitle>
                <AlertDescription>{{ flash.error }}</AlertDescription>
            </Alert>

            <div class="grid gap-4 sm:grid-cols-3">
                <div
                    class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <p
                        class="text-xs font-medium text-slate-500 dark:text-slate-400"
                    >
                        Total anggota
                    </p>
                    <p
                        class="mt-1.5 flex items-center gap-2.5 text-2xl font-semibold text-slate-950 tabular-nums dark:text-white"
                    >
                        <Users
                            class="size-5 text-slate-400"
                            aria-hidden="true"
                        />
                        {{ directory?.total ?? members.length }}
                    </p>
                </div>
                <div
                    class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <p
                        class="text-xs font-medium text-slate-500 dark:text-slate-400"
                    >
                        Aktif
                    </p>
                    <p
                        class="mt-1.5 flex items-center gap-2.5 text-2xl font-semibold text-emerald-700 tabular-nums dark:text-emerald-400"
                    >
                        <CircleCheck class="size-5" aria-hidden="true" />
                        {{ activeCount }}
                    </p>
                </div>
                <div
                    class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <p
                        class="text-xs font-medium text-slate-500 dark:text-slate-400"
                    >
                        Dapat dikirim reset
                    </p>
                    <p
                        class="mt-1.5 flex items-center gap-2.5 text-2xl font-semibold text-blue-700 tabular-nums dark:text-blue-400"
                    >
                        <KeyRound class="size-5" aria-hidden="true" />
                        {{ resettableCount }}
                    </p>
                </div>
            </div>

            <div
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="relative min-w-56 flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Cari nama anggota"
                        class="min-h-11 pl-9"
                        aria-label="Cari nama anggota anggota tim"
                    />
                </div>
                <Select v-model="roleFilter">
                    <SelectTrigger
                        class="min-h-11 w-44"
                        aria-label="Filter peran"
                    >
                        <SelectValue placeholder="Semua peran" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua peran</SelectItem>
                        <SelectItem
                            v-for="role in roleOptions"
                            :key="role"
                            :value="role"
                        >
                            {{ role }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select v-model="statusFilter">
                    <SelectTrigger
                        class="min-h-11 w-36"
                        aria-label="Filter status"
                    >
                        <SelectValue placeholder="Semua status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua status</SelectItem>
                        <SelectItem value="active">Aktif</SelectItem>
                        <SelectItem value="inactive">Nonaktif</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div
                class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900"
            >
                <div class="divide-y lg:hidden">
                    <p v-if="!members.length" class="p-4">
                        Tidak ada anggota yang sesuai.
                    </p>
                    <article
                        v-for="member in members"
                        :key="member.id"
                        class="space-y-2 p-4 text-sm wrap-anywhere"
                    >
                        <h3 class="font-semibold">{{ member.name }}</h3>
                        <p>
                            {{ member.role }} ·
                            {{ member.active ? 'Aktif' : 'Nonaktif' }}
                        </p>
                        <p>{{ member.masked_email }}</p>
                        <Button
                            v-if="canSendReset && member.can_send_reset"
                            class="min-h-11"
                            variant="outline"
                            @click="openConfirm(member)"
                            >Kirim tautan reset</Button
                        >
                        <p v-else class="text-muted-foreground">
                            {{ shortBlockedReason(member) }}
                        </p>
                    </article>
                </div>
                <Table class="hidden lg:table">
                    <TableHeader>
                        <TableRow class="bg-slate-50/80 dark:bg-slate-800/50">
                            <TableHead class="px-5 py-3.5">Nama</TableHead>
                            <TableHead class="px-5 py-3.5">Peran</TableHead>
                            <TableHead class="px-5 py-3.5">Status</TableHead>
                            <TableHead class="px-5 py-3.5">
                                Email tersamarkan
                            </TableHead>
                            <TableHead class="px-5 py-3.5 text-right">
                                Aksi
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="filteredMembers.length === 0">
                            <TableCell
                                :colspan="5"
                                class="px-5 py-12 text-center text-sm text-slate-500"
                            >
                                Tidak ada anggota tim yang cocok dengan filter
                                saat ini.
                            </TableCell>
                        </TableRow>
                        <TableRow
                            v-for="member in filteredMembers"
                            :key="member.id"
                            class="hover:bg-slate-50/60 dark:hover:bg-slate-800/30"
                        >
                            <TableCell class="px-5 py-4 font-medium">
                                {{ member.name }}
                            </TableCell>
                            <TableCell class="px-5 py-4">
                                {{ member.role ?? '-' }}
                            </TableCell>
                            <TableCell class="px-5 py-4">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <Badge
                                        :variant="
                                            member.active
                                                ? 'secondary'
                                                : 'outline'
                                        "
                                        :class="
                                            member.active
                                                ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'
                                                : 'text-slate-600 dark:text-slate-400'
                                        "
                                    >
                                        {{
                                            member.active ? 'Aktif' : 'Nonaktif'
                                        }}
                                    </Badge>
                                    <Badge
                                        v-if="member.email_verified === false"
                                        variant="outline"
                                        class="border-amber-300 text-amber-800 dark:border-amber-800 dark:text-amber-300"
                                    >
                                        Email belum terverifikasi
                                    </Badge>
                                </div>
                            </TableCell>
                            <TableCell
                                class="px-5 py-4 font-mono text-xs text-slate-600 dark:text-slate-300"
                            >
                                {{ member.masked_email }}
                            </TableCell>
                            <TableCell class="px-5 py-4 text-right">
                                <Button
                                    v-if="canSendReset && member.can_send_reset"
                                    variant="outline"
                                    size="sm"
                                    class="min-h-10 gap-1.5"
                                    @click="openConfirm(member)"
                                >
                                    <KeyRound class="size-3.5" />
                                    Kirim tautan reset
                                </Button>
                                <span
                                    v-else-if="canSendReset"
                                    class="text-xs text-slate-500 dark:text-slate-400"
                                    :title="
                                        member.reset_blocked_reason ?? undefined
                                    "
                                >
                                    {{ shortBlockedReason(member) }}
                                </span>
                                <span v-else class="text-xs text-slate-400">
                                    Hubungi Admin
                                </span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <nav
                    v-if="directory && directory.pages > 1"
                    class="flex items-center justify-between gap-2 p-3 text-sm"
                >
                    <Button
                        variant="outline"
                        :disabled="directory.page <= 1"
                        @click="go(directory.page - 1)"
                        >Sebelumnya</Button
                    >{{ directory.page }} / {{ directory.pages
                    }}<Button
                        variant="outline"
                        :disabled="directory.page >= directory.pages"
                        @click="go(directory.page + 1)"
                        >Berikutnya</Button
                    >
                </nav>
            </div>

            <p
                class="rounded-xl border border-slate-200/80 bg-slate-50/80 px-4 py-3 text-xs leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-900/60 dark:text-slate-400"
                role="note"
            >
                Tautan reset dikirim ke alamat email akun. Pemilik akun yang
                menentukan kata sandi baru. Untuk ubah profil, peran, atau hapus
                akun, hubungi Admin organisasi.
            </p>
        </div>

        <Dialog v-model:open="confirmOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Kirim tautan reset kata sandi?</DialogTitle>
                    <DialogDescription
                        ><strong class="block">{{ organizationName }}</strong>
                        Sistem akan mengirim tautan reset sekali pakai ke alamat
                        email akun berikut.
                    </DialogDescription>
                </DialogHeader>
                <div
                    v-if="confirmTarget"
                    class="space-y-1.5 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-800 dark:bg-slate-900"
                >
                    <p class="font-semibold text-slate-950 dark:text-white">
                        {{ confirmTarget.name }}
                    </p>
                    <p class="text-slate-600 dark:text-slate-300">
                        {{ organizationName }} · {{ confirmTarget.role ?? '-' }}
                    </p>
                    <p
                        class="text-xs break-all text-slate-600 dark:text-slate-300"
                    >
                        Email: {{ confirmTarget.masked_email }}
                    </p>
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="outline" :disabled="isSending">
                            Batal
                        </Button>
                    </DialogClose>
                    <Button :disabled="isSending" @click="submitReset">
                        {{ isSending ? 'Mengirim...' : 'Kirim tautan reset' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </WasteManagementLayout>
</template>
