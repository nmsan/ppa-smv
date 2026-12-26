import { MoneyTile, Notice, PageHeader, panel, Status, Tiles } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
import StatTile from '@/components/dashboard/stat-tile';
import FlashMessage from '@/components/domain/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle, Upload } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

type StatementLine = {
    id: string;
    date: string;
    description: string;
    reference: string | null;
    amount_cents: number;
    balance_cents: number | null;
    match_id: string | null;
};

type BookLine = {
    id: string;
    entry_id: string;
    number: string;
    date: string;
    description: string;
    reference: string | null;
    amount_cents: number;
};

type OutstandingItem = {
    id: string;
    entry_id: string | null;
    number: string;
    date: string;
    description: string;
    cheque_number: string | null;
    amount_cents: number;
};

interface Props {
    can: { keep: boolean; sign_off: boolean };
    account: { id: string; name: string; balance_cents: number };
    banks: { id: string; name: string }[];
    month: { value: string; label: string; closed: boolean; ended: boolean };
    months: { value: string; label: string }[];
    statements: { id: string; file_name: string; first_on: string | null; last_on: string | null; lines_added: number; uploaded_by: string | null }[];
    statement_lines: StatementLine[];
    unmatched_statement: StatementLine[];
    unmatched_books: BookLine[];
    suggestions: { statement_line_ids: string[]; journal_line_ids: string[]; amount_cents: number; why: string }[];
    matches: { id: string; kind: string; matched_by: string | null; statement: StatementLine[]; books: BookLine[] }[];
    reconciliation: {
        month_end: string;
        book_balance_cents: number;
        statement_balance_cents: number | null;
        not_presented: OutstandingItem[];
        not_presented_cents: number;
        not_credited: OutstandingItem[];
        not_credited_cents: number;
        adjusted_cents: number | null;
        difference_cents: number | null;
        statement_not_in_books: number;
    };
    prepared: {
        id: string;
        statement_balance_cents: number;
        prepared_by: string | null;
        prepared_by_me: boolean;
        signed_off_by: string | null;
        current: boolean;
    } | null;
}

const kindLabel: Record<string, string> = {
    auto: 'Matched on its own',
    manual: 'Matched by hand',
    opening: 'In the opening balance',
    cancelled: 'Entry and its reversal: never reached the bank',
};

/** Signed amounts read from our side: money in plain, money out with a minus. */
function signed(cents: number) {
    return cents < 0 ? `−${lkr(-cents, true)}` : lkr(cents, true);
}

function Upload_({ accountId }: { accountId: string }) {
    const form = useForm<{ file: File | null }>({ file: null });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.bank.statements.store', accountId), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form onSubmit={submit} className={`${panel} flex flex-wrap items-end gap-3 p-4`}>
            <div className="grid gap-2">
                <Label htmlFor="file">Bank statement (CSV or Excel from online banking)</Label>
                <Input id="file" type="file" accept=".csv,.xlsx,.txt" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                <InputError message={form.errors.file} />
            </div>
            <Button type="submit" disabled={form.processing || !form.data.file}>
                {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Upload className="size-4" />}
                Read the statement
            </Button>
            <p className="text-muted-foreground basis-full text-xs">Uploading a statement that overlaps an earlier one adds only the new lines.</p>
        </form>
    );
}

function Reconciliation({ props }: { props: Props }) {
    const r = props.reconciliation;
    const form = useForm({ statement_balance: r.statement_balance_cents === null ? '' : (r.statement_balance_cents / 100).toFixed(2) });
    const typed = Number(form.data.statement_balance.replace(/[^\d.-]/g, '') || 'NaN');
    const statement = Number.isNaN(typed) ? null : Math.round(typed * 100);
    const adjusted = statement === null ? null : statement - r.not_presented_cents + r.not_credited_cents;
    const difference = adjusted === null ? null : r.book_balance_cents - adjusted;
    const canPrepare = props.can.keep && props.month.ended && !props.month.closed;
    const errors = form.errors as Record<string, string>;
    const p = props.prepared;

    const prepare: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.bank.reconcile', [props.account.id, props.month.value]), { preserveScroll: true });
    };

    return (
        <section className="space-y-3">
            <SectionLabel>Reconciliation at {formatDate(r.month_end)}</SectionLabel>
            <form onSubmit={prepare} className={`${panel} max-w-2xl space-y-3 p-5 text-sm`}>
                <div className="flex items-center justify-between gap-4">
                    <Label htmlFor="statement_balance">Balance on the statement</Label>
                    <Input
                        id="statement_balance"
                        inputMode="decimal"
                        className="w-44 text-right whitespace-nowrap tabular-nums"
                        value={form.data.statement_balance}
                        disabled={!canPrepare}
                        onChange={(e) => form.setData('statement_balance', e.target.value)}
                    />
                </div>
                <InputError message={errors.statement_balance} />
                <Outstanding title="Less: paid out, not yet presented" items={r.not_presented} total={-r.not_presented_cents} />
                <Outstanding title="Add: paid in, not yet credited" items={r.not_credited} total={r.not_credited_cents} />
                <div className="flex justify-between border-t pt-2 font-medium">
                    <span>Comes to</span>
                    <span className="whitespace-nowrap tabular-nums">{adjusted === null ? '—' : signed(adjusted)}</span>
                </div>
                <div className="flex justify-between">
                    <span>Balance in the books</span>
                    <span className="whitespace-nowrap tabular-nums">{signed(r.book_balance_cents)}</span>
                </div>
                <div
                    className={cn(
                        'flex justify-between font-semibold',
                        difference === 0 ? 'text-green-700 dark:text-green-400' : 'text-amber-700 dark:text-amber-400',
                    )}
                >
                    <span>Difference</span>
                    <span className="whitespace-nowrap tabular-nums">
                        {difference === null ? '—' : difference === 0 ? 'Nil' : signed(difference)}
                    </span>
                </div>
                {r.statement_not_in_books > 0 && (
                    <p className="text-amber-700 dark:text-amber-400">
                        {r.statement_not_in_books} {r.statement_not_in_books === 1 ? 'line' : 'lines'} on the statement{' '}
                        {r.statement_not_in_books === 1 ? 'is' : 'are'} not in the books yet: match or enter{' '}
                        {r.statement_not_in_books === 1 ? 'it' : 'them'} below.
                    </p>
                )}
                <InputError message={errors.form} />
                {canPrepare && (
                    <Button type="submit" disabled={form.processing || difference !== 0 || r.statement_not_in_books > 0}>
                        {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                        Prepare the reconciliation
                    </Button>
                )}
                {!props.month.ended && <p className="text-muted-foreground">The month has not ended yet.</p>}
                {props.month.closed && <p className="text-muted-foreground">{props.month.label} is closed.</p>}
            </form>

            {p && (
                <div className={`${panel} flex max-w-2xl flex-wrap items-center justify-between gap-3 p-4 text-sm`}>
                    <div className="space-y-1">
                        <p>
                            Prepared by {p.prepared_by ?? 'someone'} at a statement balance of{' '}
                            <span className="whitespace-nowrap tabular-nums">{signed(p.statement_balance_cents)}</span>.
                        </p>
                        {p.signed_off_by ? (
                            <Status tone="done">
                                <CheckCircle2 className="mr-1 size-3.5" aria-hidden /> Signed off by {p.signed_off_by}
                            </Status>
                        ) : p.current ? (
                            <Status tone="waiting">Waiting for the finance reviewer</Status>
                        ) : (
                            <Status tone="stopped">The books have changed since: prepare it again</Status>
                        )}
                    </div>
                    {props.can.sign_off && !p.signed_off_by && p.current && !p.prepared_by_me && (
                        <Button
                            size="sm"
                            onClick={() => router.post(route('admin.accounts.reconciliations.sign-off', p.id), {}, { preserveScroll: true })}
                        >
                            Sign off
                        </Button>
                    )}
                </div>
            )}
        </section>
    );
}

function Outstanding({ title, items, total }: { title: string; items: OutstandingItem[]; total: number }) {
    return (
        <div>
            <div className="flex justify-between">
                <span>{title}</span>
                <span className="whitespace-nowrap tabular-nums">{items.length === 0 ? 'None' : signed(total)}</span>
            </div>
            {items.length > 0 && (
                <ul className="text-muted-foreground mt-1 space-y-0.5 pl-4 text-xs">
                    {items.map((i) => (
                        <li key={i.id} className="flex justify-between gap-4">
                            <span>
                                {formatDate(i.date)} · {i.number}
                                {i.cheque_number && ` · cheque ${i.cheque_number}`} · {i.description}
                            </span>
                            <span className="whitespace-nowrap tabular-nums">{signed(i.amount_cents)}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Matching({ props }: { props: Props }) {
    const [statement, setStatement] = useState<string[]>([]);
    const [books, setBooks] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const toggle = (list: string[], set: (v: string[]) => void, id: string) => set(list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
    const statementTotal = useMemo(
        () => props.unmatched_statement.filter((s) => statement.includes(s.id)).reduce((a, s) => a + s.amount_cents, 0),
        [props.unmatched_statement, statement],
    );
    const booksTotal = useMemo(
        () => props.unmatched_books.filter((b) => books.includes(b.id)).reduce((a, b) => a + b.amount_cents, 0),
        [props.unmatched_books, books],
    );
    const post = (url: string, data: Record<string, unknown>) =>
        router.post(url, data as never, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => {
                setStatement([]);
                setBooks([]);
            },
        });
    const keep = props.can.keep && !props.month.closed;
    const describe = (ids: string[], from: (StatementLine | BookLine)[]) =>
        from
            .filter((x) => ids.includes(x.id))
            .map((x) => `${formatDate(x.date)} ${'number' in x ? x.number : ''} ${signed(x.amount_cents)}`)
            .join(', ');

    return (
        <section className="space-y-3">
            <SectionLabel>Matching</SectionLabel>
            {errors.form && <Notice>{errors.form}</Notice>}

            {keep && props.suggestions.length > 0 && (
                <div className={`${panel} space-y-2 p-4 text-sm`}>
                    <h3 className="font-medium">Suggested</h3>
                    {props.suggestions.map((s) => (
                        <div
                            key={s.statement_line_ids.join() + s.journal_line_ids.join()}
                            className="flex flex-wrap items-center justify-between gap-2 border-t pt-2 first:border-t-0 first:pt-0"
                        >
                            <span>
                                <span className="font-medium">{s.why}</span> ({signed(s.amount_cents)}): statement{' '}
                                {describe(s.statement_line_ids, props.unmatched_statement)} ↔ books{' '}
                                {describe(s.journal_line_ids, props.unmatched_books)}
                            </span>
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => post(route('admin.accounts.bank.matches.store', props.account.id), s)}
                            >
                                Match
                            </Button>
                        </div>
                    ))}
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <div className="space-y-2">
                    <h3 className="text-sm font-medium">On the statement, not in the books</h3>
                    <div className="admin-panel overflow-x-auto rounded-xl border">
                        {props.unmatched_statement.length === 0 ? (
                            <p className="text-muted-foreground p-4 text-sm">Nothing.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <tbody>
                                    {props.unmatched_statement.map((s) => (
                                        <tr key={s.id} className="border-t align-top first:border-t-0">
                                            {keep && (
                                                <td className="py-2 pl-3">
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Choose ${s.description}`}
                                                        checked={statement.includes(s.id)}
                                                        onChange={() => toggle(statement, setStatement, s.id)}
                                                    />
                                                </td>
                                            )}
                                            <td className="px-3 py-2">
                                                {s.description}
                                                <span className="text-muted-foreground block text-xs">
                                                    {formatDate(s.date)}
                                                    {s.reference && ` · ${s.reference}`}
                                                </span>
                                                {keep && (
                                                    <span className="mt-1 flex flex-wrap gap-1">
                                                        {s.amount_cents < 0 ? (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 px-2 text-xs"
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    post(route('admin.accounts.bank.lines.entry', s.id), { as: 'charges' })
                                                                }
                                                            >
                                                                Bank charges
                                                            </Button>
                                                        ) : (
                                                            <>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 px-2 text-xs"
                                                                    disabled={busy}
                                                                    onClick={() =>
                                                                        post(route('admin.accounts.bank.lines.entry', s.id), { as: 'interest' })
                                                                    }
                                                                >
                                                                    Interest
                                                                </Button>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 px-2 text-xs"
                                                                    disabled={busy}
                                                                    onClick={() =>
                                                                        post(route('admin.accounts.bank.lines.entry', s.id), { as: 'to_identify' })
                                                                    }
                                                                >
                                                                    Deposit to identify
                                                                </Button>
                                                            </>
                                                        )}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{signed(s.amount_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
                <div className="space-y-2">
                    <h3 className="text-sm font-medium">In the books, not on the statement</h3>
                    <div className="admin-panel overflow-x-auto rounded-xl border">
                        {props.unmatched_books.length === 0 ? (
                            <p className="text-muted-foreground p-4 text-sm">Nothing.</p>
                        ) : (
                            <table className="w-full text-sm">
                                <tbody>
                                    {props.unmatched_books.map((b) => (
                                        <tr key={b.id} className="border-t align-top first:border-t-0">
                                            {keep && (
                                                <td className="py-2 pl-3">
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Choose ${b.number}`}
                                                        checked={books.includes(b.id)}
                                                        onChange={() => toggle(books, setBooks, b.id)}
                                                    />
                                                </td>
                                            )}
                                            <td className="px-3 py-2">
                                                <Link href={route('admin.accounts.entries.show', b.entry_id)} className="underline">
                                                    {b.number}
                                                </Link>{' '}
                                                {b.description}
                                                <span className="text-muted-foreground block text-xs">
                                                    {formatDate(b.date)}
                                                    {b.reference && ` · ${b.reference}`}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{signed(b.amount_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>
            </div>

            {keep && (statement.length > 0 || books.length > 0) && (
                <div className={`${panel} sticky bottom-2 flex flex-wrap items-center gap-3 p-3 text-sm shadow-lg`}>
                    <span>
                        Statement {signed(statementTotal)} · Books {signed(booksTotal)}
                        {statement.length > 0 && books.length > 0 && statementTotal !== booksTotal && (
                            <span className="text-amber-700 dark:text-amber-400"> · differ by {signed(statementTotal - booksTotal)}</span>
                        )}
                    </span>
                    <Button
                        size="sm"
                        disabled={busy || statement.length === 0 || books.length === 0 || statementTotal !== booksTotal}
                        onClick={() =>
                            post(route('admin.accounts.bank.matches.store', props.account.id), {
                                statement_line_ids: statement,
                                journal_line_ids: books,
                            })
                        }
                    >
                        Match
                    </Button>
                    {books.length === 0 && statement.length > 0 && (
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={() => post(route('admin.accounts.bank.in-opening', props.account.id), { statement_line_ids: statement })}
                        >
                            Already in the opening balance
                        </Button>
                    )}
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            setStatement([]);
                            setBooks([]);
                        }}
                    >
                        Clear
                    </Button>
                </div>
            )}

            {props.matches.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-medium">Matched in {props.month.label}</h3>
                    <div className="admin-panel overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <tbody>
                                {props.matches.map((m) => (
                                    <tr key={m.id} className="border-t align-top first:border-t-0">
                                        <td className="px-3 py-2">
                                            {m.statement.map((s) => (
                                                <span key={s.id} className="block">
                                                    {formatDate(s.date)} {s.description} {signed(s.amount_cents)}
                                                </span>
                                            ))}
                                        </td>
                                        <td className="px-3 py-2">
                                            {m.books.map((b) => (
                                                <span key={b.id} className="block">
                                                    {b.number} {b.description} {signed(b.amount_cents)}
                                                </span>
                                            ))}
                                        </td>
                                        <td className="text-muted-foreground px-3 py-2 text-xs">{kindLabel[m.kind] ?? m.kind}</td>
                                        <td className="px-3 py-2 text-right">
                                            {keep && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        router.delete(route('admin.accounts.bank.matches.destroy', m.id), { preserveScroll: true })
                                                    }
                                                >
                                                    Undo
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </section>
    );
}

/** A bank account against the bank's statement: upload it, match it to the books, and reconcile the month. */
export default function Bank(props: Props) {
    const { account, month, months, banks, statements, reconciliation, unmatched_statement, unmatched_books } = props;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Accounts', href: '/admin/accounts' },
        { title: `${account.name}: statement`, href: route('admin.accounts.bank.show', { account: account.id, month: month.value }) },
    ];
    const go = (accountId: string, m: string) => router.get(route('admin.accounts.bank.show', { account: accountId, month: m }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${account.name} · ${month.label}`} />
            <div className="space-y-8 p-4">
                <PageHeader title={`${account.name}: the statement`} description={`${month.label}${month.closed ? ' · closed' : ''}`}>
                    {banks.length > 1 && (
                        <select
                            aria-label="Bank account"
                            className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                            value={account.id}
                            onChange={(e) => go(e.target.value, month.value)}
                        >
                            {banks.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                    )}
                    <select
                        aria-label="Month"
                        className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                        value={month.value}
                        onChange={(e) => go(account.id, e.target.value)}
                    >
                        {months.map((m) => (
                            <option key={m.value} value={m.value}>
                                {m.label}
                            </option>
                        ))}
                    </select>
                </PageHeader>
                <FlashMessage />

                <Tiles>
                    <MoneyTile label="In the books" cents={reconciliation.book_balance_cents} detail={`At ${formatDate(reconciliation.month_end)}`} />
                    {reconciliation.statement_balance_cents === null ? (
                        <StatTile
                            label="On the statement"
                            value={<span className="text-muted-foreground text-lg sm:text-2xl">Not yet</span>}
                            detail="Enter it below"
                        />
                    ) : (
                        <MoneyTile label="On the statement" cents={reconciliation.statement_balance_cents} detail="As entered for this month" />
                    )}
                    {reconciliation.difference_cents === null ? (
                        <StatTile
                            label="Difference"
                            value={<span className="text-muted-foreground text-lg sm:text-2xl">—</span>}
                            detail="Once the statement balance is in"
                        />
                    ) : reconciliation.difference_cents === 0 ? (
                        <StatTile
                            label="Difference"
                            value={<span className="text-lg sm:text-2xl">Nil</span>}
                            detail="The books agree with the bank"
                        />
                    ) : (
                        <MoneyTile
                            label="Difference"
                            cents={reconciliation.difference_cents}
                            tone="attention"
                            detail="Match or enter the lines below"
                        />
                    )}
                    <StatTile
                        label="Statement lines to match"
                        value={<span className="text-lg sm:text-2xl">{unmatched_statement.length}</span>}
                        tone={unmatched_statement.length > 0 ? 'attention' : 'default'}
                        detail={`${unmatched_books.length} in the books not on the statement`}
                    />
                </Tiles>

                {props.can.keep && <Upload_ accountId={account.id} />}
                {statements.length > 0 && (
                    <p className="text-muted-foreground text-xs">
                        Latest statement: {statements[0].file_name}
                        {statements[0].first_on &&
                            statements[0].last_on &&
                            `, ${formatDate(statements[0].first_on)} to ${formatDate(statements[0].last_on)}`}
                        {statements[0].uploaded_by && `, read in by ${statements[0].uploaded_by}`}.
                    </p>
                )}

                <Reconciliation props={props} />
                <Matching props={props} />
            </div>
        </AppLayout>
    );
}
