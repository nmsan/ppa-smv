import { MoneyAccountPicker } from '@/components/accounts/books-pickers';
import EventWorkspace from '@/components/admin/events/event-workspace';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BooksChoices } from '@/types/accounts';
import { type EventCan, type EventDetails, shortDate } from '@/types/events';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { BookOpenCheck, Camera, CheckCircle2, FileText, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

type Kind = 'income' | 'expense';

interface StatementRow {
    category: string;
    label: string;
    budget_cents: number;
    actual_cents: number;
    unverified_cents: number;
}

interface StatementSide {
    rows: StatementRow[];
    budget_cents: number;
    actual_cents: number;
    unverified_cents: number;
}

interface BudgetLine {
    id: string;
    kind: Kind;
    category: string;
    category_label: string;
    description: string | null;
    estimated_cents: number;
}

interface Expense {
    id: string;
    category: string;
    category_label: string;
    payee: string;
    description: string | null;
    amount_cents: number;
    spent_on: string;
    has_receipt: boolean;
    entered_by: string | null;
    verified: boolean;
    verified_by: string | null;
    voided: boolean;
    void_reason: string | null;
    can_void: boolean;
}

interface Props {
    event: EventDetails;
    can: EventCan;
    statement: {
        income: StatementSide;
        expenses: StatementSide;
        result: { budget_cents: number; actual_cents: number };
        outstanding_cents: number;
    };
    budget: BudgetLine[];
    expenses: Expense[];
    categories: Record<Kind, { value: string; label: string }[]>;
    books: BooksChoices | null;
}

/** "LKR 40,000" with a sign for differences: "+LKR 40,000", "−LKR 40,000". */
function signed(cents: number) {
    if (cents === 0) return lkr(0);
    return `${cents > 0 ? '+' : '−'}${lkr(Math.abs(cents))}`;
}

/** Today on the user's device, as YYYY-MM-DD (toISOString would give the UTC date, a day behind in the Sri Lankan morning). */
function localToday() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const rupeesFromCents = (cents: number) => (cents / 100).toLocaleString('en-LK');

/** One figure of the statement card: budget → actual, and what the difference means, in words. */
function Figure({ label, budget, actual, kind }: { label: string; budget: number; actual: number; kind: 'income' | 'expense' | 'result' }) {
    const diff = actual - budget;
    // More income or a bigger result is good; more spending is not.
    const good = kind === 'expense' ? diff <= 0 : diff >= 0;
    const words =
        budget === 0
            ? 'No budget set'
            : diff === 0
              ? 'On budget'
              : kind === 'expense'
                ? `${lkr(Math.abs(diff))} ${diff > 0 ? 'over' : 'under'} budget`
                : `${lkr(Math.abs(diff))} ${diff > 0 ? 'above' : 'short of'} budget`;

    return (
        <div className="flex min-w-0 flex-1 basis-56 flex-col gap-1 p-5">
            <span className="text-muted-foreground text-sm font-semibold">{label}</span>
            <span
                className={cn(
                    'text-3xl font-extrabold tracking-tight tabular-nums',
                    kind === 'result' && (actual >= 0 ? 'text-green-800 dark:text-green-400' : 'text-red-700 dark:text-red-400'),
                )}
            >
                {kind === 'result' ? signed(actual) : lkr(actual)}
            </span>
            <span className="text-muted-foreground text-sm tabular-nums">Budget {kind === 'result' ? signed(budget) : lkr(budget)}</span>
            <span
                className={cn(
                    'text-sm font-semibold',
                    budget === 0 ? 'text-muted-foreground' : good ? 'text-green-800 dark:text-green-400' : 'text-red-700 dark:text-red-400',
                )}
            >
                {kind === 'result' && budget === 0 ? (actual >= 0 ? 'Surplus so far' : 'Deficit so far') : words}
            </span>
        </div>
    );
}

function SideTable({ title, side, kind, note }: { title: string; side: StatementSide; kind: Kind; note?: string }) {
    return (
        <section className="admin-panel min-w-0 flex-1 basis-80 rounded-xl border">
            <h2 className="px-5 pt-5 pb-3 font-bold">{title}</h2>
            {side.rows.length === 0 ? (
                <p className="text-muted-foreground border-t px-5 py-4 text-sm">Nothing yet.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm tabular-nums">
                        <thead>
                            <tr className="text-muted-foreground border-t text-xs tracking-wide uppercase">
                                <th className="px-5 py-2 text-left font-semibold">Category</th>
                                <th className="px-2 py-2 text-right font-semibold">Budget</th>
                                <th className="px-2 py-2 text-right font-semibold">Actual</th>
                                <th className="px-5 py-2 text-right font-semibold">Difference</th>
                            </tr>
                        </thead>
                        <tbody>
                            {side.rows.map((r) => {
                                const diff = r.actual_cents - r.budget_cents;
                                const bad = kind === 'expense' ? diff > 0 : diff < 0;
                                return (
                                    <tr key={r.category} className="border-t">
                                        <td className="px-5 py-2.5 font-medium">
                                            {r.label}
                                            {r.unverified_cents > 0 && (
                                                <span className="block text-xs font-normal text-amber-800 dark:text-amber-300">
                                                    {lkr(r.unverified_cents)} not verified yet
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-2 py-2.5 text-right">{r.budget_cents === 0 ? '–' : lkr(r.budget_cents)}</td>
                                        <td className="px-2 py-2.5 text-right">{lkr(r.actual_cents)}</td>
                                        <td className={cn('px-5 py-2.5 text-right', r.budget_cents > 0 && bad && 'text-red-700 dark:text-red-400')}>
                                            {r.budget_cents === 0 ? '–' : signed(diff)}
                                        </td>
                                    </tr>
                                );
                            })}
                            <tr className="border-t font-bold">
                                <td className="px-5 py-2.5">Total</td>
                                <td className="px-2 py-2.5 text-right">{lkr(side.budget_cents)}</td>
                                <td className="px-2 py-2.5 text-right">{lkr(side.actual_cents)}</td>
                                <td className="px-5 py-2.5 text-right">{signed(side.actual_cents - side.budget_cents)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            )}
            {note && <p className="text-muted-foreground border-t px-5 py-3 text-xs">{note}</p>}
        </section>
    );
}

/**
 * Add expense, made for a phone: amount first, category as chips, who was
 * paid, the date, and a photo of the receipt (the camera opens directly).
 */
function AddExpense({
    eventId,
    categories,
    open,
    onOpenChange,
    books,
}: {
    eventId: string;
    categories: Props['categories']['expense'];
    open: boolean;
    onOpenChange: (o: boolean) => void;
    /** Only for the treasurer, whose expenses are verified, and so entered in the books, as they are saved. */
    books: BooksChoices | null;
}) {
    const today = localToday();
    const form = useForm<{
        amount: string;
        category: string;
        payee: string;
        spent_on: string;
        description: string;
        receipt: File | null;
        paid_from_account_id: string;
    }>({
        amount: '',
        category: '',
        payee: '',
        spent_on: today,
        description: '',
        receipt: null,
        paid_from_account_id: '',
    });

    return (
        <Sheet open={open} onOpenChange={(o) => !form.processing && onOpenChange(o)}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Add expense</SheetTitle>
                    <SheetDescription>The treasurer checks each expense against its receipt.</SheetDescription>
                </SheetHeader>
                <form
                    className="grid gap-5 px-4 pb-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('admin.events.expenses.store', eventId), {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                onOpenChange(false);
                            },
                        });
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="expense-amount">Amount (LKR)</Label>
                        <Input
                            id="expense-amount"
                            inputMode="decimal"
                            autoFocus
                            className="h-12 text-lg font-semibold"
                            placeholder="45,000"
                            value={form.data.amount}
                            onChange={(e) => form.setData('amount', e.target.value)}
                        />
                        <InputError message={form.errors.amount} />
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm leading-none font-medium">What it was for</legend>
                        <div className="flex flex-wrap gap-2">
                            {categories.map((c) => (
                                <button
                                    key={c.value}
                                    type="button"
                                    aria-pressed={form.data.category === c.value}
                                    onClick={() => form.setData('category', c.value)}
                                    className={cn(
                                        'min-h-10 rounded-full border px-3 text-sm font-medium transition-colors',
                                        form.data.category === c.value ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted',
                                    )}
                                >
                                    {c.label}
                                </button>
                            ))}
                        </div>
                        <InputError message={form.errors.category} />
                    </fieldset>
                    <div className="grid gap-2">
                        <Label htmlFor="expense-payee">Paid to</Label>
                        <Input id="expense-payee" className="h-11" value={form.data.payee} onChange={(e) => form.setData('payee', e.target.value)} />
                        <InputError message={form.errors.payee} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="expense-date">Date paid</Label>
                        <Input
                            id="expense-date"
                            type="date"
                            className="h-11"
                            max={today}
                            value={form.data.spent_on}
                            onChange={(e) => form.setData('spent_on', e.target.value)}
                        />
                        <InputError message={form.errors.spent_on} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="expense-description">Note (optional)</Label>
                        <Input
                            id="expense-description"
                            placeholder="Deposit for the dinner"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                        <InputError message={form.errors.description} />
                    </div>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">Receipt</span>
                        <label className="hover:bg-muted/50 flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border border-dashed px-4 text-sm">
                            <Camera className="text-muted-foreground size-5" aria-hidden />
                            <span className="min-w-0 flex-1 truncate">
                                {form.data.receipt ? form.data.receipt.name : 'Take a photo or choose a file'}
                            </span>
                            <input
                                type="file"
                                accept="image/*,application/pdf"
                                capture="environment"
                                className="sr-only"
                                onChange={(e) => form.setData('receipt', e.target.files?.[0] ?? null)}
                            />
                        </label>
                        <InputError message={form.errors.receipt} />
                    </div>
                    <MoneyAccountPicker
                        books={books}
                        method="bank_transfer"
                        id="paid_from_account_id"
                        label="Paid from"
                        value={form.data.paid_from_account_id}
                        onChange={(v) => form.setData('paid_from_account_id', v)}
                        error={form.errors.paid_from_account_id}
                    />
                    <Button type="submit" className="min-h-12" disabled={form.processing}>
                        Save expense
                    </Button>
                </form>
            </SheetContent>
        </Sheet>
    );
}

/** Verifying enters the expense in the books once they are open, so the treasurer says what paid it. */
function VerifyExpense({ eventId, expense, books, onClose }: { eventId: string; expense: Expense; books: BooksChoices; onClose: () => void }) {
    const form = useForm({ paid_from_account_id: '' });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Verify ${lkr(expense.amount_cents)} to ${expense.payee}`}
            description="Check it against the receipt. Verifying enters it in the books as paid from the account below."
            confirmLabel="Verify"
            processing={form.processing}
            onConfirm={() => form.post(route('admin.events.expenses.verify', [eventId, expense.id]), { preserveScroll: true, onSuccess: onClose })}
        >
            <MoneyAccountPicker
                books={books}
                method="bank_transfer"
                id="verify-paid-from"
                label="Paid from"
                value={form.data.paid_from_account_id}
                onChange={(v) => form.setData('paid_from_account_id', v)}
                error={(form.errors as Record<string, string>).paid_from_account_id ?? (form.errors as Record<string, string>).form}
            />
        </ConfirmDialog>
    );
}

function BudgetEditor({
    eventId,
    budget,
    categories,
    canPlan,
}: {
    eventId: string;
    budget: BudgetLine[];
    categories: Props['categories'];
    canPlan: boolean;
}) {
    const blank = { kind: 'expense' as Kind, category: '', amount: '', description: '' };
    const form = useForm(blank);
    const [editing, setEditing] = useState<string | null>(null);
    const [removing, setRemoving] = useState<BudgetLine | null>(null);

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                form.setData(blank);
                setEditing(null);
            },
        };
        if (editing) form.put(route('admin.events.budget.update', [eventId, editing]), options);
        else form.post(route('admin.events.budget.store', eventId), options);
    };

    return (
        <section className="admin-panel rounded-xl border">
            <div className="px-5 pt-5 pb-3">
                <h2 className="font-bold">Budget</h2>
                <p className="text-muted-foreground text-sm">What the event expects to bring in and to spend.</p>
            </div>
            {budget.length > 0 && (
                <ul className="divide-y border-t text-sm">
                    {budget.map((l) => (
                        <li key={l.id} className="flex items-center gap-3 px-5 py-2.5">
                            <span
                                className={cn(
                                    'w-16 shrink-0 text-xs font-semibold uppercase',
                                    l.kind === 'income' ? 'text-green-800 dark:text-green-400' : 'text-muted-foreground',
                                )}
                            >
                                {l.kind === 'income' ? 'Income' : 'Spend'}
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="font-medium">{l.category_label}</span>
                                {l.description && <span className="text-muted-foreground"> · {l.description}</span>}
                            </span>
                            <span className="font-semibold tabular-nums">{lkr(l.estimated_cents)}</span>
                            {canPlan && (
                                <span className="flex shrink-0">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Change ${l.category_label}`}
                                        onClick={() => {
                                            setEditing(l.id);
                                            form.setData({
                                                kind: l.kind,
                                                category: l.category,
                                                amount: rupeesFromCents(l.estimated_cents),
                                                description: l.description ?? '',
                                            });
                                        }}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" aria-label={`Remove ${l.category_label}`} onClick={() => setRemoving(l)}>
                                        <Trash2 className="size-4" />
                                    </Button>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {canPlan && (
                <form
                    className="flex flex-wrap items-start gap-2 border-t px-5 py-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <select
                        aria-label="Income or spending"
                        className="border-input h-10 rounded-md border bg-transparent px-2 text-sm"
                        value={form.data.kind}
                        onChange={(e) => form.setData({ ...form.data, kind: e.target.value as Kind, category: '' })}
                    >
                        <option value="expense">Spending</option>
                        <option value="income">Income</option>
                    </select>
                    <div className="grid min-w-40 flex-1 gap-1">
                        <select
                            aria-label="Category"
                            className="border-input h-10 rounded-md border bg-transparent px-2 text-sm"
                            value={form.data.category}
                            onChange={(e) => form.setData('category', e.target.value)}
                        >
                            <option value="">Category…</option>
                            {categories[form.data.kind].map((c) => (
                                <option key={c.value} value={c.value}>
                                    {c.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.category} />
                    </div>
                    <div className="grid min-w-40 flex-1 gap-1">
                        <Input
                            aria-label="Note"
                            placeholder="Note (optional)"
                            className="h-10"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                    </div>
                    <div className="grid w-36 gap-1">
                        <Input
                            aria-label="Amount expected"
                            inputMode="decimal"
                            placeholder="Amount"
                            className="h-10"
                            value={form.data.amount}
                            onChange={(e) => form.setData('amount', e.target.value)}
                        />
                        <InputError message={form.errors.amount} />
                    </div>
                    <Button type="submit" variant="outline" className="h-10" disabled={form.processing}>
                        {editing ? (
                            'Save'
                        ) : (
                            <>
                                <Plus className="size-4" /> Add
                            </>
                        )}
                    </Button>
                    {editing && (
                        <Button
                            type="button"
                            variant="ghost"
                            className="h-10"
                            onClick={() => {
                                setEditing(null);
                                form.setData(blank);
                            }}
                        >
                            Cancel
                        </Button>
                    )}
                </form>
            )}
            {removing && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setRemoving(null)}
                    title={`Take ${removing.category_label} out of the budget?`}
                    confirmLabel="Remove"
                    tone="danger"
                    onConfirm={() =>
                        router.delete(route('admin.events.budget.destroy', [eventId, removing.id]), {
                            preserveScroll: true,
                            onFinish: () => setRemoving(null),
                        })
                    }
                />
            )}
        </section>
    );
}

function VoidExpense({ eventId, expense, onClose }: { eventId: string; expense: Expense; onClose: () => void }) {
    const form = useForm({ reason: '' });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Void ${lkr(expense.amount_cents)} to ${expense.payee}?`}
            description="It stops counting but stays on the list with your reason. If the amount was wrong, enter it again afterwards."
            confirmLabel="Void expense"
            tone="danger"
            processing={form.processing}
            onConfirm={() => form.post(route('admin.events.expenses.void', [eventId, expense.id]), { preserveScroll: true, onSuccess: onClose })}
        >
            <div className="grid gap-2">
                <Label htmlFor="void-reason">Reason</Label>
                <Input
                    id="void-reason"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    placeholder="Entered twice"
                />
                <InputError message={form.errors.reason} />
            </div>
        </ConfirmDialog>
    );
}

export default function EventMoney({ event, can, statement, budget, expenses, categories, books }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [adding, setAdding] = useState(false);
    const [voiding, setVoiding] = useState<Expense | null>(null);
    const [verifying, setVerifying] = useState<Expense | null>(null);
    const today = localToday();
    const waiting = expenses.filter((e) => !e.verified && !e.voided);

    return (
        <EventWorkspace
            event={event}
            can={can}
            tab="money"
            hideFormError={adding || Boolean(errors.reason)}
            action={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={route('admin.accounts.events.show', event.id)}>
                            <BookOpenCheck className="size-4" /> The books
                        </Link>
                    </Button>
                    <Button onClick={() => setAdding(true)}>
                        <Plus className="size-4" /> Add expense
                    </Button>
                </div>
            }
        >
            <section aria-label="Statement" className="admin-panel flex flex-wrap divide-x-0 rounded-xl border sm:divide-x">
                <Figure label="Income" budget={statement.income.budget_cents} actual={statement.income.actual_cents} kind="income" />
                <Figure label="Expenses" budget={statement.expenses.budget_cents} actual={statement.expenses.actual_cents} kind="expense" />
                <Figure label="Result" budget={statement.result.budget_cents} actual={statement.result.actual_cents} kind="result" />
            </section>
            {(statement.outstanding_cents > 0 || statement.expenses.unverified_cents > 0) && (
                <p className="text-muted-foreground -mt-3 text-sm">
                    {[
                        statement.outstanding_cents > 0 && `${lkr(statement.outstanding_cents)} still being paid online`,
                        statement.expenses.unverified_cents > 0 && `${lkr(statement.expenses.unverified_cents)} of expenses not verified yet`,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            )}

            <div className="flex flex-wrap items-start gap-6">
                <SideTable
                    title="Income"
                    side={statement.income}
                    kind="income"
                    note="Tickets count from sales still valid. Sponsorships and donations are those recorded on the Sponsors tab."
                />
                <SideTable title="Expenses" side={statement.expenses} kind="expense" />
            </div>

            <section className="admin-panel rounded-xl border">
                <div className="flex flex-wrap items-baseline justify-between gap-2 px-5 pt-5 pb-3">
                    <h2 className="font-bold">
                        Expenses <span className="text-muted-foreground font-normal">· {expenses.filter((e) => !e.voided).length}</span>
                    </h2>
                    {waiting.length > 0 && (
                        <span className="text-sm font-semibold text-amber-800 dark:text-amber-300">{waiting.length} waiting for the treasurer</span>
                    )}
                </div>
                {expenses.length === 0 ? (
                    <p className="text-muted-foreground border-t px-5 py-4 text-sm">No expenses yet. Add each payment with a photo of its receipt.</p>
                ) : (
                    <ul className="divide-y border-t">
                        {expenses.map((x) => (
                            <li key={x.id} className={cn('flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3', x.voided && 'opacity-60')}>
                                <div className="min-w-0 flex-1 basis-56">
                                    <p className={cn('font-semibold', x.voided && 'line-through')}>{x.payee}</p>
                                    <p className="text-muted-foreground text-sm">
                                        {[x.category_label, shortDate(x.spent_on, today), x.description, x.entered_by && `by ${x.entered_by}`]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    {x.voided && <p className="text-sm text-red-700 dark:text-red-400">Voided: {x.void_reason}</p>}
                                </div>
                                <span className={cn('font-bold tabular-nums', x.voided && 'line-through')}>{lkr(x.amount_cents)}</span>
                                <span className="flex shrink-0 items-center gap-2">
                                    {!x.voided &&
                                        (x.verified ? (
                                            <span
                                                className="inline-flex items-center gap-1 text-xs font-semibold text-green-800 dark:text-green-400"
                                                title={x.verified_by ? `Verified by ${x.verified_by}` : undefined}
                                            >
                                                <CheckCircle2 className="size-4" aria-hidden /> Verified
                                            </span>
                                        ) : can.verify_expenses ? (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    books
                                                        ? setVerifying(x)
                                                        : router.post(
                                                              route('admin.events.expenses.verify', [event.id, x.id]),
                                                              {},
                                                              { preserveScroll: true },
                                                          )
                                                }
                                            >
                                                Verify
                                            </Button>
                                        ) : (
                                            <span className="rounded-full border border-dashed border-amber-600 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                                Waiting for treasurer
                                            </span>
                                        ))}
                                    {x.has_receipt && (
                                        <Button variant="ghost" size="sm" asChild>
                                            <a href={route('admin.events.expenses.receipt', [event.id, x.id])} target="_blank" rel="noreferrer">
                                                <FileText className="size-4" /> Receipt
                                            </a>
                                        </Button>
                                    )}
                                    {x.can_void && (
                                        <Button variant="ghost" size="sm" className="text-destructive" onClick={() => setVoiding(x)}>
                                            Void
                                        </Button>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <BudgetEditor eventId={event.id} budget={budget} categories={categories} canPlan={can.plan_budget} />

            <AddExpense
                eventId={event.id}
                categories={categories.expense}
                open={adding}
                onOpenChange={setAdding}
                books={can.verify_expenses ? books : null}
            />
            {verifying && books && <VerifyExpense eventId={event.id} expense={verifying} books={books} onClose={() => setVerifying(null)} />}
            {voiding && <VoidExpense eventId={event.id} expense={voiding} onClose={() => setVoiding(null)} />}
        </EventWorkspace>
    );
}
