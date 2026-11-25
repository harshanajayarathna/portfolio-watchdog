<script setup lang="ts">
import { ChevronDown, CircleCheck, CircleX, Eye } from '@lucide/vue';
import { computed, ref } from 'vue';
import type { EvalScenarioResult } from '@/types/watchdog';

const props = defineProps<{
    result: EvalScenarioResult;
}>();

const open = ref(false);

// With --repeat, show the first failing run (or the first run if all passed).
const shownRun = computed(
    () => props.result.runs.find((run) => !run.passed) ?? props.result.runs[0],
);
const failedChecks = computed(() =>
    shownRun.value.checks.filter((check) => !check.passed),
);
const repeated = computed(() => props.result.consistency.runs > 1);

const PRIORITY_CLASSES: Record<string, string> = {
    high: 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-500/10 dark:text-rose-300',
    medium: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300',
    low: 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-500/10 dark:text-sky-300',
};

function label(name: string): string {
    return name.replace(/_/g, ' ');
}
</script>

<template>
    <li class="border-b last:border-b-0">
        <button
            type="button"
            class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/40"
            :aria-expanded="open"
            @click="open = !open"
        >
            <CircleCheck
                v-if="result.passed"
                class="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
            />
            <CircleX
                v-else
                class="mt-0.5 size-4 shrink-0 text-rose-600 dark:text-rose-400"
            />

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="font-mono text-sm">{{ result.name }}</span>
                    <span
                        v-if="result.review_note"
                        class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300"
                    >
                        <Eye class="size-3" />
                        Human review
                    </span>
                </div>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    {{ result.description }}
                </p>
                <p
                    v-for="check in failedChecks"
                    :key="check.name"
                    class="mt-1 text-xs text-rose-700 dark:text-rose-300"
                >
                    {{ label(check.name) }}: {{ check.detail }}
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <span
                    v-if="shownRun.priority"
                    class="hidden rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset sm:inline-flex"
                    :class="PRIORITY_CLASSES[shownRun.priority]"
                >
                    {{ shownRun.priority }}
                </span>
                <span
                    v-if="repeated"
                    class="text-xs text-muted-foreground tabular-nums"
                    >{{ result.consistency.passed_runs }}/{{
                        result.consistency.runs
                    }}</span
                >
                <ChevronDown
                    class="size-4 text-muted-foreground transition-transform"
                    :class="{ 'rotate-180': open }"
                />
            </div>
        </button>

        <div v-if="open" class="space-y-4 bg-muted/20 px-4 pt-1 pb-4 pl-11">
            <p
                v-if="result.review_note"
                class="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"
            >
                {{ result.review_note }}
            </p>

            <p v-if="repeated" class="text-xs text-muted-foreground">
                Passed {{ result.consistency.passed_runs }}/{{
                    result.consistency.runs
                }}
                runs · priority stable
                {{ result.consistency.priority_stable }}/{{
                    result.consistency.runs
                }}
                · actions stable {{ result.consistency.actions_stable }}/{{
                    result.consistency.runs
                }}. Showing
                {{
                    shownRun.passed ? 'the first run' : 'the first failing run'
                }}.
            </p>

            <!-- Each check: expected vs actual -->
            <section>
                <h4
                    class="mb-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    Checks
                </h4>
                <ul class="space-y-1 text-sm">
                    <li
                        v-for="check in shownRun.checks"
                        :key="check.name"
                        class="flex items-start gap-2"
                    >
                        <CircleCheck
                            v-if="check.passed"
                            class="mt-0.5 size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                        />
                        <CircleX
                            v-else
                            class="mt-0.5 size-3.5 shrink-0 text-rose-600 dark:text-rose-400"
                        />
                        <span>
                            <span class="font-medium">{{
                                label(check.name)
                            }}</span>
                            <span class="text-muted-foreground">
                                · {{ check.detail }}</span
                            >
                        </span>
                    </li>
                </ul>
            </section>

            <!-- The AI's answer -->
            <section v-if="shownRun.output">
                <h4
                    class="mb-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    AI output
                </h4>
                <div
                    class="space-y-2 rounded-lg border bg-background p-3 text-sm"
                >
                    <p>
                        <span class="font-medium">{{
                            shownRun.output.priority
                        }}</span>
                        · {{ shownRun.output.summary }}
                    </p>
                    <p class="text-muted-foreground">
                        {{ shownRun.output.reasoning }}
                    </p>
                    <div
                        v-for="(action, index) in shownRun.output.actions"
                        :key="index"
                        class="rounded-md border bg-muted/30 px-3 py-2"
                    >
                        <p class="text-xs font-medium">
                            {{ label(action.action_type) }}
                        </p>
                        <p
                            v-if="action.draft_message"
                            class="mt-1 text-sm leading-relaxed whitespace-pre-line"
                        >
                            {{ action.draft_message }}
                        </p>
                    </div>
                </div>
            </section>

            <p class="text-xs text-muted-foreground tabular-nums">
                {{ shownRun.input_tokens.toLocaleString() }} in /
                {{ shownRun.output_tokens.toLocaleString() }} out tokens ·
                {{ (shownRun.duration_ms / 1000).toFixed(1) }}s
            </p>
        </div>
    </li>
</template>
