export type Priority = 'high' | 'medium' | 'low';

export type IssueStatus = 'new' | 'reasoned' | 'needs_review' | 'reviewed';

export type ActionStatus = 'pending' | 'approved' | 'edited' | 'dismissed';

export type ActionType =
    | 'email_owner'
    | 'text_tenant'
    | 'book_inspection'
    | 'create_task'
    | 'no_action';

/** Facts are free-form JSON from the rule checks. */
export type FactValue =
    | string
    | number
    | boolean
    | null
    | FactValue[]
    | { [key: string]: FactValue };

export type IssueAction = {
    id: number;
    position: number;
    type: ActionType;
    type_label: string;
    recipient: string | null;
    /** Already signed with the viewer's name in place of "[Property Manager]". */
    draft_message: string | null;
    /** Placeholders still to fill in, e.g. ["[date/time]"]. */
    placeholders: string[];
    final_message: string | null;
    requires_approval: boolean;
    status: ActionStatus;
    decided_by: string | null;
    decided_ago: string | null;
};

export type Issue = {
    id: number;
    type: string;
    type_label: string;
    status: IssueStatus;
    is_resolved: boolean;
    priority: Priority | null;
    summary: string | null;
    reasoning: string | null;
    facts: Record<string, FactValue>;
    detected_at: string;
    detected_ago: string;
    property: {
        address: string;
        suburb: string;
        city: string;
        owner_name: string;
    };
    tenant_name: string | null;
    actions: IssueAction[];
};

export type IssueStats = {
    issues_today: number;
    awaiting_approval: number;
    approved_today: number;
    dismissed_today: number;
};

export type ActivityCategory = 'scans' | 'ai' | 'decisions' | 'other';

export type ActivityEntry = {
    id: number;
    event: string;
    category: ActivityCategory;
    description: string;
    time: string;
    date_key: string;
    date_label: string;
    user: string | null;
    property: string | null;
    issue_type: string | null;
    context: Record<string, FactValue>;
};

/** The parts of Laravel's paginator JSON the activity page uses. */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
