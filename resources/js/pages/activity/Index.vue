<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CircleCheck,
    CircleX,
    Eye,
    FlaskConical,
    History,
    OctagonAlert,
    RotateCcw,
    ScanSearch,
    Sparkles,
    TriangleAlert,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { isFactObject } from '@/lib/watchdog';
import { index as activityIndex } from '@/routes/activity';
import type { ActivityEntry, FactValue, Paginated } from '@/types/watchdog';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Activity log', href: activityIndex() }],
    },
});

const props = defineProps<{
    entries: Paginated<ActivityEntry>;
    filter: 'all' | 'scans' | 'ai' | 'decisions';
}>();

const FILTERS = [
    { value: 'all', label: 'All' },
    { value: 'scans', label: 'Scans' },
    { value: 'ai', label: 'AI calls' },
    { value: 'decisions', label: 'Decisions' },
] as const;

type EventStyle = { title: string; icon: LucideIcon; iconClass: string };

const EVENTS: Record<string, EventStyle> = {
    scan_completed: {
        title: 'Scan completed',
        icon: ScanSearch,
        iconClass:
            'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    },
    scan_stopped: {
        title: 'Scan stopped',
        icon: OctagonAlert,
        iconClass:
            'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
    },
    demo_reset: {
        title: 'Demo data reset',
        icon: RotateCcw,
        iconClass: 'bg-muted text-muted-foreground',
    },
    ai_call: {
        title: 'AI call',
        icon: Sparkles,
        iconClass:
            'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300',
    },
    signal_needs_review: {
        title: 'Needs manual review',
        icon: TriangleAlert,
        iconClass:
            'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    },
    action_approved: {
        title: 'Approved',
        icon: CircleCheck,
        iconClass:
            'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    },
    action_edited_and_approved: {
        title: 'Edited and approved',
        icon: CircleCheck,
        iconClass:
            'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    },
    action_dismissed: {
        title: 'Dismissed',
        icon: CircleX,
        iconClass: 'bg-muted text-muted-foreground',
    },
    signal_reviewed: {
        title: 'Reviewed manually',
        icon: Eye,
        iconClass: 'bg-muted text-muted-foreground',
    },
    eval_run: {
        title: 'Eval run',
        icon: FlaskConical,
        iconClass:
            'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300',
    },
};

const FALLBACK: EventStyle = {
    title: 'Event',
    icon: History,
    iconClass: 'bg-muted text-muted-foreground',
};

/** Entries grouped by NZ calendar day, newest first (the server already sorts them). */
const days = computed(() => {
    const groups: { key: string; label: string; entries: ActivityEntry[] }[] =
        [];

    for (const entry of props.entries.data) {
        const last = groups[groups.length - 1];

        if (last?.key === entry.date_key) {
            last.entries.push(entry);
        } else {
            groups.push({
                key: entry.date_key,
                label: entry.date_label,
                entries: [entry],
            });
        }
    }

    return groups;
});

function eventStyle(entry: ActivityEntry): EventStyle {
    return EVENTS[entry.event] ?? FALLBACK;
}

function number(value: FactValue | undefined): number {
    return typeof value === 'number' ? value : 0;
}

function text(value: FactValue | undefined): string | null {
    return typeof value === 'string' ? value : null;
}

/**
 * For AI calls, the AI's one-line summary of the issue (or what went wrong) says more than
 * the stored description. Also covers entries logged before descriptions held the summary.
 */
function description(entry: ActivityEntry): string {
    if (entry.event !== 'ai_call') {
        return entry.description;
    }

    const result = entry.context.result;
    const summary =
        result !== undefined && isFactObject(result)
            ? text(result.summary)
            : null;
    const error = text(entry.context.error);

    return summary ?? (error ? `Failed: ${error}` : entry.description);
}

function seconds(latencyMs: FactValue | undefined): string {
    return `${(number(latencyMs) / 1000).toFixed(1)}s`;
}

/** The AI's result for an ai_call entry, e.g. "high · text_tenant + email_owner". */
function aiResult(context: ActivityEntry['context']): string | null {
    const result = context.result;

    if (
        typeof result !== 'object' ||
        result === null ||
        Array.isArray(result)
    ) {
        return null;
    }

    const actions = Array.isArray(result.actions)
        ? result.actions
              .map((action) =>
                  typeof action === 'object' &&
                  action !== null &&
                  !Array.isArray(action)
                      ? action.action_type
                      : null,
              )
              .filter(Boolean)
              .join(' + ')
        : '';

    return `${result.priority} priority · ${actions}`;
}

const chip =
    'inline-flex items-center rounded-md bg-muted px-1.5 py-0.5 text-xs text-muted-foreground tabular-nums';
</script>

<template>
    <Head title="Activity log" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Activity log
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Every scan, AI call and human decision, in New Zealand time.
                </p>
            </div>

            <nav
                class="inline-flex rounded-lg bg-muted p-1"
                aria-label="Filter activity"
            >
                <Link
                    v-for="option in FILTERS"
                    :key="option.value"
                    :href="
                        activityIndex({
                            query:
                                option.value === 'all'
                                    ? {}
                                    : { filter: option.value },
                        })
                    "
                    preserve-scroll
                    :class="
                        cn(
                            'rounded-md px-3 py-1 text-sm transition-colors',
                            filter === option.value
                                ? 'bg-background font-medium shadow-xs'
                                : 'text-muted-foreground hover:text-foreground',
                        )
                    "
                >
                    {{ option.label }}
                </Link>
            </nav>
        </div>

        <div
            v-if="!entries.data.length"
            class="rounded-xl border border-dashed px-6 py-14 text-center text-sm text-muted-foreground"
        >
            Nothing here yet. Run a scan from Today's issues.
        </div>

        <section v-for="day in days" :key="day.key" class="space-y-4">
            <h2
                class="sticky top-0 z-10 bg-background/95 py-2 text-sm font-medium backdrop-blur"
            >
                {{ day.label }}
            </h2>

            <ol class="ml-3 space-y-5 border-l">
                <li
                    v-for="entry in day.entries"
                    :key="entry.id"
                    class="relative pl-7"
                >
                    <span
                        class="absolute top-0 -left-3 flex size-6 items-center justify-center rounded-full ring-4 ring-background"
                        :class="eventStyle(entry).iconClass"
                    >
                        <component
                            :is="eventStyle(entry).icon"
                            class="size-3.5"
                        />
                    </span>

                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <p class="text-sm font-medium">
                            {{ eventStyle(entry).title }}
                            <span
                                v-if="entry.issue_type"
                                class="font-normal text-muted-foreground"
                            >
                                · {{ entry.issue_type }} · {{ entry.property }}
                            </span>
                        </p>
                        <time class="text-xs text-muted-foreground">{{
                            entry.time
                        }}</time>
                    </div>

                    <p class="mt-0.5 text-sm text-muted-foreground">
                        {{ description(entry) }}
                    </p>

                    <!-- AI call details: the numbers that matter for cost and reliability -->
                    <div
                        v-if="entry.event === 'ai_call'"
                        class="mt-2 flex flex-wrap gap-1.5"
                    >
                        <span
                            :class="
                                cn(
                                    chip,
                                    text(entry.context.outcome) === 'ok'
                                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300'
                                        : 'bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300',
                                )
                            "
                        >
                            {{ text(entry.context.outcome) }}
                        </span>
                        <span :class="chip">{{
                            text(entry.context.model)
                        }}</span>
                        <span
                            v-if="entry.context.input_tokens !== null"
                            :class="chip"
                        >
                            {{
                                number(
                                    entry.context.input_tokens,
                                ).toLocaleString()
                            }}
                            in /
                            {{
                                number(
                                    entry.context.output_tokens,
                                ).toLocaleString()
                            }}
                            out tokens
                        </span>
                        <span
                            v-if="entry.context.latency_ms !== null"
                            :class="chip"
                            >{{ seconds(entry.context.latency_ms) }}</span
                        >
                        <span :class="chip"
                            >attempt {{ number(entry.context.attempt) }}</span
                        >
                        <span :class="chip"
                            >prompt
                            {{ text(entry.context.prompt_version) }}</span
                        >
                        <span v-if="aiResult(entry.context)" :class="chip">{{
                            aiResult(entry.context)
                        }}</span>
                    </div>
                    <!-- Scan counts -->
                    <div
                        v-if="entry.event === 'scan_completed'"
                        class="mt-2 flex flex-wrap gap-1.5"
                    >
                        <span :class="chip"
                            >{{
                                number(entry.context.signals_found)
                            }}
                            found</span
                        >
                        <span :class="chip"
                            >{{ number(entry.context.new_signals) }} new</span
                        >
                        <span :class="chip"
                            >{{ number(entry.context.reasoned) }} assessed by
                            AI</span
                        >
                        <span :class="chip"
                            >{{ number(entry.context.needs_review) }} need
                            review</span
                        >
                    </div>

                    <!-- Decisions: exactly what was "sent" -->
                    <details
                        v-if="text(entry.context.message)"
                        class="group mt-2 rounded-lg border bg-muted/30 px-3 py-2 text-sm"
                    >
                        <summary
                            class="cursor-pointer text-xs text-muted-foreground select-none"
                        >
                            Message
                            {{
                                entry.context.simulated
                                    ? 'sent (simulated)'
                                    : ''
                            }}
                            <template v-if="text(entry.context.recipient)"
                                >to
                                {{ text(entry.context.recipient) }}</template
                            >
                        </summary>
                        <p class="mt-2 leading-relaxed whitespace-pre-line">
                            {{ text(entry.context.message) }}
                        </p>
                    </details>
                </li>
            </ol>
        </section>

        <div
            v-if="entries.last_page > 1"
            class="flex items-center justify-between"
        >
            <Button
                variant="outline"
                size="sm"
                :disabled="!entries.prev_page_url"
                as-child
            >
                <Link
                    v-if="entries.prev_page_url"
                    :href="entries.prev_page_url"
                    preserve-scroll
                    >Newer</Link
                >
                <span v-else>Newer</span>
            </Button>
            <span class="text-xs text-muted-foreground"
                >Page {{ entries.current_page }} of
                {{ entries.last_page }}</span
            >
            <Button
                variant="outline"
                size="sm"
                :disabled="!entries.next_page_url"
                as-child
            >
                <Link
                    v-if="entries.next_page_url"
                    :href="entries.next_page_url"
                    preserve-scroll
                    >Older</Link
                >
                <span v-else>Older</span>
            </Button>
        </div>
    </div>
</template>
