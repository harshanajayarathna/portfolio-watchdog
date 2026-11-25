<script setup lang="ts">
import { formatFact, humanizeKey, isFactObject } from '@/lib/watchdog';
import type { FactValue } from '@/types/watchdog';

/**
 * Shows the rule check's facts exactly as the AI received them, formatted for people.
 * Nested objects become indented groups; lists of objects become small tables.
 */
defineProps<{
    facts: Record<string, FactValue>;
}>();

function isRowList(value: FactValue): value is Record<string, FactValue>[] {
    return (
        Array.isArray(value) && value.length > 0 && value.every(isFactObject)
    );
}

function columns(rows: Record<string, FactValue>[]): string[] {
    return Object.keys(rows[0]);
}
</script>

<template>
    <dl class="space-y-1.5 text-sm">
        <div
            v-for="(value, key) in facts"
            :key="key"
            class="grid grid-cols-[minmax(0,11rem)_1fr] gap-x-3"
        >
            <template v-if="isRowList(value)">
                <dt class="col-span-2 pt-1 text-muted-foreground">
                    {{ humanizeKey(String(key)) }}
                </dt>
                <dd class="col-span-2 overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr
                                class="border-b text-left text-muted-foreground"
                            >
                                <th
                                    v-for="column in columns(value)"
                                    :key="column"
                                    class="py-1 pr-3 font-normal"
                                >
                                    {{ humanizeKey(column) }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(row, index) in value"
                                :key="index"
                                class="border-b border-border/50 last:border-0"
                            >
                                <td
                                    v-for="column in columns(value)"
                                    :key="column"
                                    class="py-1 pr-3 align-top tabular-nums"
                                >
                                    {{ formatFact(column, row[column]) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </dd>
            </template>

            <template v-else-if="isFactObject(value)">
                <dt class="col-span-2 pt-1 text-muted-foreground">
                    {{ humanizeKey(String(key)) }}
                </dt>
                <dd class="col-span-2 border-l-2 pl-3">
                    <FactsList :facts="value" />
                </dd>
            </template>

            <template v-else>
                <dt class="truncate text-muted-foreground">
                    {{ humanizeKey(String(key)) }}
                </dt>
                <dd class="font-medium tabular-nums">
                    {{ formatFact(String(key), value) }}
                </dd>
            </template>
        </div>
    </dl>
</template>
