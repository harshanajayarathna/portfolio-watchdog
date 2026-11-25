import { ref } from 'vue';
import type { FactValue, Issue } from '@/types/watchdog';

export const NZ_TIME_ZONE = 'Pacific/Auckland';

/**
 * Issues found by the most recent "Run scan now". Kept outside any component so the
 * highlight survives approving or dismissing other issues, until the next full page load.
 */
export const highlightedIssueIds = ref<number[]>([]);

type Tone = {
    label: string;
    bar: string;
    badge: string;
};

/**
 * Calm, muted colours: one per priority, plus two for issues without an AI judgement.
 */
export function issueTone(issue: Issue): Tone {
    if (issue.status === 'needs_review' || issue.status === 'reviewed') {
        return {
            label: 'Needs review',
            bar: 'bg-violet-400',
            badge: 'bg-violet-50 text-violet-700 ring-violet-600/20 dark:bg-violet-500/10 dark:text-violet-300',
        };
    }

    switch (issue.priority) {
        case 'high':
            return {
                label: 'High',
                bar: 'bg-rose-500',
                badge: 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-500/10 dark:text-rose-300',
            };
        case 'medium':
            return {
                label: 'Medium',
                bar: 'bg-amber-400',
                badge: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300',
            };
        case 'low':
            return {
                label: 'Low',
                bar: 'bg-sky-400',
                badge: 'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-500/10 dark:text-sky-300',
            };
        default:
            return {
                label: 'Not assessed',
                bar: 'bg-slate-300',
                badge: 'bg-slate-50 text-slate-600 ring-slate-500/20 dark:bg-slate-500/10 dark:text-slate-300',
            };
    }
}

/** "days_until_notice_deadline" -> "Days until notice deadline" */
export function humanizeKey(key: string): string {
    const words = key.replace(/_/g, ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
}

const MONEY_KEY = /(rent|amount|cost)/;
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

const nzd = new Intl.NumberFormat('en-NZ', {
    style: 'currency',
    currency: 'NZD',
    maximumFractionDigits: 2,
    minimumFractionDigits: 0,
});

/** Turns a scalar fact into readable text: money, dates, yes/no. */
export function formatFact(key: string, value: FactValue): string {
    if (value === null) {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    if (typeof value === 'number' && MONEY_KEY.test(key)) {
        return nzd.format(value);
    }

    if (typeof value === 'string') {
        return ISO_DATE.test(value) ? formatDate(value) : value;
    }

    if (typeof value === 'number') {
        return value.toLocaleString('en-NZ');
    }

    // Lists and nested objects are normally laid out by FactsList; this is a readable fallback.
    return Array.isArray(value)
        ? value.map((item) => formatFact(key, item)).join(', ')
        : JSON.stringify(value);
}

/** "2026-11-22" -> "22 Nov 2026" */
export function formatDate(isoDate: string): string {
    return new Intl.DateTimeFormat('en-NZ', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${isoDate}T00:00:00Z`));
}

/** "Wednesday 25 November" in New Zealand, whatever the viewer's timezone. */
export function todayInNewZealand(): string {
    return new Intl.DateTimeFormat('en-NZ', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        timeZone: NZ_TIME_ZONE,
    }).format(new Date());
}

/** Same rule as App\Watchdog\DraftMessage: short text in square brackets, e.g. "[date/time]". */
const PLACEHOLDER_SOURCE = '\\[[^[\\]\\n]{1,40}\\]';

export function findPlaceholders(message: string): string[] {
    const matches = message.match(new RegExp(PLACEHOLDER_SOURCE, 'g')) ?? [];

    return [...new Set(matches)];
}

/** Splits a message into plain text and placeholders, so placeholders can be highlighted. */
export function splitPlaceholders(
    message: string,
): { text: string; isPlaceholder: boolean }[] {
    const isPlaceholder = new RegExp(`^${PLACEHOLDER_SOURCE}$`);

    return message
        .split(new RegExp(`(${PLACEHOLDER_SOURCE})`))
        .filter((part) => part !== '')
        .map((part) => ({
            text: part,
            isPlaceholder: isPlaceholder.test(part),
        }));
}

export function placeholderWarning(placeholders: string[]): string {
    return `Replace ${placeholders.join(', ')} before sending.`;
}

export function isFactObject(
    value: FactValue,
): value is { [key: string]: FactValue } {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}
