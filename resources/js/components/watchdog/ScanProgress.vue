<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';

defineProps<{
    propertyCount: number;
}>();

// An honest progress indicator: elapsed time, not a fake percentage.
const seconds = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    timer = setInterval(() => seconds.value++, 1000);
});

onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div
        class="animate-in space-y-4 duration-300 fade-in"
        role="status"
        aria-live="polite"
    >
        <div class="flex items-start gap-4 rounded-xl border bg-card p-5">
            <div
                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-sky-50 dark:bg-sky-500/10"
            >
                <Spinner class="size-5 text-sky-600 dark:text-sky-300" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="font-medium">
                    Scanning {{ propertyCount }} properties…
                </p>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Rule checks find the facts, then Claude assesses each new
                    issue (about 5 seconds each).
                </p>
            </div>
            <span class="text-sm text-muted-foreground tabular-nums"
                >{{ seconds }}s</span
            >
        </div>

        <div
            v-for="row in 2"
            :key="row"
            class="space-y-3 rounded-xl border bg-card p-5"
        >
            <Skeleton class="h-4 w-24" />
            <Skeleton class="h-5 w-2/3" />
            <Skeleton class="h-4 w-full" />
        </div>
    </div>
</template>
