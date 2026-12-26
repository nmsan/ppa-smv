import { ChoiceSelect, Field, FileInput, FormDialog, MovementDialog, PurposeSelect, type Choice } from '@/components/accounts/forms';
import { Empty, MoneyTile, Notice, PageHeader, panel, Tiles } from '@/components/accounts/page';
import FlashMessage from '@/components/domain/flash-message';
import { focusFirstError } from '@/components/domain/form-error-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, useForm } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Advance = {
    id: string;
    supplier: string;
    description: string;
    for: string | null;
    for_event: boolean;
    agreed_cents: number | null;
    agreed_on: string | null;
    has_agreement: boolean;
    paid_cents: number;
    billed_cents: number;
    refunded_cents: number;
    held_cents: number;
    due_cents: number | null;
    held_days: number | null;
    movements: { entry_id: string; number: string; entered_on: string; what: string; cents: number }[];
};

interface Props {
    can: { keep: boolean };
    opens_on: string | null;
    advances: Advance[];
    held_cents: number;
    due_cents: number;
    opening_unclaimed_cents: number;
    money_accounts: Choice[];
    expense_accounts: Choice[];
    funds: (Choice & { kind: string })[];
    events: (Choice & { date: string })[];
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Advances', href: '/admin/accounts/advances' },
];
const plain = (cents: number) => (cents / 100).toFixed(2);

function AddSupplier({ props, onClose }: { props: Props; onClose: () => void }) {
    const [purpose, setPurpose] = useState('');
    const form = useForm<{
        supplier: string;
        description: string;
        fund_id: string;
        event_id: string;
        agreed: string;
        agreed_on: string;
        in_opening: string;
        evidence: File | null;
    }>({ supplier: '', description: '', fund_id: '', event_id: '', agreed: '', agreed_on: '', in_opening: '', evidence: null });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.advances.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: onClose,
            onError: focusFirstError,
        });
    };

    return (
        <FormDialog
            title="Add a supplier"
            description="A supplier agreed with or paid ahead, such as the band. The agreed fee is a reminder for the committee, not a debt in the books."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Add"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="supplier" label="Supplier" error={form.errors.supplier}>
                    <Input id="supplier" value={form.data.supplier} onChange={(e) => form.setData('supplier', e.target.value)} />
                </Field>
                <Field id="description" label="For" error={form.errors.description}>
                    <Input
                        id="description"
                        placeholder="e.g. band for the dinner dance"
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </Field>
                <Field id="agreed" label="Fee agreed (optional, LKR)" error={form.errors.agreed}>
                    <Input id="agreed" inputMode="decimal" value={form.data.agreed} onChange={(e) => form.setData('agreed', e.target.value)} />
                </Field>
                <Field id="agreed_on" label="Agreed on (optional)" error={form.errors.agreed_on}>
                    <Input id="agreed_on" type="date" value={form.data.agreed_on} onChange={(e) => form.setData('agreed_on', e.target.value)} />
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
            <FileInput
                id="evidence"
                label="Agreement or quotation (optional)"
                onChange={(f) => form.setData('evidence', f)}
                error={form.errors.evidence}
            />
            {props.opening_unclaimed_cents > 0 && (
                <Field
                    id="in_opening"
                    label="Already paid to them when the books were opened (optional, LKR)"
                    hint={`${lkr(props.opening_unclaimed_cents, true)} of advances in the opening balance is not yet given to a supplier.`}
                    error={form.errors.in_opening}
                >
                    <Input
                        id="in_opening"
                        inputMode="decimal"
                        value={form.data.in_opening}
                        onChange={(e) => form.setData('in_opening', e.target.value)}
                    />
                </Field>
            )}
        </FormDialog>
    );
}

function Settle({ advance, props, onClose }: { advance: Advance; props: Props; onClose: () => void }) {
    const form = useForm<{ entered_on: string; account_id: string; amount: string; memo: string; evidence: File | null; no_evidence_reason: string }>(
        {
            entered_on: props.today,
            account_id: '',
            amount: plain(advance.held_cents),
            memo: '',
            evidence: null,
            no_evidence_reason: '',
        },
    );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.advances.settle', advance.id), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: onClose,
            onError: focusFirstError,
        });
    };

    return (
        <FormDialog
            title={`Bill from ${advance.supplier}`}
            description={`Set against the ${lkr(advance.held_cents, true)} they hold. The cost is spent now; no money moves.`}
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Set against the advance"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="entered_on" label="Date of the bill" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={props.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="amount" label="Amount (LKR)" error={form.errors.amount}>
                    <Input id="amount" inputMode="decimal" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                </Field>
                <Field id="account_id" label="What it was for" error={form.errors.account_id ?? (form.errors as Record<string, string>).lines}>
                    <ChoiceSelect
                        id="account_id"
                        value={form.data.account_id}
                        onChange={(v) => form.setData('account_id', v)}
                        choices={props.expense_accounts}
                    />
                </Field>
                <Field id="memo" label="Note (optional)" error={form.errors.memo}>
                    <Input id="memo" value={form.data.memo} onChange={(e) => form.setData('memo', e.target.value)} />
                </Field>
            </div>
            <FileInput id="evidence" label="Bill" onChange={(f) => form.setData('evidence', f)} error={form.errors.evidence} />
            <Field id="no_evidence_reason" label="Or why there is none" error={form.errors.no_evidence_reason}>
                <Input
                    id="no_evidence_reason"
                    value={form.data.no_evidence_reason}
                    onChange={(e) => form.setData('no_evidence_reason', e.target.value)}
                />
            </Field>
        </FormDialog>
    );
}

/** Suppliers agreed with and paid ahead: what each holds of the association's money, and what is still due. */
export default function Advances(props: Props) {
    const { can, advances, held_cents, due_cents, opening_unclaimed_cents, opens_on, money_accounts, today } = props;
    const [adding, setAdding] = useState(false);
    const [paying, setPaying] = useState<Advance | null>(null);
    const [refunding, setRefunding] = useState<Advance | null>(null);
    const [settling, setSettling] = useState<Advance | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Advances" />
            <div className="space-y-6 p-4">
                <PageHeader
                    title="Advances and agreed fees"
                    description="Money paid to suppliers ahead of their bills. An event's bill is set against its advance on the event's money page."
                >
                    {can.keep && opens_on && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" /> Add a supplier
                        </Button>
                    )}
                </PageHeader>
                <FlashMessage />
                <Tiles count={2}>
                    <MoneyTile label="Held by suppliers" cents={held_cents} detail="Paid ahead of their bills" />
                    <MoneyTile label="Still due" cents={due_cents} detail="Under what was agreed" />
                </Tiles>
                {opening_unclaimed_cents > 0 && (
                    <Notice>
                        <span className="font-medium whitespace-nowrap">{lkr(opening_unclaimed_cents, true)}</span> of advances in the opening balance
                        is not yet given to a supplier. Add each supplier who held an advance then.
                    </Notice>
                )}
                {advances.length === 0 ? (
                    <Empty>No suppliers yet.</Empty>
                ) : (
                    <div className="space-y-3">
                        {advances.map((a) => (
                            <div key={a.id} className={`${panel} space-y-2 p-4 text-sm`}>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p className="font-semibold">{a.supplier}</p>
                                        <p className="text-muted-foreground">
                                            {a.description}
                                            {a.for && ` · ${a.for}`}
                                            {a.agreed_cents !== null &&
                                                ` · ${lkr(a.agreed_cents, true)} agreed${a.agreed_on ? ` on ${formatDate(a.agreed_on)}` : ''}`}
                                        </p>
                                    </div>
                                    <div className="text-right">
                                        <p
                                            className={cn(
                                                'text-lg font-semibold whitespace-nowrap tabular-nums',
                                                (a.held_days ?? 0) > 60 && 'text-amber-700 dark:text-amber-400',
                                            )}
                                        >
                                            {lkr(a.held_cents, true)}
                                        </p>
                                        <p className="text-muted-foreground text-xs">
                                            {a.held_cents > 0 ? `held${a.held_days !== null ? ` for ${a.held_days} days` : ''}` : 'nothing held'}
                                        </p>
                                    </div>
                                </div>
                                <p className="text-muted-foreground text-xs">
                                    Paid {lkr(a.paid_cents, true)} · bills {lkr(a.billed_cents, true)}
                                    {a.refunded_cents > 0 && ` · returned ${lkr(a.refunded_cents, true)}`}
                                    {a.due_cents !== null &&
                                        ` · ${a.due_cents >= 0 ? `still due ${lkr(a.due_cents, true)}` : `paid ${lkr(-a.due_cents, true)} more than agreed`}`}
                                </p>
                                {a.movements.length > 0 && (
                                    <ul className="text-xs">
                                        {a.movements.map((m, i) => (
                                            <li key={i}>
                                                {formatDate(m.entered_on)} · {m.what} {lkr(Math.abs(m.cents), true)} ·{' '}
                                                <Link href={route('admin.accounts.entries.show', m.entry_id)} className="underline">
                                                    {m.number}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    {a.has_agreement && (
                                        <Button size="sm" variant="ghost" asChild>
                                            <a href={route('admin.accounts.advances.agreement', a.id)} target="_blank" rel="noreferrer">
                                                <FileText className="size-4" /> Agreement
                                            </a>
                                        </Button>
                                    )}
                                    {can.keep && (
                                        <Button size="sm" onClick={() => setPaying(a)}>
                                            Pay an advance
                                        </Button>
                                    )}
                                    {can.keep && a.held_cents > 0 && !a.for_event && (
                                        <Button size="sm" variant="outline" onClick={() => setSettling(a)}>
                                            Their bill
                                        </Button>
                                    )}
                                    {can.keep && a.held_cents > 0 && (
                                        <Button size="sm" variant="outline" onClick={() => setRefunding(a)}>
                                            Money returned
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
                {adding && <AddSupplier props={props} onClose={() => setAdding(false)} />}
                {paying && (
                    <MovementDialog
                        title={`Advance to ${paying.supplier}`}
                        description={
                            paying.due_cents !== null && paying.due_cents > 0
                                ? `${lkr(paying.due_cents, true)} is still due under what was agreed.`
                                : undefined
                        }
                        url={route('admin.accounts.advances.pay', paying.id)}
                        moneyAccounts={money_accounts}
                        today={today}
                        suggested={paying.due_cents !== null && paying.due_cents > 0 ? plain(paying.due_cents) : undefined}
                        paidOut
                        submitLabel="Record the advance"
                        onClose={() => setPaying(null)}
                    />
                )}
                {refunding && (
                    <MovementDialog
                        title={`Money returned by ${refunding.supplier}`}
                        description={`They hold ${lkr(refunding.held_cents, true)}.`}
                        url={route('admin.accounts.advances.refund', refunding.id)}
                        moneyAccounts={money_accounts}
                        today={today}
                        suggested={plain(refunding.held_cents)}
                        paidOut={false}
                        submitLabel="Record it"
                        onClose={() => setRefunding(null)}
                    />
                )}
                {settling && <Settle advance={settling} props={props} onClose={() => setSettling(null)} />}
            </div>
        </AppLayout>
    );
}
