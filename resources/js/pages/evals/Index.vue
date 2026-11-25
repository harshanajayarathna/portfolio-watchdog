<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { FlaskConical, Play } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import ScenarioRow from '@/components/evals/ScenarioRow.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { index as evalsIndex, store as runEvals } from '@/routes/evals';
import type {
    EvalRunDetail,
    EvalRunSummary,
    EvalScenarioResult,
} from '@/types/watchdog';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Evals', href: evalsIndex() }],
    },
});

const props = defineProps<{
    run: EvalRunDetail | null;
    history: EvalRunSummary[];
    scenarioCount: number;
}>();

const CATEGORIES: { key: EvalScenarioResult['category']; title: string }[] = [
    { key: 'planted', title: 'Planted problems' },
    { key: 'near_miss', title: 'Near misses' },
    { key: 'edge', title: 'Edge cases' },
    { key: 'security', title: 'Security' },
];

const groups = computed(() =>
    CATEGORIES.map((category) => ({
        ...category,
        results: (props.run?.results ?? []).filter(
            (result) => result.category === category.key,
        ),
    })).filter((group) => group.results.length > 0),
);

const scorePercent = computed(() =>
    props.run ? Math.round((props.run.passed / props.run.total) * 100) : 0,
);

// Running: an honest elapsed-time counter, like the scan.
const running = ref(false);
const seconds = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

function startEvals(): void {
    router.post(
        runEvals().url,
        {},
        {
            onStart: () => {
                running.value = true;
                seconds.value = 0;
                timer = setInterval(() => seconds.value++, 1000);
            },
            onFinish: () => {
                running.value = false;
                clearInterval(timer);
            },
        },
    );
}

onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Evals" />

    <div class="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Evaluations
                </h1>
                <p class="mt-1 max-w-xl text-sm text-muted-foreground">
                    {{ scenarioCount }} scenarios with known good answers, run
                    through the real model. Rule checks score each answer, so
                    prompt changes can be compared over time.
                </p>
            </div>
            <Button :disabled="running" @click="startEvals">
                <Spinner v-if="running" />
                <Play v-else />
                {{ running ? 'Running…' : 'Run evals' }}
            </Button>
        </div>

        <!-- Running -->
        <div
            v-if="running"
            class="flex animate-in items-start gap-4 rounded-xl border bg-card p-5 duration-300 fade-in"
            role="status"
            aria-live="polite"
        >
            <div
                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-violet-50 dark:bg-violet-500/10"
            >
                <Spinner class="size-5 text-violet-600 dark:text-violet-300" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="font-medium">
                    Running {{ scenarioCount }} scenarios through Claude…
                </p>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Each one is a real API call, about 6 seconds each (roughly 2
                    minutes in total).
                </p>
            </div>
            <span class="text-sm text-muted-foreground tabular-nums"
                >{{ seconds }}s</span
            >
        </div>

        <!-- No runs yet -->
        <div
            v-if="!run && !running"
            class="flex flex-col items-center rounded-xl border border-dashed px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted"
            >
                <FlaskConical class="size-5 text-muted-foreground" />
            </div>
            <h2 class="mt-4 font-medium">No eval runs yet</h2>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Run the evals to see how the current prompt handles planted
                problems, near misses, edge cases and prompt-injection attempts.
            </p>
        </div>

        <template v-if="run">
            <div class="grid gap-4 lg:grid-cols-3">
                <!-- Score -->
                <section class="rounded-xl border bg-card p-5 lg:col-span-2">
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p class="text-sm text-muted-foreground">Score</p>
                            <p
                                class="text-5xl font-semibold tracking-tight tabular-nums"
                            >
                                {{ run.passed
                                }}<span class="text-3xl text-muted-foreground"
                                    >/{{ run.total }}</span
                                >
                            </p>
                        </div>
                        <div class="text-right text-sm">
                            <p class="font-medium">{{ run.model }}</p>
                            <p class="text-muted-foreground">
                                prompt
                                <span class="font-mono">{{
                                    run.prompt_version
                                }}</span>
                            </p>
                        </div>
                    </div>

                    <div
                        class="mt-4 h-2 overflow-hidden rounded-full bg-muted"
                        role="img"
                        :aria-label="`${scorePercent}% of scenarios passed`"
                    >
                        <div
                            class="h-full rounded-full bg-emerald-500"
                            :style="{ width: `${scorePercent}%` }"
                        />
                    </div>

                    <dl
                        class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">Run</dt>
                            <dd>{{ run.date }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Tokens
                            </dt>
                            <dd class="tabular-nums">
                                {{ run.input_tokens.toLocaleString() }} in /
                                {{ run.output_tokens.toLocaleString() }} out
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Cost (estimate)
                            </dt>
                            <dd class="tabular-nums">
                                ${{ run.cost_estimate.toFixed(2) }} USD
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">Time</dt>
                            <dd class="tabular-nums">
                                {{ run.duration_seconds }}s
                            </dd>
                        </div>
                    </dl>

                    <p
                        v-if="run.only || run.repeat > 1"
                        class="mt-3 text-xs text-muted-foreground"
                    >
                        <template v-if="run.only"
                            >Partial run: only {{ run.only }}.
                        </template>
                        <template v-if="run.repeat > 1"
                            >Each scenario ran {{ run.repeat }} times; a
                            scenario passes only if every run passed.</template
                        >
                    </p>
                </section>

                <!-- History -->
                <section class="rounded-xl border bg-card p-5">
                    <h2 class="text-sm font-medium">History</h2>
                    <ol class="mt-3 space-y-1">
                        <li v-for="entry in history" :key="entry.id">
                            <Link
                                :href="evalsIndex({ query: { run: entry.id } })"
                                preserve-scroll
                                :class="
                                    cn(
                                        'flex items-center gap-3 rounded-md px-2 py-1.5 text-sm transition-colors hover:bg-muted/60',
                                        entry.id === run.id && 'bg-muted',
                                    )
                                "
                            >
                                <span class="w-12 font-medium tabular-nums"
                                    >{{ entry.passed }}/{{ entry.total }}</span
                                >
                                <span
                                    class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"
                                >
                                    <span
                                        class="block h-full rounded-full bg-emerald-500/70"
                                        :style="{
                                            width: `${Math.round((entry.passed / entry.total) * 100)}%`,
                                        }"
                                    />
                                </span>
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ entry.prompt_version }}</span
                                >
                            </Link>
                            <p class="px-2 text-xs text-muted-foreground">
                                {{ entry.date
                                }}<template v-if="entry.only">
                                    · only {{ entry.only }}</template
                                ><template v-if="entry.repeat > 1">
                                    · ×{{ entry.repeat }}</template
                                >
                            </p>
                        </li>
                    </ol>
                </section>
            </div>

            <!-- Scenarios by category -->
            <section
                v-for="group in groups"
                :key="group.key"
                class="overflow-hidden rounded-xl border bg-card"
            >
                <h2
                    class="flex items-center justify-between border-b bg-muted/30 px-4 py-2.5 text-sm font-medium"
                >
                    {{ group.title }}
                    <span class="text-xs font-normal text-muted-foreground"
                        >{{
                            group.results.filter((result) => result.passed)
                                .length
                        }}/{{ group.results.length }} passed</span
                    >
                </h2>
                <ul>
                    <ScenarioRow
                        v-for="result in group.results"
                        :key="result.name"
                        :result="result"
                    />
                </ul>
            </section>
        </template>
    </div>
</template>
