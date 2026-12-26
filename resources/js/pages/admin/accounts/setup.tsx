import { selectClass } from '@/components/accounts/line-editor';
import { Empty, Notice, PageHeader, panel, Status } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary, { focusFirstError } from '@/components/domain/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DatePicker } from '@/components/ui/date-picker';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate, typedCents } from '@/types/accounts';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface MoneyAccount {
    id: string;
    name: string;
    kind: string | null;
    kind_label: string | null;
    details: string | null;
    holder_id: number | null;
    holder: string | null;
    active: boolean;
}

interface Props {
    can_keep: boolean;
    money_accounts: MoneyAccount[];
    restricted_funds: { id: string; name: string; description: string | null; closed: boolean }[];
    kinds: { value: string; label: string }[];
    holders: { id: number; name: string }[];
    opening: { id: string; number: string; opens_on: string; signed_off: boolean } | null;
    opening_accounts: { id: string; name: string; group: string; group_label: string }[];
    not_yet_in_books: { fees: number; contributions: number; ticket_sales: number; expenses: number } | null;
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Setup', href: '/admin/accounts/setup' },
];

function MoneyAccountDialog({
    account,
    kinds,
    holders,
    onClose,
}: {
    account: MoneyAccount | null;
    kinds: Props['kinds'];
    holders: Props['holders'];
    onClose: () => void;
}) {
    const form = useForm({
        name: account?.name ?? '',
        kind: account?.kind ?? 'cash',
        details: account?.details ?? '',
        holder_id: account?.holder_id ? String(account.holder_id) : '',
        active: account?.active ?? true,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, holder_id: d.kind === 'cash' && d.holder_id ? Number(d.holder_id) : null }));
        const options = { preserveScroll: true, onSuccess: onClose, onError: focusFirstError };
        if (account) form.put(route('admin.accounts.money-accounts.update', account.id), options);
        else form.post(route('admin.accounts.money-accounts.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && !form.processing && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{account ? account.name : 'Add a money account'}</DialogTitle>
                        <DialogDescription>
                            A bank account, or cash held by one person. Give each collector their own cash account so what they hold is always clear.
                        </DialogDescription>
                    </DialogHeader>
                    <FormErrorSummary errors={form.errors} action="saved" />
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            placeholder="e.g. Cash – Nimal (ticket sales)"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            autoFocus
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="kind">Kind</Label>
                            <select
                                id="kind"
                                className={selectClass}
                                value={form.data.kind}
                                onChange={(e) => form.setData('kind', e.target.value)}
                                disabled={account !== null}
                            >
                                {kinds.map((k) => (
                                    <option key={k.value} value={k.value}>
                                        {k.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.kind} />
                        </div>
                        {form.data.kind === 'cash' && (
                            <div className="grid gap-2">
                                <Label htmlFor="holder_id">Held by</Label>
                                <select
                                    id="holder_id"
                                    className={selectClass}
                                    value={form.data.holder_id}
                                    onChange={(e) => form.setData('holder_id', e.target.value)}
                                >
                                    <option value="">Choose…</option>
                                    {holders.map((h) => (
                                        <option key={h.id} value={h.id}>
                                            {h.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.holder_id} />
                            </div>
                        )}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="details">Details</Label>
                        <Input
                            id="details"
                            placeholder="Bank, branch, last digits of the account"
                            value={form.data.details}
                            onChange={(e) => form.setData('details', e.target.value)}
                        />
                        <InputError message={form.errors.details} />
                    </div>
                    {account && (
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.active} onCheckedChange={(c) => form.setData('active', c === true)} />
                            Still in use
                        </label>
                    )}
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RestrictedFundForm() {
    const form = useForm({ name: '', description: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.restricted-funds.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };

    return (
        <form onSubmit={submit} className="grid max-w-2xl gap-2 sm:grid-cols-[1fr_1fr_auto]" noValidate>
            <div className="grid gap-1">
                <Input
                    aria-label="Fund name"
                    placeholder="e.g. School building fund"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                />
                <InputError message={form.errors.name} />
            </div>
            <Input
                aria-label="What it is for"
                placeholder="What the money may be spent on"
                value={form.data.description}
                onChange={(e) => form.setData('description', e.target.value)}
            />
            <Button type="submit" variant="outline" disabled={form.processing}>
                <Plus className="size-4" />
                Add fund
            </Button>
        </form>
    );
}

function OpeningForm({ accounts, funds, today }: { accounts: Props['opening_accounts']; funds: Props['restricted_funds']; today: string }) {
    const form = useForm({
        opens_on: today,
        balances: accounts.map((a) => ({ account_id: a.id, amount: '' })),
        funds: funds.filter((f) => !f.closed).map((f) => ({ fund_id: f.id, amount: '' })),
    });
    const errors = form.errors as Record<string, string>;
    const has = accounts.reduce((s, a, i) => s + (a.group === 'we_owe' ? 0 : typedCents(form.data.balances[i]?.amount ?? '')), 0);
    const owes = accounts.reduce((s, a, i) => s + (a.group === 'we_owe' ? typedCents(form.data.balances[i]?.amount ?? '') : 0), 0);
    const restricted = form.data.funds.reduce((s, f) => s + typedCents(f.amount), 0);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.opening.store'), { onError: focusFirstError });
    };

    const groups = [...new Set(accounts.map((a) => a.group))];

    return (
        <form onSubmit={submit} className="max-w-2xl space-y-4" noValidate>
            <FormErrorSummary errors={form.errors} action="recorded" />
            <div className="grid max-w-xs gap-2">
                <Label htmlFor="opens_on">The books start on</Label>
                <DatePicker id="opens_on" max={today} value={form.data.opens_on} onChange={(v) => form.setData('opens_on', v)} />
                <p className="text-muted-foreground text-xs">Usually the first day of the financial year. Nothing can be entered before it.</p>
                <InputError message={form.errors.opens_on} />
            </div>
            {groups.map((g) => (
                <fieldset key={g} className="space-y-2">
                    <legend className="text-sm font-semibold">{accounts.find((a) => a.group === g)?.group_label}</legend>
                    {accounts.map((a, i) =>
                        a.group !== g ? null : (
                            <div key={a.id} className="grid items-center gap-2 sm:grid-cols-[1fr_10rem]">
                                <Label htmlFor={`balances.${i}.amount`} className="font-normal">
                                    {a.name}
                                </Label>
                                <div>
                                    <Input
                                        id={`balances.${i}.amount`}
                                        inputMode="decimal"
                                        placeholder="0"
                                        value={form.data.balances[i].amount}
                                        onChange={(e) =>
                                            form.setData(
                                                'balances',
                                                form.data.balances.map((b, j) =>
                                                    j === i ? { ...b, amount: e.target.value.replace(/[^\d.,]/g, '') } : b,
                                                ),
                                            )
                                        }
                                    />
                                    <InputError message={errors[`balances.${i}.amount`]} />
                                </div>
                            </div>
                        ),
                    )}
                </fieldset>
            ))}
            {form.data.funds.length > 0 && (
                <fieldset className="space-y-2">
                    <legend className="text-sm font-semibold">Money given for a set purpose, not yet spent</legend>
                    {form.data.funds.map((f, i) => (
                        <div key={f.fund_id} className="grid items-center gap-2 sm:grid-cols-[1fr_10rem]">
                            <Label htmlFor={`funds.${i}.amount`} className="font-normal">
                                {funds.find((x) => x.id === f.fund_id)?.name}
                            </Label>
                            <div>
                                <Input
                                    id={`funds.${i}.amount`}
                                    inputMode="decimal"
                                    placeholder="0"
                                    value={f.amount}
                                    onChange={(e) =>
                                        form.setData(
                                            'funds',
                                            form.data.funds.map((x, j) => (j === i ? { ...x, amount: e.target.value.replace(/[^\d.,]/g, '') } : x)),
                                        )
                                    }
                                />
                                <InputError message={errors[`funds.${i}.amount`]} />
                            </div>
                        </div>
                    ))}
                </fieldset>
            )}
            <div className={`${panel} p-4 text-sm`}>
                <p>
                    We have {lkr(has, true)} and owe {lkr(owes, true)}
                    {restricted > 0 && `; ${lkr(restricted, true)} of it is for set purposes`}.
                </p>
                <p className="mt-1 font-semibold">General fund to start: {lkr(has - owes - restricted, true)}</p>
                <p className="text-muted-foreground mt-1 text-xs">
                    After you save it, the finance reviewer checks these figures against the bank statement and the cash counted, and signs off.
                </p>
            </div>
            <Button type="submit" disabled={form.processing}>
                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                Record the opening position
            </Button>
        </form>
    );
}

export default function AccountsSetup({
    can_keep,
    money_accounts,
    restricted_funds,
    kinds,
    holders,
    opening,
    opening_accounts,
    not_yet_in_books,
    today,
}: Props) {
    const [editing, setEditing] = useState<MoneyAccount | 'new' | null>(null);
    const [bringing, setBringing] = useState(false);
    const waiting = not_yet_in_books ? Object.values(not_yet_in_books).reduce((a, b) => a + b, 0) : 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Accounts setup" />
            <div className="space-y-10 p-4">
                <PageHeader title="Setting up the books" description="Money accounts, funds for set purposes, and where the books start." />
                <FlashMessage />

                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <SectionLabel>Money accounts</SectionLabel>
                        {can_keep && (
                            <Button size="sm" variant="outline" onClick={() => setEditing('new')}>
                                <Plus className="size-4" />
                                Add
                            </Button>
                        )}
                    </div>
                    <div className={`${panel} overflow-x-auto`}>
                        <table className="w-full text-sm">
                            <tbody>
                                {money_accounts.map((a) => (
                                    <tr key={a.id} className={`border-t first:border-t-0 ${a.active ? '' : 'text-muted-foreground'}`}>
                                        <td className="px-4 py-2">
                                            <span className="font-medium">{a.name}</span>
                                            <span className="text-muted-foreground block text-xs">
                                                {a.kind_label}
                                                {a.holder && ` · held by ${a.holder}`}
                                                {a.details && ` · ${a.details}`}
                                                {!a.active && ' · no longer used'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-2 text-right">
                                            {can_keep && (
                                                <Button size="sm" variant="ghost" onClick={() => setEditing(a)}>
                                                    Edit
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="space-y-3">
                    <SectionLabel>Funds for set purposes</SectionLabel>
                    <p className="text-muted-foreground max-w-2xl text-sm">
                        Money given for one purpose, such as a building fund, is kept apart and may only be spent on it. Each event gets its own fund
                        automatically, the first time money is received or paid for it.
                    </p>
                    {restricted_funds.length > 0 && (
                        <ul className={`${panel} divide-y text-sm`}>
                            {restricted_funds.map((f) => (
                                <li
                                    key={f.id}
                                    className={`flex items-center justify-between gap-3 px-4 py-2.5 ${f.closed ? 'text-muted-foreground' : ''}`}
                                >
                                    <span>
                                        <span className="font-medium">{f.name}</span>
                                        {f.description && <span className="text-muted-foreground block text-xs">{f.description}</span>}
                                    </span>
                                    {f.closed && <Status tone="neutral">Closed</Status>}
                                </li>
                            ))}
                        </ul>
                    )}
                    {can_keep && <RestrictedFundForm />}
                </section>

                <section className="space-y-3">
                    <SectionLabel>Opening position</SectionLabel>
                    {opening ? (
                        <div className={`${panel} max-w-2xl space-y-2 p-4 text-sm`}>
                            <div className="flex flex-wrap items-center gap-2">
                                <p>
                                    The books start on <span className="font-medium">{formatDate(opening.opens_on)}</span> with{' '}
                                    <Link href={route('admin.accounts.entries.show', opening.id)} className="font-medium underline">
                                        {opening.number}
                                    </Link>
                                    .
                                </p>
                                {opening.signed_off ? (
                                    <Status tone="done">Signed off</Status>
                                ) : (
                                    <Status tone="waiting">Waiting for the finance reviewer</Status>
                                )}
                            </div>
                            <p className="text-muted-foreground text-xs">
                                To correct it, reverse it before anything else is entered, and record it again.
                            </p>
                        </div>
                    ) : can_keep ? (
                        <OpeningForm accounts={opening_accounts} funds={restricted_funds} today={today} />
                    ) : (
                        <Empty>The treasurer has not recorded the opening position yet.</Empty>
                    )}
                </section>

                {not_yet_in_books && (
                    <section className="space-y-3">
                        <SectionLabel>Money recorded elsewhere in the platform</SectionLabel>
                        <p className="text-muted-foreground max-w-2xl text-sm">
                            Fees, contributions, ticket sales and verified event expenses are entered in the books as they are recorded. Those
                            recorded before that, since the books opened, are brought in here. Nobody noted which cash or bank they went to, so they
                            go to To be placed (online sales to the payment provider); then move them to where they really are with Move money.
                        </p>
                        {waiting === 0 ? (
                            <Notice tone="done">Everything since the books opened is in them.</Notice>
                        ) : (
                            <Notice
                                actions={
                                    can_keep && (
                                        <Button
                                            size="sm"
                                            disabled={bringing}
                                            onClick={() =>
                                                router.post(
                                                    route('admin.accounts.backfill'),
                                                    {},
                                                    { preserveScroll: true, onStart: () => setBringing(true), onFinish: () => setBringing(false) },
                                                )
                                            }
                                        >
                                            {bringing && <LoaderCircle className="size-4 animate-spin" />}
                                            Bring them in
                                        </Button>
                                    )
                                }
                            >
                                Not yet in the books: {not_yet_in_books.fees} fees, {not_yet_in_books.contributions} contributions,{' '}
                                {not_yet_in_books.ticket_sales} ticket sales, {not_yet_in_books.expenses} expenses.
                            </Notice>
                        )}
                    </section>
                )}

                {editing && (
                    <MoneyAccountDialog
                        account={editing === 'new' ? null : editing}
                        kinds={kinds}
                        holders={holders}
                        onClose={() => setEditing(null)}
                    />
                )}
            </div>
        </AppLayout>
    );
}
