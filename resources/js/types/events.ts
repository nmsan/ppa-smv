export type EventStatus = 'draft' | 'on_sale' | 'closed' | 'held' | 'cancelled';
export type EventCategory = 'reunion' | 'sports' | 'music' | 'fundraiser' | 'education' | 'school_project' | 'social' | 'other';
export type EventVisibility = 'public' | 'members';

export interface EventRow {
    id: string;
    name: string;
    venue: string | null;
    starts_at: string;
    status: EventStatus;
    capacity: number | null;
    people_sold: number;
    income_cents: number;
}

export interface EventDetails {
    id: string;
    name: string;
    venue: string | null;
    starts_at: string;
    description: string | null;
    status: EventStatus;
    status_label: string;
    category: EventCategory;
    category_label: string;
    visibility: EventVisibility;
    visibility_label: string;
    sales_close_at: string | null;
    capacity: number | null;
    artwork_url: string | null;
    cancel_reason: string | null;
    cancelled_at: string | null;
    held_at: string | null;
}

/** What the viewer may do on an event's workspace; the server decides. */
export interface EventCan {
    edit: boolean;
    open_sales: boolean;
    close_sales: boolean;
    mark_held: boolean;
    cancel: boolean;
    duplicate: boolean;
    appoint_admins: boolean;
    void_sales: boolean;
    sell: boolean;
    /** Change the committee and its tasks; false once the event is over. */
    organise: boolean;
    /** Change the budget; false once the event is over. */
    plan_budget: boolean;
    /** The treasurer's check of each expense. */
    verify_expenses: boolean;
    announce: boolean;
}

export interface CommitteeRow {
    id: string;
    member_id: string;
    name: string;
    membership_number: string | null;
    batch: number | null;
    phone: string | null;
    responsibility: string | null;
    is_coordinator: boolean;
    has_login: boolean;
    is_admin: boolean;
    open_tasks: number;
}

export interface CommitteeCandidate {
    id: string;
    name: string;
    membership_number: string | null;
    batch: number | null;
    has_login: boolean;
}

export type TaskStatus = 'to_do' | 'doing' | 'done';
export type TaskPriority = 'low' | 'normal' | 'high';
export type TaskGroup = 'overdue' | 'this_week' | 'later' | 'no_date' | 'done';

export interface TaskRow {
    id: string;
    title: string;
    details: string | null;
    assignee: { id: string; name: string; current: boolean } | null;
    due_on: string | null;
    priority: TaskPriority;
    status: TaskStatus;
    status_label: string;
    done_at: string | null;
    overdue: boolean;
    group: TaskGroup;
}

export const taskGroupLabel: Record<TaskGroup, string> = {
    overdue: 'Overdue',
    this_week: 'This week',
    later: 'Later',
    no_date: 'No date',
    done: 'Done',
};

/** Initials for an avatar: "Kamal Silva" → "KS". */
export function initials(name: string) {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .map((w) => w[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
}

/**
 * A task's date as volunteers say it, against today's date from the server:
 * "Due today", "Due tomorrow", "2 days overdue", "Due Tue 4 Mar".
 */
export function dueLabel(task: Pick<TaskRow, 'due_on' | 'status' | 'done_at'>, today: string) {
    if (task.status === 'done') return task.done_at ? `Done ${shortDate(task.done_at.slice(0, 10), today)}` : 'Done';
    if (!task.due_on) return 'No date';
    const days = Math.round((Date.parse(task.due_on) - Date.parse(today)) / 86_400_000);
    if (days < 0) return `${-days} ${days === -1 ? 'day' : 'days'} overdue`;
    if (days === 0) return 'Due today';
    if (days === 1) return 'Due tomorrow';
    return `Due ${shortDate(task.due_on, today)}`;
}

/** "2027-03-04" → "Thu 4 Mar", with the year only when it is not this year. */
export function shortDate(iso: string, today: string) {
    const d = new Date(`${iso}T00:00`);
    return d.toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        ...(iso.slice(0, 4) !== today.slice(0, 4) ? { year: 'numeric' } : {}),
    });
}

export interface TicketTypeRow {
    id: string;
    name: string;
    price_cents: number;
    people: number;
    quantity: number | null;
    members_only: boolean;
    on_sale: boolean;
    colour: string | null;
    artwork_url: string | null;
    units_sold: number;
    units_left: number | null;
    people_sold: number;
    income_cents: number;
}

export interface SaleTicket {
    id: string;
    number: string;
    type: string;
    place: number;
    of: number;
    cancelled: boolean;
    admitted: boolean;
    holder: string;
    url: string;
}

export interface SaleRow {
    id: string;
    buyer_name: string;
    buyer_phone: string | null;
    buyer_email: string | null;
    member_number: string | null;
    payment_method: 'cash' | 'bank_transfer' | 'other' | 'online';
    reference: string | null;
    note: string | null;
    total_cents: number;
    sold_at: string;
    sold_by: string | null;
    tickets_sent_at: string | null;
    voided: boolean;
    void_reason: string | null;
    tickets: SaleTicket[];
}

export const statusLabel: Record<EventStatus, string> = {
    draft: 'Draft',
    on_sale: 'On sale',
    closed: 'Sales closed',
    held: 'Held',
    cancelled: 'Cancelled',
};

/** One colour per status, always with its word beside it (docs/design/events-ux.md). */
export const statusClass: Record<EventStatus, string> = {
    draft: 'bg-muted text-muted-foreground',
    on_sale: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200',
    closed: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    held: 'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-200',
    cancelled: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
};

export const categoryLabel: Record<EventCategory, string> = {
    reunion: 'Reunion or get-together',
    sports: 'Sports',
    music: 'Music show',
    fundraiser: 'Fundraiser',
    education: 'Education or careers',
    school_project: 'School project',
    social: 'Social or community',
    other: 'Other',
};

export const paymentLabel: Record<SaleRow['payment_method'], string> = {
    cash: 'Cash',
    bank_transfer: 'Bank transfer',
    other: 'Other',
    online: 'Online',
};

/** "2027-03-15 19:00" → "Mon 15 Mar 2027, 7:00 pm" */
export function formatWhen(value: string | null) {
    if (!value) return '–';
    const d = new Date(value.replace(' ', 'T'));
    return d.toLocaleString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

/** A wa.me link that opens WhatsApp with the tickets' links, addressed to a Sri Lankan number when there is one (077… → 9477…). */
export function whatsAppLink(sale: SaleRow, eventName: string) {
    const lines = sale.tickets.filter((t) => !t.cancelled).map((t) => `${t.number} (${t.type}${t.of > 1 ? ` ${t.place} of ${t.of}` : ''}): ${t.url}`);
    const text = [`Your tickets for ${eventName}. Show each QR code at the entrance.`, ...lines].join('\n');
    let phone = (sale.buyer_phone ?? '').replace(/\D/g, '');
    if (phone.length === 10 && phone.startsWith('0')) phone = `94${phone.slice(1)}`;
    return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`;
}
