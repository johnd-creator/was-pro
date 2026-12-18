<script setup lang="ts">
import { Search } from 'lucide-vue-next';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    formatFabaMaterial,
    formatFabaMovementType,
    formatFabaStatus,
} from '@/lib/faba';

interface Props {
    filters: { materials: string[]; movementTypes: string[] };
    placeholder: string;
}
defineProps<Props>();
const search = defineModel<string>('search', { required: true });
const material = defineModel<string>('material', { required: true });
const movementType = defineModel<string>('movementType', { required: true });
const status = defineModel<string>('status', { required: true });
</script>
<template>
    <div
        class="grid gap-3 rounded-xl border bg-card p-4 text-card-foreground shadow-sm sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1.4fr_1.4fr]"
    >
        <div class="grid min-w-0 gap-2">
            <Label for="transaction-search">Cari transaksi</Label>
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    id="transaction-search"
                    v-model="search"
                    type="search"
                    class="h-11 pl-9"
                    :placeholder="placeholder"
                />
            </div>
        </div>
        <div class="grid min-w-0 gap-2">
            <Label for="transaction-material">Material</Label>
            <Select v-model="material">
                <SelectTrigger
                    id="transaction-material"
                    class="min-h-11 w-full min-w-0"
                    ><SelectValue
                /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua material</SelectItem>
                    <SelectItem
                        v-for="item in filters.materials"
                        :key="item"
                        :value="item"
                        >{{ formatFabaMaterial(item) }}</SelectItem
                    >
                </SelectContent>
            </Select>
        </div>
        <div class="grid min-w-0 gap-2">
            <Label for="transaction-type">Jenis transaksi</Label>
            <Select v-model="movementType">
                <SelectTrigger
                    id="transaction-type"
                    class="min-h-11 w-full min-w-0"
                    ><SelectValue
                /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua jenis</SelectItem>
                    <SelectItem
                        v-for="item in filters.movementTypes"
                        :key="item"
                        :value="item"
                        >{{ formatFabaMovementType(item) }}</SelectItem
                    >
                </SelectContent>
            </Select>
        </div>
        <div class="grid min-w-0 gap-2">
            <Label for="transaction-status">Status persetujuan</Label>
            <Select v-model="status">
                <SelectTrigger
                    id="transaction-status"
                    class="min-h-11 w-full min-w-0"
                    ><SelectValue
                /></SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua status</SelectItem>
                    <SelectItem
                        v-for="item in [
                            'pending_approval',
                            'approved',
                            'rejected',
                            'draft',
                        ]"
                        :key="item"
                        :value="item"
                        >{{ formatFabaStatus(item) }}</SelectItem
                    >
                </SelectContent>
            </Select>
        </div>
    </div>
</template>
