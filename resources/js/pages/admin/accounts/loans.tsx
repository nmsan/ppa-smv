import { ChoiceSelect, Field, FormDialog, MovementDialog, PurposeSelect, type Choice } from '@/components/accounts/forms';
import { Empty, MoneyTile, Notice, PageHeader, panel, Tiles } from '@/components/accounts/page';
import StatTile from '@/components/dashboard/stat-tile';
import FlashMessage from '@/components/domain/flash-message';
import { focusFirstError } from '@/components/domain/form-error-summary';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Movement = { entry_id: string; number: string; entered_on: string; what: string; cents: number };
type Loan = {
    id: string;
    lender: string;
    for: string | null;
    received_on: string;
    terms: string | null;
    in_opening_cents: number;
    received_cents: number;
    repaid_cents: number;
    forgiven_cents: number;
    outstanding_cents: number;
    movements: Movement[];
};

interface Props {
    can: { keep: boolean };
    opens_on: string | null;
    loans: Loan[];
    outstanding_cents: number;
    opening_unclaimed_cents: number;
    money_accounts: Choice[];
    funds: (Choice & { kind: string })[];
    events: (Choice & { date: string })[];
    supporters: Choice[];
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Loans', href: '/admin/accounts/loans' },
];
const plain = (cents: number) => (cents / 100).toFixed(2);

function AddLoan({ props, onClose }: { props: Props; onClose: () => void }) {
    const [purpose, setPurpose] = useState('');
    const form = useForm({
        lender: '',
        supporter_id: '',
        fund_id: '',
        event_id: '',
        received_on: props.today,
        amount: '',
        in_opening: false as boolean,
        money_account_id: props.money_accounts[0]?.id ?? '',
        terms: '',
        reference: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.loans.store'), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title="Record a loan"
            description="Money lent to the association. It is owed back, so it is never income."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record the loan"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                {props.supporters.length > 0 && (
                    <Field id="supporter_id" label="Lender, if a supporter" error={form.errors.supporter_id}>
                        <ChoiceSelect
                            id="supporter_id"
                            value={form.data.supporter_id}
                            onChange={(v) => form.setData('supporter_id', v)}
                            choices={props.supporters}
                            empty="Not a supporter"
                        />
                    </Field>
                )}
                <Field id="lender" label={props.supporters.length > 0 ? 'Or their name' : 'Lender'} error={form.errors.lender}>
                    <Input id="lender" value={form.data.lender} onChange={(e) => form.setData('lender', e.target.value)} />
                </Field>
                <Field id="received_on" label="Date lent" error={form.errors.received_on}>
                    <Input
                        id="received_on"
                        type="date"
                        max={props.today}
                        value={form.data.received_on}
                        onChange={(e) => form.setData('received_on', e.target.value)}
                    />
                </Field>
                <Field
                    id="amount"
                    label={form.data.in_opening ? 'Still owed at the opening (LKR)' : 'Amount (LKR)'}
                    error={form.errors.amount ?? form.errors.in_opening}
                >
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
            {props.opening_unclaimed_cents > 0 && (
                <div className="flex items-start gap-2">
                    <Checkbox id="in_opening" checked={form.data.in_opening} onCheckedChange={(c) => form.setData('in_opening', c === true)} />
                    <Label htmlFor="in_opening" className="leading-snug font-normal">
                        Still owed when the books were opened (already in the opening balance; {lkr(props.opening_unclaimed_cents, true)} not yet
                        given to a lender)
                    </Label>
                </div>
            )}
            {!form.data.in_opening && (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field id="money_account_id" label="Received into" error={form.errors.money_account_id}>
                        <ChoiceSelect
                            id="money_account_id"
                            value={form.data.money_account_id}
                            onChange={(v) => form.setData('money_account_id', v)}
                            choices={props.money_accounts}
                        />
                    </Field>
                    <Field id="reference" label="Reference (optional)" error={form.errors.reference}>
                        <Input id="reference" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} />
                    </Field>
                </div>
            )}
            <Field id="terms" label="Terms (optional)" hint="Interest-free unless agreed in writing." error={form.errors.terms}>
                <Input
                    id="terms"
                    placeholder="e.g. repaid from the ticket sales"
                    value={form.data.terms}
                    onChange={(e) => form.setData('terms', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

function Forgive({ loan, today, onClose }: { loan: Loan; today: string; onClose: () => void }) {
    const form = useForm({ entered_on: today, amount: plain(loan.outstanding_cents), note: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.loans.forgive', loan.id), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title={`${loan.lender} does not want it back`}
            description="What is forgiven becomes a donation on that day, to what the loan was for. The finance reviewer signs it off."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Enter as a donation"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="entered_on" label="Date" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="amount" label="Amount forgiven (LKR)" error={form.errors.amount}>
                    <Input id="amount" inputMode="decimal" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                </Field>
            </div>
            <Field id="note" label="Note (optional)" error={form.errors.note}>
                <Input
                    id="note"
                    placeholder="e.g. letter dated 12 March"
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

/** Who lent the association money and what is still owed to each. */
export default function Loans(props: Props) {
    const { can, loans, outstanding_cents, opening_unclaimed_cents, opens_on, money_accounts, today } = props;
    const [adding, setAdding] = useState(false);
    const [repaying, setRepaying] = useState<Loan | null>(null);
    const [forgiving, setForgiving] = useState<Loan | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Loans" />
            <div className="space-y-6 p-4">
                <PageHeader title="Loans" description="Repaying a loan is not an expense, and a loan the lender forgives becomes a donation.">
                    {can.keep && opens_on && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" /> Record a loan
                        </Button>
                    )}
                </PageHeader>
                <FlashMessage />
                <Tiles count={2}>
                    <MoneyTile label="Still owed to lenders" cents={outstanding_cents} />
                    <StatTile
                        label="Loans not yet settled"
                        value={<span className="text-lg sm:text-2xl">{loans.filter((l) => l.outstanding_cents > 0).length}</span>}
                        detail={`${loans.length} in all`}
                    />
                </Tiles>
                {opening_unclaimed_cents > 0 && (
                    <Notice>
                        <span className="font-medium whitespace-nowrap">{lkr(opening_unclaimed_cents, true)}</span> of loans in the opening balance is
                        not yet given to a lender. Record each loan still owed then, ticking “still owed when the books were opened”.
                    </Notice>
                )}
                {loans.length === 0 ? (
                    <Empty>No loans yet.</Empty>
                ) : (
                    <div className="space-y-3">
                        {loans.map((l) => (
                            <div key={l.id} className={`${panel} space-y-2 p-4 text-sm`}>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">{l.lender}</p>
                                        <p className="text-muted-foreground">
                                            Lent {formatDate(l.received_on)}
                                            {l.for && ` for ${l.for}`}
                                            {l.terms && ` · ${l.terms}`}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p className="text-lg font-semibold whitespace-nowrap tabular-nums">{lkr(l.outstanding_cents, true)}</p>
                                        <p className="text-muted-foreground text-xs">{l.outstanding_cents > 0 ? 'still owed' : 'settled'}</p>
                                    </div>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Lent {lkr(l.received_cents, true)}
                                    {l.in_opening_cents > 0 && ` (${lkr(l.in_opening_cents, true)} still owed at the opening)`} · repaid{' '}
                                    {lkr(l.repaid_cents, true)}
                                    {l.forgiven_cents > 0 && ` · forgiven ${lkr(l.forgiven_cents, true)}`}
                                </p>
                                {l.movements.length > 0 && (
                                    <ul className="text-xs">
                                        {l.movements.map((m, i) => (
                                            <li key={i}>
                                                {formatDate(m.entered_on)} · {m.what} {lkr(Math.abs(m.cents), true)} ·{' '}
                                                <Link href={route('admin.accounts.entries.show', m.entry_id)} className="underline">
                                                    {m.number}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                {can.keep && l.outstanding_cents > 0 && (
                                    <div className="flex gap-2">
                                        <Button size="sm" onClick={() => setRepaying(l)}>
                                            Repay
                                        </Button>
                                        <Button size="sm" variant="outline" onClick={() => setForgiving(l)}>
                                            Forgiven
                                        </Button>
                                    </div>
                                )}
                            </div>
                        ))}
                    </div>
                )}
                {adding && <AddLoan props={props} onClose={() => setAdding(false)} />}
                {repaying && (
                    <MovementDialog
                        title={`Repay ${repaying.lender}`}
                        description={`${lkr(repaying.outstanding_cents, true)} is still owed.`}
                        url={route('admin.accounts.loans.repay', repaying.id)}
                        moneyAccounts={money_accounts}
                        today={today}
                        suggested={plain(repaying.outstanding_cents)}
                        paidOut
                        submitLabel="Record the repayment"
                        onClose={() => setRepaying(null)}
                    />
                )}
                {forgiving && <Forgive loan={forgiving} today={today} onClose={() => setForgiving(null)} />}
            </div>
        </AppLayout>
    );
}
