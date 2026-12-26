import EntryTable from '@/components/accounts/entry-table';
import LineEditor, { AccountSelect, blankLine, FundSelect, type LineInput, selectClass, toServerLine } from '@/components/accounts/line-editor';
import { Empty } from '@/components/accounts/page';
import SectionLabel from '@/components/admin/section-label';
import StatTile from '@/components/dashboard/stat-tile';
import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary, { focusFirstError } from '@/components/domain/form-error-summary';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { type EntrySummary, formatDate, type FormOptions } from '@/types/accounts';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowUpRight,
    CalendarCheck,
    ChevronDown,
    ChevronRight,
    CircleCheck,
    ClipboardCheck,
    Clock,
    Coins,
    FileSignature,
    FileSpreadsheet,
    FileText,
    Gift,
    HandCoins,
    Inbox,
    Landmark,
    LoaderCircle,
    type LucideIcon,
    Package,
    PenLine,
    Scale,
    Settings,
} from 'lucide-react';
import { type FormEventHandler, type ReactNode, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Accounts', href: '/admin/accounts' }];

interface MoneyRow {
    id: string;
    name: string;
    kind: string | null;
    kind_label: string | null;
    holder: string | null;
    active: boolean;
    balance_cents: number;
}

interface FundRow {
    id: string;
    name: string;
    kind: string;
    kind_label: string;
    event_id: string | null;
    closed: boolean;
    balance_cents: number;
}

interface Props {
    can: { keep: boolean; sign_off: boolean };
    financial_year: string;
    opening: { id: string; number: string; opens_on: string; signed_off: boolean; signed_off_by: string | null; entered_by_me: boolean } | null;
    money: MoneyRow[];
    money_total_cents: number;
    debts: { id: string; name: string; group: string; balance_cents: number }[];
    funds: FundRow[];
    recent: EntrySummary[];
    options: FormOptions;
    held_too_long: { id: string; name: string; holder: string | null; balance_cents: number; held_too_long_cents: number }[];
    handovers_waiting: { id: string; from: string; to: string; amount_cents: number; handed_on: string; started_by: string | null }[];
    not_yet_in_books: number;
    controls: {
        awaiting_approval: number;
        to_sign_off: number;
        statement_lines_unmatched: number;
        next_month_to_close: { value: string; label: string } | null;
    };
}

type Dialogs = 'receive' | 'pay' | 'transfer' | 'payout' | 'fund-transfer' | 'adjust' | null;

function FormDialog({
    title,
    description,
    onClose,
    onSubmit,
    processing,
    errors,
    submitLabel,
    wide = false,
    children,
}: {
    title: string;
    description: ReactNode;
    onClose: () => void;
    onSubmit: FormEventHandler;
    processing: boolean;
    errors: Partial<Record<string, string>>;
    submitLabel: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <Dialog open onOpenChange={(o) => !o && !processing && onClose()}>
            <DialogContent className={wide ? 'max-h-[90vh] overflow-y-auto sm:max-w-3xl' : 'max-h-[90vh] overflow-y-auto'}>
                <form onSubmit={onSubmit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    <FormErrorSummary errors={errors} action="recorded" />
                    {children}
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={onClose} disabled={processing}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Field({ id, label, error, hint, children }: { id: string; label: string; error?: string; hint?: string; children: ReactNode }) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

function MoneyAccountSelect({ id, value, onChange, options }: { id: string; value: string; onChange: (v: string) => void; options: FormOptions }) {
    return (
        <select id={id} className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">Choose…</option>
            {options.money_accounts.map((a) => (
                <option key={a.id} value={a.id}>
                    {a.name}
                </option>
            ))}
        </select>
    );
}

function ReceiveDialog({ options, onClose }: { options: FormOptions; onClose: () => void }) {
    const form = useForm({
        entered_on: options.today,
        money_account_id: options.money_accounts[0]?.id ?? '',
        counterparty: '',
        description: '',
        reference: '',
        paper_receipt_number: '',
        lines: [blankLine()] as LineInput[],
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, lines: data.lines.map(toServerLine) }));
        form.post(route('admin.accounts.receipts.store'), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title="Receive money"
            description="Money that came in: a fee, a donation, a sponsor's cheque, ticket money handed over, a loan. Each part goes to its own account and fund."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record receipt"
            wide
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <Field id="entered_on" label="Date received" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={options.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="money_account_id" label="Received into" error={form.errors.money_account_id}>
                    <MoneyAccountSelect
                        id="money_account_id"
                        value={form.data.money_account_id}
                        onChange={(v) => form.setData('money_account_id', v)}
                        options={options}
                    />
                </Field>
                <Field id="counterparty" label="Received from" error={form.errors.counterparty}>
                    <Input
                        id="counterparty"
                        value={form.data.counterparty}
                        onChange={(e) => form.setData('counterparty', e.target.value)}
                        autoFocus
                    />
                </Field>
            </div>
            <Field id="description" label="What it was for" error={form.errors.description}>
                <Input
                    id="description"
                    placeholder="e.g. Sponsorship for WAYO with Sena"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                />
            </Field>
            <LineEditor
                lines={form.data.lines}
                onChange={(lines) => form.setData('lines', lines)}
                accounts={options.receive_accounts}
                funds={options.funds}
                events={options.events}
                errors={form.errors}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="reference" label="Reference" error={form.errors.reference}>
                    <Input
                        id="reference"
                        placeholder="Slip, cheque or transfer no."
                        value={form.data.reference}
                        onChange={(e) => form.setData('reference', e.target.value)}
                    />
                </Field>
                <Field
                    id="paper_receipt_number"
                    label="Paper receipt no."
                    error={form.errors.paper_receipt_number}
                    hint="If a receipt book was used."
                >
                    <Input
                        id="paper_receipt_number"
                        value={form.data.paper_receipt_number}
                        onChange={(e) => form.setData('paper_receipt_number', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

function PayDialog({ options, onClose }: { options: FormOptions; onClose: () => void }) {
    const form = useForm({
        entered_on: options.today,
        money_account_id: options.money_accounts[0]?.id ?? '',
        counterparty: '',
        description: '',
        cheque_number: '',
        reference: '',
        evidence: null as File | null,
        no_evidence_reason: '',
        lines: [blankLine()] as LineInput[],
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, lines: data.lines.map(toServerLine) }));
        form.post(route('admin.accounts.payments.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: onClose,
            onError: focusFirstError,
        });
    };

    return (
        <FormDialog
            title="Pay money"
            description="A bill paid, a loan repaid or an advance given. A payment for an event also becomes that event's expense, so it is entered once."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record payment"
            wide
        >
            <div className="grid gap-4 sm:grid-cols-3">
                <Field id="entered_on" label="Date paid" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={options.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="money_account_id" label="Paid from" error={form.errors.money_account_id}>
                    <MoneyAccountSelect
                        id="money_account_id"
                        value={form.data.money_account_id}
                        onChange={(v) => form.setData('money_account_id', v)}
                        options={options}
                    />
                </Field>
                <Field id="counterparty" label="Paid to" error={form.errors.counterparty}>
                    <Input
                        id="counterparty"
                        value={form.data.counterparty}
                        onChange={(e) => form.setData('counterparty', e.target.value)}
                        autoFocus
                    />
                </Field>
            </div>
            <Field id="description" label="What it was for" error={form.errors.description}>
                <Input
                    id="description"
                    placeholder="e.g. Flex printing for the carnival"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                />
            </Field>
            <LineEditor
                lines={form.data.lines}
                onChange={(lines) => form.setData('lines', lines)}
                accounts={options.pay_accounts}
                funds={options.funds}
                events={options.events}
                errors={form.errors}
            />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="cheque_number" label="Cheque no." error={form.errors.cheque_number}>
                    <Input id="cheque_number" value={form.data.cheque_number} onChange={(e) => form.setData('cheque_number', e.target.value)} />
                </Field>
                <Field id="reference" label="Reference" error={form.errors.reference}>
                    <Input
                        id="reference"
                        placeholder="Invoice or transfer no."
                        value={form.data.reference}
                        onChange={(e) => form.setData('reference', e.target.value)}
                    />
                </Field>
                <Field id="evidence" label="Bill or receipt" error={form.errors.evidence} hint="A photo or PDF, up to 10 MB.">
                    <Input
                        id="evidence"
                        type="file"
                        accept="image/*,application/pdf"
                        onChange={(e) => form.setData('evidence', e.target.files?.[0] ?? null)}
                    />
                </Field>
                <Field id="no_evidence_reason" label="No bill? Say why" error={form.errors.no_evidence_reason}>
                    <Input
                        id="no_evidence_reason"
                        placeholder="e.g. Bill to follow; three-wheel hire"
                        value={form.data.no_evidence_reason}
                        onChange={(e) => form.setData('no_evidence_reason', e.target.value)}
                        disabled={form.data.evidence !== null}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

function TransferDialog({ options, onClose }: { options: FormOptions; onClose: () => void }) {
    const form = useForm({
        entered_on: options.today,
        from_account_id: '',
        to_account_id: '',
        amount: '',
        description: '',
        cheque_number: '',
        reference: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.transfers.store'), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title="Move money"
            description="Between our own accounts: a cheque withdrawal for cash, cash deposited in the bank, a collector handing over. No fund changes."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record transfer"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="from_account_id" label="From" error={form.errors.from_account_id}>
                    <MoneyAccountSelect
                        id="from_account_id"
                        value={form.data.from_account_id}
                        onChange={(v) => form.setData('from_account_id', v)}
                        options={options}
                    />
                </Field>
                <Field id="to_account_id" label="To" error={form.errors.to_account_id}>
                    <MoneyAccountSelect
                        id="to_account_id"
                        value={form.data.to_account_id}
                        onChange={(v) => form.setData('to_account_id', v)}
                        options={options}
                    />
                </Field>
                <Field id="amount" label="Amount (LKR)" error={form.errors.amount}>
                    <Input
                        id="amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value.replace(/[^\d.,]/g, ''))}
                    />
                </Field>
                <Field id="entered_on" label="Date" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={options.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
            </div>
            <Field id="description" label="What it was" error={form.errors.description}>
                <Input
                    id="description"
                    placeholder="e.g. Cheque withdrawal for the band"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="cheque_number" label="Cheque no." error={form.errors.cheque_number}>
                    <Input id="cheque_number" value={form.data.cheque_number} onChange={(e) => form.setData('cheque_number', e.target.value)} />
                </Field>
                <Field id="reference" label="Reference" error={form.errors.reference}>
                    <Input
                        id="reference"
                        placeholder="Deposit slip no."
                        value={form.data.reference}
                        onChange={(e) => form.setData('reference', e.target.value)}
                    />
                </Field>
            </div>
        </FormDialog>
    );
}

function PayoutDialog({ options, onClose }: { options: FormOptions; onClose: () => void }) {
    const banks = options.money_accounts.filter((a) => a.kind === 'bank');
    const form = useForm({ entered_on: options.today, bank_account_id: banks[0]?.id ?? '', amount: '', fee: '', event_id: '', reference: '' });
    const net = Math.max(
        0,
        Math.round(Number(form.data.amount.replace(/,/g, '') || 0) * 100) - Math.round(Number(form.data.fee.replace(/,/g, '') || 0) * 100),
    );

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.payouts.store'), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title="Payout from the payment provider"
            description="The provider pays out what it held for online sales, less its fee. Enter the full amount and the fee separately, as its statement shows them."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record payout"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="amount" label="Amount paid out for (LKR)" error={form.errors.amount} hint="Before the fee.">
                    <Input
                        id="amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value.replace(/[^\d.,]/g, ''))}
                    />
                </Field>
                <Field id="fee" label="Provider's fee (LKR)" error={form.errors.fee}>
                    <Input
                        id="fee"
                        inputMode="decimal"
                        value={form.data.fee}
                        onChange={(e) => form.setData('fee', e.target.value.replace(/[^\d.,]/g, ''))}
                    />
                </Field>
                <Field id="bank_account_id" label="Paid into" error={form.errors.bank_account_id}>
                    <MoneyAccountSelect
                        id="bank_account_id"
                        value={form.data.bank_account_id}
                        onChange={(v) => form.setData('bank_account_id', v)}
                        options={options}
                    />
                </Field>
                <Field id="entered_on" label="Date it reached the bank" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={options.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="event_id" label="Fee charged to" error={form.errors.event_id}>
                    <select
                        id="event_id"
                        className={selectClass}
                        value={form.data.event_id}
                        onChange={(e) => form.setData('event_id', e.target.value)}
                    >
                        <option value="">General fund</option>
                        {options.events.map((ev) => (
                            <option key={ev.id} value={ev.id}>
                                {ev.name} ({ev.date})
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id="reference" label="Reference" error={form.errors.reference}>
                    <Input
                        id="reference"
                        placeholder="Payout or settlement no."
                        value={form.data.reference}
                        onChange={(e) => form.setData('reference', e.target.value)}
                    />
                </Field>
            </div>
            <p className="text-sm">
                The bank should show <strong className="tabular-nums">{lkr(net, net % 100 !== 0)}</strong>.
            </p>
        </FormDialog>
    );
}

function FundTransferDialog({ options, funds, onClose }: { options: FormOptions; funds: FundRow[]; onClose: () => void }) {
    const open = funds.filter((f) => !f.closed);
    const form = useForm({
        entered_on: options.today,
        from_fund_id: '',
        to_fund_id: open.find((f) => f.kind === 'general')?.id ?? '',
        amount: '',
        reason: '',
        close_from_fund: false as boolean,
    });
    const from = open.find((f) => f.id === form.data.from_fund_id);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.fund-transfers.store'), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    const fundSelect = (id: 'from_fund_id' | 'to_fund_id') => (
        <select
            id={id}
            className={selectClass}
            value={form.data[id]}
            onChange={(e) => {
                form.setData(id, e.target.value);
                const f = open.find((x) => x.id === e.target.value);
                if (id === 'from_fund_id' && f && f.balance_cents > 0 && !form.data.amount)
                    form.setData((d) => ({ ...d, from_fund_id: f.id, amount: String(f.balance_cents / 100) }));
            }}
        >
            <option value="">Choose…</option>
            {open.map((f) => (
                <option key={f.id} value={f.id}>
                    {f.name} ({lkr(f.balance_cents)})
                </option>
            ))}
        </select>
    );

    return (
        <FormDialog
            title="Move between funds"
            description="Decide who the money belongs to: an event's surplus to the general fund, or the general fund covering an event's deficit. No money moves."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record fund transfer"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="from_fund_id" label="From fund" error={form.errors.from_fund_id}>
                    {fundSelect('from_fund_id')}
                </Field>
                <Field id="to_fund_id" label="To fund" error={form.errors.to_fund_id}>
                    {fundSelect('to_fund_id')}
                </Field>
                <Field id="amount" label="Amount (LKR)" error={form.errors.amount}>
                    <Input
                        id="amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value.replace(/[^\d.,]/g, ''))}
                    />
                </Field>
                <Field id="entered_on" label="Date" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={options.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
            </div>
            <Field id="reason" label="Why" error={form.errors.reason}>
                <Input
                    id="reason"
                    placeholder="e.g. Surplus of the cricket carnival, agreed at the March meeting"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            {from?.kind === 'event' && (
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={form.data.close_from_fund} onCheckedChange={(c) => form.setData('close_from_fund', c === true)} />
                    Close {from.name}: it takes no more money after this
                </label>
            )}
        </FormDialog>
    );
}

type AdjustLine = {
    account_id: string;
    fund: string;
    debit: string;
    credit: string;
    memo: string;
};

function AdjustDialog({ options, onClose }: { options: FormOptions; onClose: () => void }) {
    const blank = (): AdjustLine => ({ account_id: '', fund: '', debit: '', credit: '', memo: '' });
    const form = useForm({ entered_on: options.today, description: '', lines: [blank(), blank()] as AdjustLine[] });
    const set = (i: number, patch: Partial<AdjustLine>) =>
        form.setData(
            'lines',
            form.data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)),
        );
    const cents = (v: string) => Math.round(Number(v.replace(/,/g, '') || 0) * 100);
    const debits = form.data.lines.reduce((s, l) => s + cents(l.debit), 0);
    const credits = form.data.lines.reduce((s, l) => s + cents(l.credit), 0);
    const errors = form.errors as Record<string, string>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            lines: data.lines.map(({ fund, ...l }) => ({
                ...l,
                debit: l.debit || null,
                credit: l.credit || null,
                fund_id: fund && !fund.startsWith('event:') ? fund : null,
                event_id: fund.startsWith('event:') ? fund.slice(6) : null,
            })),
        }));
        form.post(route('admin.accounts.adjustments.store'), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title="Adjustment"
            description="For what is not a receipt, payment or transfer: a gift in kind, bank interest credited, a write-off. Debits must equal credits."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record adjustment"
            wide
        >
            <div className="grid gap-4 sm:grid-cols-[10rem_1fr]">
                <Field id="entered_on" label="Date" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={options.today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="description" label="Why" error={form.errors.description}>
                    <Input id="description" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                </Field>
            </div>
            <div className="space-y-2">
                {form.data.lines.map((line, i) => {
                    const account = options.all_accounts.find((a) => a.id === line.account_id);
                    return (
                        <div key={i} className="grid gap-2 sm:grid-cols-[1fr_1fr_7rem_7rem]">
                            <div className="grid gap-1">
                                <AccountSelect
                                    id={`lines.${i}.account_id`}
                                    value={line.account_id}
                                    onChange={(v) => set(i, { account_id: v })}
                                    accounts={options.all_accounts}
                                />
                                <InputError message={errors[`lines.${i}.account_id`]} />
                            </div>
                            {account?.needs_fund ? (
                                <FundSelect
                                    id={`lines.${i}.fund`}
                                    value={line.fund}
                                    onChange={(v) => set(i, { fund: v })}
                                    funds={options.funds}
                                    events={options.events}
                                />
                            ) : (
                                <span />
                            )}
                            <div className="grid gap-1">
                                <Input
                                    aria-label="Debit"
                                    placeholder="Debit"
                                    inputMode="decimal"
                                    value={line.debit}
                                    onChange={(e) => set(i, { debit: e.target.value, credit: '' })}
                                />
                                <InputError message={errors[`lines.${i}.debit`]} />
                            </div>
                            <Input
                                aria-label="Credit"
                                placeholder="Credit"
                                inputMode="decimal"
                                value={line.credit}
                                onChange={(e) => set(i, { credit: e.target.value, debit: '' })}
                            />
                        </div>
                    );
                })}
            </div>
            <div className="flex items-center justify-between text-sm">
                <Button type="button" variant="outline" size="sm" onClick={() => form.setData('lines', [...form.data.lines, blank()])}>
                    Add line
                </Button>
                <span className={debits === credits ? '' : 'text-destructive'}>
                    Debits {lkr(debits)} · Credits {lkr(credits)}
                </span>
            </div>
        </FormDialog>
    );
}

/** One thing waiting for someone: what it is, a line of context, and what to do about it. */
function AttentionRow({ icon: Icon, detail, actions, children }: { icon: LucideIcon; detail?: string; actions?: ReactNode; children: ReactNode }) {
    return (
        <li className="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3">
            <Icon className="size-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden />
            <div className="min-w-0 flex-1 basis-60 text-sm">
                <p>{children}</p>
                {detail && <p className="text-muted-foreground text-xs">{detail}</p>}
            </div>
            {actions && <div className="flex shrink-0 flex-wrap gap-2">{actions}</div>}
        </li>
    );
}

interface BalanceRow {
    id: string;
    name: string;
    href: string | null;
    detail: string;
    balance_cents: number;
    muted?: boolean;
}

function BalanceTable({ rows, total }: { rows: BalanceRow[]; total?: { label: string; cents: number } }) {
    return (
        <div className="admin-panel overflow-x-auto rounded-xl border">
            <table className="w-full text-sm">
                <tbody>
                    {rows.map((r) => (
                        <tr key={r.id} className={`border-t first:border-t-0 ${r.muted ? 'text-muted-foreground' : ''}`}>
                            <td className="px-4 py-2.5">
                                {r.href ? (
                                    <Link href={r.href} className="font-medium hover:underline">
                                        {r.name}
                                    </Link>
                                ) : (
                                    <span className="font-medium">{r.name}</span>
                                )}
                                {r.detail && <span className="text-muted-foreground block text-xs">{r.detail}</span>}
                            </td>
                            <td
                                className={`px-4 py-2.5 text-right whitespace-nowrap tabular-nums ${r.balance_cents < 0 ? 'text-destructive' : ''} ${r.balance_cents === 0 ? 'text-muted-foreground' : ''}`}
                            >
                                {lkr(r.balance_cents, true)}
                            </td>
                        </tr>
                    ))}
                    {total && (
                        <tr className="bg-muted/50 border-t font-semibold">
                            <td className="px-4 py-2.5">{total.label}</td>
                            <td className="px-4 py-2.5 text-right whitespace-nowrap tabular-nums">{lkr(total.cents, true)}</td>
                        </tr>
                    )}
                </tbody>
            </table>
        </div>
    );
}

function LinkGroup({ title, links }: { title: string; links: { href: string; label: string; icon: LucideIcon; note?: ReactNode }[] }) {
    return (
        <nav aria-label={title} className="admin-panel rounded-xl border">
            <h3 className="text-muted-foreground border-b px-4 py-2.5 text-xs font-semibold tracking-wide uppercase">{title}</h3>
            <ul className="divide-y">
                {links.map((l) => (
                    <li key={l.href}>
                        <Link href={l.href} className="hover:bg-muted/60 flex items-center gap-3 px-4 py-2.5 text-sm transition-colors">
                            <l.icon className="text-muted-foreground size-4 shrink-0" aria-hidden />
                            <span className="min-w-0 flex-1">{l.label}</span>
                            {l.note}
                            <ChevronRight className="text-muted-foreground size-4 shrink-0" aria-hidden />
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}

export default function AccountsIndex({
    can,
    financial_year,
    opening,
    money,
    money_total_cents,
    debts,
    funds,
    recent,
    options,
    held_too_long,
    handovers_waiting,
    not_yet_in_books,
    controls,
}: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const act = (url: string, id: string) =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(id), onFinish: () => setBusy(null) });
    const [dialog, setDialog] = useState<Dialogs>(null);
    const [signing, setSigning] = useState(false);
    const close = () => setDialog(null);
    const month = options.today.slice(0, 7);

    const weOwe = debts.filter((d) => d.group === 'we_owe');
    const owedToUs = debts.filter((d) => d.group !== 'we_owe');
    const sum = (rows: { balance_cents: number }[]) => rows.reduce((total, r) => total + r.balance_cents, 0);
    const banks = money.filter((a) => a.kind === 'bank');
    const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
    const canKeep = can.keep && opening !== null;

    const attention: ReactNode[] = [];
    if (opening && !opening.signed_off) {
        attention.push(
            <AttentionRow
                key="opening"
                icon={PenLine}
                detail="The finance reviewer checks it against the bank statement and signs it off."
                actions={
                    <>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={route('admin.accounts.entries.show', opening.id)}>See it</Link>
                        </Button>
                        {can.sign_off && !opening.entered_by_me && (
                            <Button
                                size="sm"
                                disabled={signing}
                                onClick={() =>
                                    router.post(
                                        route('admin.accounts.entries.sign-off', opening.id),
                                        {},
                                        { preserveScroll: true, onStart: () => setSigning(true), onFinish: () => setSigning(false) },
                                    )
                                }
                            >
                                Sign off
                            </Button>
                        )}
                    </>
                }
            >
                The opening position ({opening.number}, {formatDate(opening.opens_on)}) waits to be signed off
            </AttentionRow>,
        );
    }
    if (not_yet_in_books > 0) {
        attention.push(
            <AttentionRow
                key="not-in-books"
                icon={Inbox}
                detail="Fees, contributions, ticket sales and expenses recorded elsewhere on the platform since the books opened."
                actions={
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('admin.accounts.setup')}>Bring them in</Link>
                    </Button>
                }
            >
                {plural(not_yet_in_books, 'record is', 'records are')} not in the books yet
            </AttentionRow>,
        );
    }
    for (const h of handovers_waiting) {
        attention.push(
            <AttentionRow
                key={`handover-${h.id}`}
                icon={HandCoins}
                detail={`${formatDate(h.handed_on)}${h.started_by ? ` · noted by ${h.started_by}` : ''}`}
                actions={
                    <>
                        <Button size="sm" disabled={busy === h.id} onClick={() => act(route('admin.my-cash.handovers.confirm', h.id), h.id)}>
                            Received
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            disabled={busy === h.id}
                            onClick={() => act(route('admin.my-cash.handovers.cancel', h.id), h.id)}
                        >
                            Not received
                        </Button>
                    </>
                }
            >
                Confirm a handover: {h.from} → {h.to}, <span className="font-medium whitespace-nowrap tabular-nums">{lkr(h.amount_cents, true)}</span>
            </AttentionRow>,
        );
    }
    for (const a of held_too_long) {
        attention.push(
            <AttentionRow
                key={`held-${a.id}`}
                icon={Clock}
                detail={`Collected more than 14 days ago and not yet handed over or banked. Holds ${lkr(a.balance_cents, true)} in all.`}
            >
                {a.name} has held <span className="font-medium whitespace-nowrap tabular-nums">{lkr(a.held_too_long_cents, true)}</span> for more than
                14 days
            </AttentionRow>,
        );
    }
    if (controls.awaiting_approval > 0) {
        attention.push(
            <AttentionRow
                key="approvals"
                icon={ClipboardCheck}
                actions={
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('admin.accounts.approvals.index')}>Review</Link>
                    </Button>
                }
            >
                {plural(controls.awaiting_approval, 'payment waits', 'payments wait')} for approval
            </AttentionRow>,
        );
    }
    if (controls.statement_lines_unmatched > 0 && banks.length > 0) {
        attention.push(
            <AttentionRow
                key="statement"
                icon={Landmark}
                actions={banks.map((b) => (
                    <Button key={b.id} size="sm" variant="outline" asChild>
                        <Link href={route('admin.accounts.bank.show', b.id)}>{banks.length === 1 ? 'Match them' : b.name}</Link>
                    </Button>
                ))}
            >
                {plural(controls.statement_lines_unmatched, 'bank statement line is', 'bank statement lines are')} not matched to the books
            </AttentionRow>,
        );
    }
    if (controls.next_month_to_close) {
        attention.push(
            <AttentionRow
                key="month"
                icon={CalendarCheck}
                detail="Reconcile the bank, count the cash, then close the month so it can't change."
                actions={
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('admin.accounts.months.index')}>Months</Link>
                    </Button>
                }
            >
                {controls.next_month_to_close.label} has ended and can be closed
            </AttentionRow>,
        );
    }
    if (can.sign_off && controls.to_sign_off > 0) {
        attention.push(
            <AttentionRow key="sign-off" icon={PenLine} detail="Bank reconciliations, cash counts with a difference, closed months or imports.">
                {plural(controls.to_sign_off, 'item waits', 'items wait')} for your sign-off
            </AttentionRow>,
        );
    }

    const amountBadge = (n: number, label: string) =>
        n > 0 ? (
            <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 tabular-nums dark:bg-amber-950 dark:text-amber-200">
                {n} {label}
            </span>
        ) : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Accounts" />
            <div className="space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <HeadingSmall title="Accounts" description={`The association's books · financial year ${financial_year}`} />
                    {canKeep && (
                        <div className="flex flex-wrap gap-2">
                            <Button onClick={() => setDialog('receive')}>
                                <ArrowDownLeft className="size-4" />
                                Receive
                            </Button>
                            <Button onClick={() => setDialog('pay')}>
                                <ArrowUpRight className="size-4" />
                                Pay
                            </Button>
                            <Button variant="outline" onClick={() => setDialog('transfer')}>
                                <ArrowLeftRight className="size-4" />
                                Move money
                            </Button>
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline">
                                        More
                                        <ChevronDown className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-64">
                                    <DropdownMenuItem onSelect={() => setDialog('payout')} className="flex-col items-start gap-0.5">
                                        <span>Provider payout</span>
                                        <span className="text-muted-foreground text-xs">Online sales paid out, less the provider's fee</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => setDialog('fund-transfer')} className="flex-col items-start gap-0.5">
                                        <span>Move between funds</span>
                                        <span className="text-muted-foreground text-xs">A surplus or deficit between funds; no money moves</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem onSelect={() => setDialog('adjust')} className="flex-col items-start gap-0.5">
                                        <span>Adjustment</span>
                                        <span className="text-muted-foreground text-xs">Bank interest, a gift in kind, a write-off</span>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    )}
                </div>
                <FlashMessage />

                {opening === null ? (
                    <div className="admin-panel rounded-xl border p-5 text-sm">
                        <p className="font-medium">The books have not been opened yet.</p>
                        <p className="text-muted-foreground mt-1">
                            Start by recording what the association had and owed on the day the books start: bank and cash balances, loans, and any
                            money given for a set purpose.
                        </p>
                        {can.keep && (
                            <Button className="mt-3" size="sm" asChild>
                                <Link href={route('admin.accounts.setup')}>Record the opening position</Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                        <StatTile
                            label="Money we hold"
                            value={<span className="text-lg sm:text-2xl">{lkr(money_total_cents)}</span>}
                            detail={`In ${plural(money.filter((a) => a.active).length, 'account', 'accounts')}`}
                        />
                        <StatTile
                            label="We owe"
                            value={<span className="text-lg sm:text-2xl">{lkr(sum(weOwe))}</span>}
                            detail={weOwe.length === 0 ? 'Nothing owed' : plural(weOwe.length, 'loan or bill', 'loans and bills')}
                        />
                        <StatTile
                            label="Owed to us"
                            value={<span className="text-lg sm:text-2xl">{lkr(sum(owedToUs))}</span>}
                            detail={owedToUs.length === 0 ? 'Nothing owed to us' : plural(owedToUs.length, 'amount', 'amounts')}
                        />
                        <StatTile
                            label="All funds"
                            value={<span className="text-lg sm:text-2xl">{lkr(sum(funds))}</span>}
                            detail="What we have and are owed, less what we owe"
                        />
                    </div>
                )}

                {opening !== null && (
                    <section className="space-y-3">
                        <SectionLabel>Needs attention</SectionLabel>
                        {attention.length === 0 ? (
                            <p className="text-muted-foreground flex items-center gap-2 text-sm">
                                <CircleCheck className="size-4 text-emerald-600 dark:text-emerald-400" aria-hidden />
                                Nothing waiting. The books are up to date.
                            </p>
                        ) : (
                            <ul className="admin-panel divide-y rounded-xl border border-amber-300/70 dark:border-amber-500/40">{attention}</ul>
                        )}
                    </section>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="space-y-3">
                        <SectionLabel>Where the money is</SectionLabel>
                        <BalanceTable
                            rows={money.map((a) => ({
                                id: a.id,
                                name: a.name,
                                href: route('admin.accounts.books.show', { account: a.id, month }),
                                detail: [a.kind_label, a.holder && `held by ${a.holder}`, !a.active && 'no longer used'].filter(Boolean).join(' · '),
                                balance_cents: a.balance_cents,
                                muted: !a.active,
                            }))}
                            total={{ label: 'Total', cents: money_total_cents }}
                        />
                        {debts.length > 0 && (
                            <>
                                <h3 className="text-muted-foreground pt-2 text-xs font-semibold tracking-wide uppercase">Owed</h3>
                                <BalanceTable
                                    rows={debts.map((d) => ({
                                        id: d.id,
                                        name: d.name,
                                        href: route('admin.accounts.books.show', { account: d.id, month }),
                                        detail: d.group === 'we_owe' ? 'We owe' : 'Owed to us',
                                        balance_cents: d.balance_cents,
                                    }))}
                                />
                            </>
                        )}
                    </section>

                    <section className="space-y-3">
                        <SectionLabel>Whose money it is</SectionLabel>
                        <BalanceTable
                            rows={funds.map((f) => ({
                                id: f.id,
                                name: f.name,
                                href: f.event_id ? route('admin.accounts.events.show', f.event_id) : null,
                                detail: [f.kind_label, f.closed && 'closed'].filter(Boolean).join(' · '),
                                balance_cents: f.balance_cents,
                                muted: f.closed,
                            }))}
                            total={{ label: 'Total', cents: sum(funds) }}
                        />
                        <p className="text-muted-foreground text-xs">
                            The funds add up to what we have less what we owe. An event fund below zero is a deficit the general fund will cover.
                        </p>
                    </section>
                </div>

                <section className="space-y-3">
                    <SectionLabel>Books and registers</SectionLabel>
                    <div className="grid gap-4 md:grid-cols-3">
                        <LinkGroup
                            title="Checks"
                            links={[
                                ...banks.map((a) => ({
                                    href: route('admin.accounts.bank.show', a.id),
                                    label: `Statement: ${a.name}`,
                                    icon: Landmark,
                                    note: amountBadge(controls.statement_lines_unmatched, 'to match'),
                                })),
                                { href: route('admin.accounts.cash-counts.index'), label: 'Cash counts', icon: Coins },
                                {
                                    href: route('admin.accounts.months.index'),
                                    label: 'Months',
                                    icon: CalendarCheck,
                                    note: controls.next_month_to_close && (
                                        <span className="text-muted-foreground text-xs">{controls.next_month_to_close.label} to close</span>
                                    ),
                                },
                                {
                                    href: route('admin.accounts.approvals.index'),
                                    label: 'Payments to approve',
                                    icon: ClipboardCheck,
                                    note: amountBadge(controls.awaiting_approval, 'waiting'),
                                },
                                { href: route('admin.accounts.trial-balance', { month }), label: 'Trial balance', icon: Scale },
                            ]}
                        />
                        <LinkGroup
                            title="Registers"
                            links={[
                                { href: route('admin.accounts.loans.index'), label: 'Loans', icon: HandCoins },
                                { href: route('admin.accounts.advances.index'), label: 'Advances and agreed fees', icon: FileSignature },
                                { href: route('admin.accounts.gifts-in-kind.index'), label: 'Gifts in kind', icon: Gift },
                                { href: route('admin.accounts.equipment.index'), label: 'Equipment', icon: Package },
                            ]}
                        />
                        <LinkGroup
                            title="Year and setup"
                            links={[
                                { href: route('admin.accounts.reports.index'), label: 'Reports', icon: FileText },
                                { href: route('admin.accounts.year-end.index'), label: 'Year end', icon: Archive },
                                { href: route('admin.accounts.imports.index'), label: 'Bring in the spreadsheet', icon: FileSpreadsheet },
                                { href: route('admin.accounts.setup'), label: 'Setup', icon: Settings },
                            ]}
                        />
                    </div>
                </section>

                <section className="space-y-3">
                    <SectionLabel>Latest entries</SectionLabel>
                    {recent.length === 0 ? <Empty>Nothing entered yet.</Empty> : <EntryTable entries={recent} />}
                </section>

                {dialog === 'receive' && <ReceiveDialog options={options} onClose={close} />}
                {dialog === 'pay' && <PayDialog options={options} onClose={close} />}
                {dialog === 'transfer' && <TransferDialog options={options} onClose={close} />}
                {dialog === 'payout' && <PayoutDialog options={options} onClose={close} />}
                {dialog === 'fund-transfer' && <FundTransferDialog options={options} funds={funds} onClose={close} />}
                {dialog === 'adjust' && <AdjustDialog options={options} onClose={close} />}
            </div>
        </AppLayout>
    );
}
