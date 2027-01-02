<script setup lang="ts">
import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { onUnmounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { canRetryRead, failureMessage } from '@/lib/visit-feedback';

const active = new Set<PendingVisit>();
const loading = ref(false);
const writing = ref(false);
const message = ref('');
const retryable = ref(false);
let retryVisit: PendingVisit | undefined;
let timer: ReturnType<typeof setTimeout> | undefined;

let trigger: HTMLElement | undefined;

function dismiss() {
    clearNotice();
    if (trigger?.isConnected) trigger.focus({ preventScroll: true });
}

function clearNotice() {
    message.value = '';
    retryable.value = false;
    retryVisit = undefined;
}

function fail(status: number, requestUrl?: string) {
    const candidates = [...active].filter(
        (v) =>
            !requestUrl ||
            v.url.pathname === new URL(requestUrl, location.href).pathname,
    );
    const visit = candidates.length === 1 ? candidates[0] : undefined;
    clearNotice();
    message.value = failureMessage(
        status,
        candidates.some((v) => v.method !== 'get') || writing.value,
    );
    if (
        visit &&
        canRetryRead(visit.method, status, visit.url, location.origin)
    ) {
        retryVisit = visit;
        retryable.value = true;
    }
}

function retry() {
    const visit = retryVisit;
    if (!visit || active.size) return;
    clearNotice();
    router.get(
        visit.url,
        {},
        {
            preserveState: visit.preserveState,
            preserveScroll: visit.preserveScroll,
            replace: visit.replace,
            only: visit.only,
            except: visit.except,
            headers: visit.headers,
        },
    );
}

const off = [
    router.on('navigate', clearNotice),
    router.on('before', (event) => {
        const next = event.detail.visit;
        if (
            next.method !== 'get' &&
            [...active].some(
                (v) => v.method === next.method && v.url.href === next.url.href,
            )
        )
            event.preventDefault();
    }),
    router.on('start', ({ detail: { visit } }) => {
        if (visit.prefetch) return;
        clearNotice();
        if (!active.size)
            trigger =
                document.activeElement instanceof HTMLElement
                    ? document.activeElement
                    : undefined;
        active.add(visit);
        writing.value = [...active].some((v) => v.method !== 'get');
        if (active.size === 1)
            timer = setTimeout(() => {
                loading.value = true;
            }, 250);
    }),
    router.on('finish', ({ detail: { visit } }) => {
        active.delete(visit);
        writing.value = [...active].some((v) => v.method !== 'get');
        if (!active.size) {
            clearTimeout(timer);
            loading.value = false;
        }
    }),
    router.on('invalid', (event) => {
        const response = event.detail.response;
        if (!active.size || response.status < 400) return;
        event.preventDefault();
        fail(response.status, response.config.url);
    }),
    router.on('exception', (event) => {
        const error = event.detail.exception as Error & {
            code?: string;
            config?: { url?: string };
        };
        if (
            !active.size ||
            !['ERR_NETWORK', 'ETIMEDOUT', 'ECONNABORTED'].includes(
                error.code ?? '',
            )
        )
            return;
        event.preventDefault();
        fail(0, error.config?.url);
    }),
    router.on('error', () => {
        if (writing.value) fail(422);
    }),
];
onUnmounted(() => {
    clearTimeout(timer);
    off.forEach((remove) => remove());
});
</script>
<template>
    <div
        class="pointer-events-none fixed inset-x-3 top-3 z-[100] mx-auto max-w-md"
    >
        <div
            v-if="message"
            role="alert"
            @keydown.esc="dismiss"
            class="pointer-events-auto flex flex-wrap items-center gap-2 rounded-xl border border-red-300 bg-card p-3 text-sm text-foreground shadow-lg dark:border-red-800"
        >
            <p class="min-w-40 flex-1">{{ message }}</p>
            <Button
                v-if="retryable"
                type="button"
                class="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                @click="retry"
                >Coba lagi</Button
            >
            <Button
                type="button"
                class="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                variant="outline"
                @click="dismiss"
                >Tutup</Button
            >
        </div>
        <div
            v-else-if="loading"
            role="status"
            class="rounded-xl border bg-card p-3 text-sm font-medium text-foreground shadow-md"
        >
            {{ writing ? 'Memproses perubahan…' : 'Memuat data…' }}
            <Skeleton
                aria-hidden="true"
                class="mt-2 h-2 w-3/4 motion-reduce:animate-none"
            />
        </div>
    </div>
</template>
