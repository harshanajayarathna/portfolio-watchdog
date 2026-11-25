<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    ChevronDown,
    CircleCheck,
    CircleX,
    Inbox,
    RefreshCw,
    ShieldAlert,
    Sparkles,
    UserCheck,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import IssueCard from '@/components/watchdog/IssueCard.vue';
import ResetDemoDialog from '@/components/watchdog/ResetDemoDialog.vue';
import ScanProgress from '@/components/watchdog/ScanProgress.vue';
import StatCard from '@/components/watchdog/StatCard.vue';
import { highlightedIssueIds, todayInNewZealand } from '@/lib/watchdog';
import { dashboard } from '@/routes';
import { store as runScan } from '@/routes/scan';
import type { Issue, IssueStats } from '@/types/watchdog';

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Today's issues", href: dashboard() }],
    },
});

const props = defineProps<{
    issues: Issue[];
    stats: IssueStats;
    propertyCount: number;
    demoResetEnabled: boolean;
}>();

const page = usePage();
const scanning = ref(false);
const showResolved = ref(true);

// The server already sorts by urgency; splitting keeps that order in both groups.
const openIssues = computed(() =>
    props.issues.filter((issue) => !issue.is_resolved),
);
const resolvedIssues = computed(() =>
    props.issues.filter((issue) => issue.is_resolved),
);

// Remember which issues the latest scan found, so they stay highlighted while you work.
watch(
    () => page.flash.newIssueIds,
    (ids) => {
        if (ids) {
            highlightedIssueIds.value = ids;
        }
    },
    { immediate: true },
);

function scanNow(): void {
    router.post(
        runScan().url,
        {},
        {
            preserveScroll: true,
            onStart: () => {
                scanning.value = true;
                highlightedIssueIds.value = [];
            },
            onFinish: () => (scanning.value = false),
        },
    );
}
</script>

<template>
    <Head title="Today's issues" />

    <div class="mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Today's issues
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ todayInNewZealand() }} · {{ propertyCount }} properties
                    monitored
                </p>
            </div>
            <div class="flex items-center gap-2">
                <ResetDemoDialog v-if="demoResetEnabled && !scanning" />
                <Button :disabled="scanning" @click="scanNow">
                    <RefreshCw :class="{ 'animate-spin': scanning }" />
                    {{ scanning ? 'Scanning…' : 'Run scan now' }}
                </Button>
            </div>
        </div>

        <!-- The design principle, in one line -->
        <p
            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span class="inline-flex items-center gap-1.5"
                ><BadgeCheck class="size-3.5" /> Rules find the facts</span
            >
            <span class="inline-flex items-center gap-1.5"
                ><Sparkles class="size-3.5" /> AI does the judgement</span
            >
            <span class="inline-flex items-center gap-1.5"
                ><UserCheck class="size-3.5" /> You approve anything
                important</span
            >
        </p>

        <!-- Stats -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <StatCard
                label="Issues today"
                :value="stats.issues_today"
                :icon="Inbox"
            />
            <StatCard
                label="Awaiting approval"
                :value="stats.awaiting_approval"
                :icon="ShieldAlert"
                icon-class="text-amber-600 dark:text-amber-400"
            />
            <StatCard
                label="Approved today"
                :value="stats.approved_today"
                :icon="CircleCheck"
                icon-class="text-emerald-600 dark:text-emerald-400"
            />
            <StatCard
                label="Dismissed today"
                :value="stats.dismissed_today"
                :icon="CircleX"
            />
        </div>

        <!-- Scan in progress -->
        <ScanProgress v-if="scanning" :property-count="propertyCount" />

        <!-- Open issues, most urgent first -->
        <div v-if="openIssues.length" class="space-y-4">
            <IssueCard
                v-for="issue in openIssues"
                :key="issue.id"
                :issue="issue"
                :is-new="highlightedIssueIds.includes(issue.id)"
            />
        </div>

        <div
            v-else-if="resolvedIssues.length && !scanning"
            class="flex items-center gap-3 rounded-xl border border-dashed px-5 py-4 text-sm text-muted-foreground"
        >
            <CircleCheck
                class="size-4 text-emerald-600 dark:text-emerald-400"
            />
            All caught up: nothing is waiting for you.
        </div>

        <!-- Resolved today: compact rows at the bottom -->
        <Collapsible
            v-if="resolvedIssues.length"
            v-model:open="showResolved"
            class="space-y-3 pt-2"
        >
            <CollapsibleTrigger as-child>
                <button
                    type="button"
                    class="flex items-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground"
                >
                    <ChevronDown
                        class="size-4 transition-transform"
                        :class="{ '-rotate-90': !showResolved }"
                    />
                    Resolved today ({{ resolvedIssues.length }})
                </button>
            </CollapsibleTrigger>
            <CollapsibleContent class="space-y-2">
                <IssueCard
                    v-for="issue in resolvedIssues"
                    :key="issue.id"
                    :issue="issue"
                    :is-new="false"
                />
            </CollapsibleContent>
        </Collapsible>

        <div
            v-if="!issues.length && !scanning"
            class="flex flex-col items-center rounded-xl border border-dashed px-6 py-14 text-center"
        >
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted"
            >
                <Inbox class="size-5 text-muted-foreground" />
            </div>
            <h2 class="mt-4 font-medium">No open issues</h2>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                Run a scan to check all {{ propertyCount }} properties for late
                rent, repeat repairs, inspections, lease expiries and Healthy
                Homes deadlines.
            </p>
            <Button class="mt-5" @click="scanNow">
                <RefreshCw />
                Run scan now
            </Button>
        </div>
    </div>
</template>
