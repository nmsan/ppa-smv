/** Shapes the Accounts pages receive. Amounts are whole cents; a line's sign is decided by the form it is on. */

export interface AccountOption {
    id: string;
    name: string;
    group: string;
    kind: string | null;
    needs_fund: boolean;
}

export interface FundOption {
    id: string;
    name: string;
    kind: 'general' | 'restricted' | 'event';
}

export interface EventOption {
    id: string;
    name: string;
    date: string;
}

export interface FormOptions {
    money_accounts: AccountOption[];
    receive_accounts: AccountOption[];
    pay_accounts: AccountOption[];
    all_accounts: AccountOption[];
    funds: FundOption[];
    events: EventOption[];
    today: string;
}

export interface EntrySummary {
    id: string;
    number: string;
    kind: string;
    kind_label: string;
    entered_on: string;
    description: string;
    counterparty: string | null;
    amount_cents: number;
    reversed: boolean;
    is_reversal: boolean;
}

export interface BookRow extends EntrySummary {
    in_cents: number;
    out_cents: number;
    balance_cents: number;
    via?: string | null;
}

export const groupLabel: Record<string, string> = {
    money: 'Money',
    owed_to_us: 'Owed to us',
    we_owe: 'We owe',
    funds: 'Funds',
    income: 'Income',
    expenditure: 'Expenditure',
};

export function formatDate(iso: string) {
    return new Date(iso.slice(0, 10) + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
}

/** A typed amount such as "45,000" or "1250.50" as cents, or 0 when it can't be read. */
export function typedCents(value: string) {
    const n = Number(value.replace(/,/g, ''));
    return Number.isFinite(n) ? Math.round(n * 100) : 0;
}

/**
 * What other modules' money forms receive once the books are open (null until then):
 * the accounts the person may record into, the suggestion per way of paying, and the funds.
 */
export interface BooksChoices {
    opens_on: string;
    money_accounts: { id: string; name: string; kind: string }[];
    defaults: Record<string, string>;
    funds: { id: string; name: string; kind: string }[];
    /** On an event's page, for the treasurer: advances to its suppliers that a bill can be paid from. */
    advances?: { id: string; name: string; held_cents: number }[];
}
