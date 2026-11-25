<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp, Database, Eye, Sparkles } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import ActionItem from '@/components/watchdog/ActionItem.vue';
import FactsList from '@/components/watchdog/FactsList.vue';
import { issueTone } from '@/lib/watchdog';
import { reviewed } from '@/routes/issues';
import type { Issue, IssueAction } from '@/types/watchdog';

const props = defineProps<{
    issue: Issue;
    isNew: boolean;
}>();

const tone = computed(() => issueTone(props.issue));
const hasJudgement = computed(() => props.issue.status === 'reasoned');

// Resolved issues show as a compact row until opened.
const expanded = ref(false);
const isCompact = computed(() => props.issue.is_resolved && !expanded.value);
const showAsNew = computed(() => props.isNew && !props.issue.is_resolved);

function actionResult(action: IssueAction): string {
    switch (action.status) {
        case 'approved':
            return action.type === 'create_task' || action.type === 'no_action'
                ? 'done'
                : 'sent';
        case 'edited':
            return 'edited & sent';
        case 'dismissed':
            return 'dismissed';
        default:
            return 'pending';
    }
}

/** "Text tenant: sent · Email owner: dismissed" */
const outcome = computed(() =>
    props.issue.status === 'reviewed'
        ? 'Reviewed manually'
        : props.issue.actions
              .map((action) => `${action.type_label}: ${actionResult(action)}`)
              .join(' · '),
);

// Without an AI judgement the facts are all a human has, so show them straight away.
const showDetails = ref(!hasJudgement.value && !props.issue.is_resolved);

const markingReviewed = ref(false);

function markReviewed(): void {
    router.post(
        reviewed(props.issue.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (markingReviewed.value = true),
            onFinish: () => (markingReviewed.value = false),
        },
    );
}
</script>

<template>
    <!-- Resolved: one compact, dimmed row; click to see the full card -->
    <article
        v-if="isCompact"
        class="relative overflow-hidden rounded-lg border bg-card opacity-70 transition-opacity hover:opacity-100"
    >
        <span
            class="absolute inset-y-0 left-0 w-1"
            :class="tone.bar"
            aria-hidden="true"
        />
        <button
            type="button"
            class="flex w-full items-center gap-3 py-2.5 pr-4 pl-5 text-left text-sm"
            :aria-expanded="false"
            @click="expanded = true"
        >
            <span
                class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
                :class="tone.badge"
            >
                {{ tone.label }}
            </span>
            <span class="shrink-0 font-medium">{{
                issue.property.address
            }}</span>
            <span class="hidden shrink-0 text-muted-foreground sm:inline">{{
                issue.type_label
            }}</span>
            <span class="ml-auto truncate text-xs text-muted-foreground">{{
                outcome
            }}</span>
            <ChevronDown class="size-4 shrink-0 text-muted-foreground" />
        </button>
    </article>

    <article
        v-else
        class="relative overflow-hidden rounded-xl border bg-card shadow-xs transition-all"
        :class="{
            'opacity-80': issue.is_resolved,
            'animate-in ring-2 ring-sky-400/40 duration-500 fade-in slide-in-from-top-2':
                showAsNew,
        }"
    >
        <span
            class="absolute inset-y-0 left-0 w-1"
            :class="tone.bar"
            aria-hidden="true"
        />

        <div class="space-y-4 p-5 pl-6">
            <!-- At a glance: priority, type, address, summary -->
            <header class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span
                        class="inline-flex items-center rounded-full px-2 py-0.5 font-medium ring-1 ring-inset"
                        :class="tone.badge"
                    >
                        {{ tone.label }}
                    </span>
                    <span class="text-muted-foreground">{{
                        issue.type_label
                    }}</span>
                    <span
                        v-if="showAsNew"
                        class="rounded-full bg-sky-100 px-2 py-0.5 font-medium text-sky-700 dark:bg-sky-500/15 dark:text-sky-300"
                    >
                        New
                    </span>
                    <span
                        v-if="issue.is_resolved"
                        class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300"
                    >
                        Resolved
                    </span>
                    <span class="ml-auto text-muted-foreground"
                        >Detected {{ issue.detected_ago }}</span
                    >
                    <button
                        v-if="issue.is_resolved"
                        type="button"
                        class="flex items-center gap-0.5 font-medium text-muted-foreground hover:text-foreground"
                        @click="expanded = false"
                    >
                        <ChevronUp class="size-3.5" />
                        Collapse
                    </button>
                </div>

                <h3 class="text-base font-semibold">
                    {{ issue.property.address }}
                    <span class="font-normal text-muted-foreground"
                        >· {{ issue.property.suburb }},
                        {{ issue.property.city }}</span
                    >
                </h3>

                <p v-if="hasJudgement" class="text-sm text-foreground/90">
                    {{ issue.summary }}
                </p>
                <p
                    v-else-if="issue.status === 'new'"
                    class="text-sm text-muted-foreground"
                >
                    Not assessed yet: the last scan stopped before the AI
                    reached this issue. It will be assessed on the next scan.
                </p>
                <p
                    v-else-if="issue.status === 'needs_review'"
                    class="text-sm text-violet-700 dark:text-violet-300"
                >
                    The AI couldn't assess this issue. Please review the facts
                    below and act manually.
                </p>
                <p v-else class="text-sm text-muted-foreground">
                    Reviewed manually.
                </p>
            </header>

            <!-- Why: the AI's judgement next to the data it was based on -->
            <Collapsible v-model:open="showDetails">
                <CollapsibleTrigger as-child>
                    <button
                        type="button"
                        class="flex items-center gap-1 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                    >
                        <ChevronDown
                            class="size-3.5 transition-transform"
                            :class="{ 'rotate-180': showDetails }"
                        />
                        {{
                            hasJudgement
                                ? 'Why? Show reasoning and facts'
                                : 'Facts from the rule check'
                        }}
                    </button>
                </CollapsibleTrigger>

                <CollapsibleContent>
                    <div
                        class="mt-3 grid gap-4"
                        :class="{ 'md:grid-cols-2': hasJudgement }"
                    >
                        <section
                            v-if="hasJudgement"
                            class="rounded-lg border bg-muted/30 p-4"
                        >
                            <h4
                                class="mb-2 flex items-center gap-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                <Sparkles class="size-3.5" />
                                AI reasoning
                            </h4>
                            <p class="text-sm leading-relaxed">
                                {{ issue.reasoning }}
                            </p>
                        </section>

                        <section class="rounded-lg border bg-muted/30 p-4">
                            <h4
                                class="mb-2 flex items-center gap-1.5 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                <Database class="size-3.5" />
                                Facts from the rule check
                            </h4>
                            <FactsList :facts="issue.facts" />
                        </section>
                    </div>
                </CollapsibleContent>
            </Collapsible>

            <!-- What to do: 1-2 actions, each decided separately -->
            <div v-if="issue.actions.length" class="space-y-3">
                <ActionItem
                    v-for="action in issue.actions"
                    :key="action.id"
                    :action="action"
                />
            </div>

            <Button
                v-if="issue.status === 'needs_review'"
                size="sm"
                variant="outline"
                :disabled="markingReviewed"
                @click="markReviewed"
            >
                <Eye />
                Mark as reviewed
            </Button>
        </div>
    </article>
</template>
