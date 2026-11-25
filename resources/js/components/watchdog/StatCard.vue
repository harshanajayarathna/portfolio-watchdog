<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';

defineProps<{
    label: string;
    value: number;
    icon: LucideIcon;
    iconClass?: string;
}>();
</script>

<template>
    <div class="flex items-center gap-3 rounded-xl border bg-card px-4 py-3">
        <div
            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted"
        >
            <component :is="icon" class="size-4" :class="iconClass" />
        </div>
        <div class="min-w-0">
            <p class="text-2xl leading-none font-semibold tabular-nums">
                {{ value }}
            </p>
            <p class="mt-1 truncate text-xs text-muted-foreground">
                {{ label }}
            </p>
        </div>
    </div>
</template>
