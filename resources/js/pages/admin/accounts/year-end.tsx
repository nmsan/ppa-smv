import { ChoiceSelect, Field, FormDialog, PurposeSelect, type Choice } from '@/components/accounts/forms';
import { CheckList, Empty, Notice, PageHeader, panel, Status } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import { focusFirstError } from '@/components/domain/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Adjustment = {
    id: string;
    number: string;
    type: 'bill_owed' | 'owed_to_us';
    description: string;
    counterparty: string | null;
    account: string;
    fund: string | null;
    amount_cents: number;
    taken_out: string | null;
    withdrawn: boolean;
};

interface Props {
    year: { value: number; label: string; title: string; ends_on: string };
    years: { value: number; label: string }[];
    can: { keep: boolean; close: boolean; sign_off: boolean };
    checklist: { label: string; done: boolean }[];
    status: { closed_at: string | null; closed_by: string | null; signed_off_at: string | null; signed_off_by: string | null };
    results: { fund: string; cents: number }[];
    adjustments: Adjustment[];
    expense_accounts: Choice[];
    income_accounts: Choice[];
    funds: (Choice & { kind: string })[];
    events: (Choice & { date: string })[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Year end', href: '/admin/accounts/year-end' },
];

function AddAdjustment({ props, onClose }: { props: Props; onClose: () => void }) {
    const [purpose, setPurpose] = useState('');
    const form = useForm({ type: 'bill_owed', account_id: '', amount: '', description: '', counterparty: '', fund_id: '', event_id: '' });
    const bill = form.data.type === 'bill_owed';
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.year-end.adjustments.store', props.year.value), {
            preserveScroll: true,
            onSuccess: onClose,
            onError: focusFirstError,
        });
    };

    return (
        <FormDialog
            title="Add a year-end adjustment"
            description={`Entered on ${formatDate(props.year.ends_on)} and taken out on the first day of the next year when the year is closed, so the payment or receipt that follows is not counted twice.`}
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Add the adjustment"
        >
            <fieldset className="grid gap-2 text-sm">
                <legend className="mb-1 font-medium">What is it?</legend>
                {[
                    ['bill_owed', 'A bill for the year, still unpaid'],
                    ['owed_to_us', 'Money owed to us for the year, not yet received'],
                ].map(([value, label]) => (
                    <label key={value} className="flex items-center gap-2">
                        <input
                            type="radio"
                            name="type"
                            value={value}
                            checked={form.data.type === value}
                            onChange={() => form.setData((d) => ({ ...d, type: value, account_id: '' }))}
                        />
                        {label}
                    </label>
                ))}
                <InputError message={form.errors.type} />
            </fieldset>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="description" label="What for" error={form.errors.description}>
                    <Input
                        id="description"
                        placeholder={bill ? 'e.g. sound hire for the December dinner' : 'e.g. bank interest for December'}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </Field>
                <Field id="counterparty" label={bill ? 'Owed to (optional)' : 'Owed by (optional)'} error={form.errors.counterparty}>
                    <Input id="counterparty" value={form.data.counterparty} onChange={(e) => form.setData('counterparty', e.target.value)} />
                </Field>
                <Field id="account_id" label={bill ? 'Spending on' : 'Income from'} error={form.errors.account_id}>
                    <ChoiceSelect
                        id="account_id"
                        value={form.data.account_id}
                        onChange={(v) => form.setData('account_id', v)}
                        choices={bill ? props.expense_accounts : props.income_accounts}
                    />
                </Field>
                <Field id="amount" label="Amount (LKR)" error={form.errors.amount}>
                    <Input id="amount" inputMode="decimal" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                </Field>
            </div>
            <PurposeSelect
                value={purpose}
                funds={props.funds}
                events={props.events}
                error={form.errors.fund_id ?? form.errors.event_id}
                onChange={(fundId, eventId, value) => {
                    setPurpose(value);
                    form.setData((d) => ({ ...d, fund_id: fundId, event_id: eventId }));
                }}
            />
        </FormDialog>
    );
}

function Withdraw({ adjustment, onClose }: { adjustment: Adjustment; onClose: () => void }) {
    const form = useForm({ reason: '' });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Withdraw ${adjustment.number}`}
            description="It is cancelled on the same last day of the year, so the year's accounts never count it."
            confirmLabel="Withdraw"
            tone="danger"
            processing={form.processing}
            onConfirm={() =>
                form.post(route('admin.accounts.year-end.adjustments.withdraw', adjustment.id), { preserveScroll: true, onSuccess: onClose })
            }
        >
            <div className="grid gap-2">
                <Label htmlFor="reason">Why</Label>
                <Input
                    id="reason"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    placeholder="e.g. the bill was paid in December"
                />
                <InputError message={form.errors.reason} />
            </div>
        </ConfirmDialog>
    );
}

/** The year end: adjustments for bills unpaid and money owed, closing the year once every month is closed, and the reviewer's sign-off. */
export default function YearEnd(props: Props) {
    const { year, years, can, checklist, status, results, adjustments } = props;
    const [adding, setAdding] = useState(false);
    const [withdrawing, setWithdrawing] = useState<Adjustment | null>(null);
    const [closing, setClosing] = useState(false);
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const ready = checklist.every((c) => c.done);
    const act = (url: string, onDone?: () => void) =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onDone });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Year end" />
            <div className="space-y-6 p-4">
                <PageHeader
                    title={`Year end: ${year.label}`}
                    description={`${year.title}. Add what belongs to the year but has not moved yet, then close the year once every month is closed.`}
                >
                    {years.length > 1 && (
                        <select
                            aria-label="Financial year"
                            className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                            value={year.value}
                            onChange={(e) => router.get(route('admin.accounts.year-end.index'), { year: e.target.value })}
                        >
                            {years.map((y) => (
                                <option key={y.value} value={y.value}>
                                    {y.label}
                                </option>
                            ))}
                        </select>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={route('admin.accounts.reports.show', { report: 'income-and-expenditure', year: year.value })}>
                            The year's reports
                        </Link>
                    </Button>
                </PageHeader>
                <FlashMessage />
                {errors.form && <Notice>{errors.form}</Notice>}

                <section className={`${panel} space-y-4 p-5`}>
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="font-semibold">Closing the year</h2>
                        {status.signed_off_at ? (
                            <Status tone="done">Closed and signed off</Status>
                        ) : status.closed_at ? (
                            <Status tone="waiting">Closed, waiting for sign-off</Status>
                        ) : (
                            <Status tone="neutral">Open</Status>
                        )}
                    </div>
                    {status.closed_at ? (
                        <p className="text-sm">
                            Closed {formatDate(status.closed_at)} by {status.closed_by}.{' '}
                            {status.signed_off_at
                                ? `Signed off ${formatDate(status.signed_off_at)} by ${status.signed_off_by}.`
                                : 'Waiting for the finance reviewer to sign it off.'}
                        </p>
                    ) : (
                        <CheckList checks={checklist} />
                    )}
                    <div className="flex flex-wrap gap-2">
                        {can.close && (
                            <Button disabled={!ready || busy} onClick={() => setClosing(true)}>
                                Close the year
                            </Button>
                        )}
                        {can.sign_off && (
                            <Button disabled={busy} onClick={() => act(route('admin.accounts.year-end.sign-off', year.value))}>
                                Sign off the year
                            </Button>
                        )}
                    </div>
                </section>

                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <SectionLabel>Year-end adjustments</SectionLabel>
                        {can.keep && (
                            <Button size="sm" onClick={() => setAdding(true)}>
                                <Plus className="size-4" /> Add an adjustment
                            </Button>
                        )}
                    </div>
                    {adjustments.length === 0 ? (
                        <Empty>No unpaid bills or money owed to us added for this year.</Empty>
                    ) : (
                        <div className={`${panel} overflow-x-auto`}>
                            <table className="w-full text-sm">
                                <tbody>
                                    {adjustments.map((a) => (
                                        <tr key={a.id} className="border-t align-top first:border-t-0">
                                            <td className="px-3 py-2">
                                                <span className={a.withdrawn ? 'line-through' : undefined}>{a.description}</span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {a.type === 'bill_owed' ? 'Unpaid bill' : 'Owed to us'} · {a.account}
                                                    {a.counterparty && ` · ${a.counterparty}`}
                                                    {a.fund && ` · ${a.fund}`}
                                                    {a.withdrawn ? ' · withdrawn' : a.taken_out ? ` · taken out by ${a.taken_out}` : ''}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{lkr(a.amount_cents, true)}</td>
                                            <td className="px-3 py-2 text-right text-xs whitespace-nowrap">
                                                <Link href={route('admin.accounts.entries.show', a.id)} className="underline">
                                                    {a.number}
                                                </Link>
                                                {can.keep && !a.taken_out && !a.withdrawn && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        className="text-destructive hover:text-destructive ml-2"
                                                        onClick={() => setWithdrawing(a)}
                                                    >
                                                        Withdraw
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {results.length > 0 && (
                    <section className="space-y-3">
                        <SectionLabel>{status.closed_at ? "Each fund's result, as closed" : "Each fund's result so far"}</SectionLabel>
                        <div className={`${panel} max-w-xl`}>
                            <table className="w-full text-sm">
                                <tbody>
                                    {results.map((r) => (
                                        <tr key={r.fund} className="border-t first:border-t-0">
                                            <td className="px-4 py-2.5">{r.fund}</td>
                                            <td className="text-muted-foreground px-4 py-2.5 text-xs">{r.cents < 0 ? 'Deficit' : 'Surplus'}</td>
                                            <td
                                                className={`px-4 py-2.5 text-right whitespace-nowrap tabular-nums ${r.cents < 0 ? 'text-amber-700 dark:text-amber-400' : ''}`}
                                            >
                                                {lkr(Math.abs(r.cents), true)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>

            {adding && <AddAdjustment props={props} onClose={() => setAdding(false)} />}
            {withdrawing && <Withdraw adjustment={withdrawing} onClose={() => setWithdrawing(null)} />}
            {closing && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setClosing(false)}
                    title={`Close the ${year.label} financial year`}
                    description="Its months stay closed for good, each fund's result is kept, and the year-end adjustments are taken out on the first day of the next year. The finance reviewer then signs it off."
                    confirmLabel="Close the year"
                    processing={busy}
                    onConfirm={() => act(route('admin.accounts.year-end.close', year.value), () => setClosing(false))}
                />
            )}
        </AppLayout>
    );
}
