<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    CalendarCheck,
    Check,
    ChevronDown,
    CircleCheck,
    CircleSlash,
    ClipboardList,
    Mail,
    MessageSquareText,
    Pencil,
    ShieldAlert,
    TriangleAlert,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    findPlaceholders,
    placeholderWarning,
    splitPlaceholders,
} from '@/lib/watchdog';
import { approve, dismiss } from '@/routes/actions';
import type { ActionType, IssueAction } from '@/types/watchdog';

const props = defineProps<{
    action: IssueAction;
}>();

const ICONS: Record<ActionType, typeof Mail> = {
    email_owner: Mail,
    text_tenant: MessageSquareText,
    book_inspection: CalendarCheck,
    create_task: ClipboardList,
    no_action: CircleSlash,
};

const APPROVE_LABELS: Record<ActionType, string> = {
    email_owner: 'Approve & send',
    text_tenant: 'Approve & send',
    book_inspection: 'Approve & send',
    create_task: 'Create task',
    no_action: 'Acknowledge',
};

/** Messages longer than this start collapsed to their first 4 lines. */
const LONG_MESSAGE_LINES = 4;
const LONG_MESSAGE_CHARACTERS = 320;

const editing = ref(false);
const editedMessage = ref('');
const expanded = ref(false);
const processing = ref<'approve' | 'dismiss' | null>(null);
const error = ref<string | undefined>();

const isPending = computed(() => props.action.status === 'pending');
const hasMessage = computed(() => props.action.draft_message !== null);
const shownMessage = computed(
    () => props.action.final_message ?? props.action.draft_message ?? '',
);
const messageParts = computed(() => splitPlaceholders(shownMessage.value));
const isLong = computed(
    () =>
        shownMessage.value.split('\n').length > LONG_MESSAGE_LINES ||
        shownMessage.value.length > LONG_MESSAGE_CHARACTERS,
);

function startEditing(warning?: string): void {
    editedMessage.value = props.action.draft_message ?? '';
    error.value = warning;
    editing.value = true;
}

function submitApproval(): void {
    // A message with "[date/time]" etc. can't be sent: open the editor instead.
    const placeholders = editing.value
        ? findPlaceholders(editedMessage.value)
        : props.action.placeholders;

    if (placeholders.length > 0) {
        if (editing.value) {
            error.value = placeholderWarning(placeholders);
        } else {
            startEditing(placeholderWarning(placeholders));
        }

        return;
    }

    // Only send "message" when editing, so the server knows the draft was changed.
    const data = editing.value ? { message: editedMessage.value } : {};

    router.post(approve(props.action.id).url, data, {
        preserveScroll: true,
        onStart: () => (processing.value = 'approve'),
        onFinish: () => (processing.value = null),
        onSuccess: () => (editing.value = false),
        onError: (errors) => {
            // The server applies the same placeholder rule as a safety net.
            if (!editing.value) {
                startEditing();
            }

            error.value = errors.message;
        },
    });
}

function submitDismissal(): void {
    router.post(
        dismiss(props.action.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (processing.value = 'dismiss'),
            onFinish: () => (processing.value = null),
        },
    );
}
</script>

<template>
    <div
        class="rounded-lg border bg-muted/30 p-4 transition-opacity"
        :class="{ 'opacity-60': action.status === 'dismissed' }"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2 text-sm">
                <component
                    :is="ICONS[action.type]"
                    class="size-4 shrink-0 text-muted-foreground"
                />
                <span class="font-medium">{{ action.type_label }}</span>
                <span
                    v-if="action.recipient"
                    class="truncate text-muted-foreground"
                    >to {{ action.recipient }}</span
                >
            </div>

            <span
                v-if="action.requires_approval"
                class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-amber-600/20 ring-inset dark:bg-amber-500/10 dark:text-amber-300"
            >
                <ShieldAlert class="size-3" />
                Needs your approval
            </span>
            <span
                v-else
                class="inline-flex items-center gap-1 rounded-full bg-slate-50 px-2 py-0.5 text-xs font-medium text-slate-600 ring-1 ring-slate-500/20 ring-inset dark:bg-slate-500/10 dark:text-slate-300"
            >
                Low risk · approval optional
            </span>
        </div>

        <template v-if="hasMessage">
            <!-- Editing: the box grows with the text, so there's no inner scrollbar -->
            <div v-if="editing" class="mt-3 space-y-2">
                <textarea
                    v-model="editedMessage"
                    v-focus
                    :rows="Math.min(20, editedMessage.split('\n').length + 1)"
                    class="field-sizing-content min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm leading-relaxed shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    aria-label="Edit message"
                />
                <InputError :message="error" />
            </div>

            <!-- Reading: first 4 lines, expandable to full height; placeholders highlighted -->
            <div v-else class="mt-3">
                <p
                    class="rounded-md border bg-background px-3 py-2 text-sm leading-relaxed whitespace-pre-line"
                    :class="{
                        'line-clamp-4': isLong && !expanded,
                        'line-through': action.status === 'dismissed',
                    }"
                >
                    <template v-for="(part, index) in messageParts" :key="index"
                        ><mark
                            v-if="part.isPlaceholder"
                            class="rounded bg-amber-100 px-0.5 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200"
                            >{{ part.text }}</mark
                        ><template v-else>{{ part.text }}</template></template
                    >
                </p>
                <button
                    v-if="isLong"
                    type="button"
                    class="mt-1.5 flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground"
                    @click="expanded = !expanded"
                >
                    <ChevronDown
                        class="size-3.5 transition-transform"
                        :class="{ 'rotate-180': expanded }"
                    />
                    {{ expanded ? 'Show less' : 'Show full message' }}
                </button>
                <p
                    v-if="isPending && action.placeholders.length"
                    class="mt-2 flex items-center gap-1.5 text-xs text-amber-800 dark:text-amber-300"
                >
                    <TriangleAlert class="size-3.5" />
                    Fill in {{ action.placeholders.join(', ') }} before sending.
                </p>
            </div>
        </template>

        <!-- Pending: the three decisions -->
        <div v-if="isPending" class="mt-3 flex flex-wrap items-center gap-2">
            <template v-if="editing">
                <Button
                    size="sm"
                    :disabled="processing !== null"
                    @click="submitApproval"
                >
                    <Spinner v-if="processing === 'approve'" />
                    <Check v-else />
                    Save & approve
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    :disabled="processing !== null"
                    @click="editing = false"
                >
                    Cancel
                </Button>
            </template>
            <template v-else>
                <Button
                    size="sm"
                    :disabled="processing !== null"
                    @click="submitApproval"
                >
                    <Spinner v-if="processing === 'approve'" />
                    <Check v-else />
                    {{ APPROVE_LABELS[action.type] }}
                </Button>
                <Button
                    v-if="hasMessage"
                    size="sm"
                    variant="outline"
                    :disabled="processing !== null"
                    @click="startEditing()"
                >
                    <Pencil />
                    Edit
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    class="text-muted-foreground"
                    :disabled="processing !== null"
                    @click="submitDismissal"
                >
                    <Spinner v-if="processing === 'dismiss'" />
                    <X v-else />
                    Dismiss
                </Button>
            </template>
        </div>

        <!-- Decided: who did what -->
        <p
            v-else-if="action.status === 'dismissed'"
            class="mt-3 text-xs text-muted-foreground"
        >
            Dismissed by {{ action.decided_by }} · {{ action.decided_ago }}
        </p>
        <p
            v-else
            class="mt-3 flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
        >
            <CircleCheck class="size-3.5" />
            {{
                action.status === 'edited' ? 'Edited and approved' : 'Approved'
            }}
            by {{ action.decided_by }} · {{ action.decided_ago }}
            <span
                v-if="hasMessage && action.type !== 'create_task'"
                class="font-normal text-muted-foreground"
                >· sent (simulated)</span
            >
        </p>
    </div>
</template>
