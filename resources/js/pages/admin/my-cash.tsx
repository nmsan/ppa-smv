import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary, { focusFirstError } from '@/components/domain/form-error-summary';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Handover {
    id: string;
    from: string;
    to: string;
    amount_cents: number;
    handed_on: string;
    note: string | null;
    started_by: string | null;
    status?: 'confirmed' | 'cancelled';
    entry_number?: string | null;
}

interface Props {
    books_open: boolean;
    accounts: { id: string; name: string; balance_cents: number; pending_out_cents: number; held_too_long_cents: number }[];
    hand_to: { id: string; name: string; kind: string }[];
    waiting_for_me: Handover[];
    started_by_me: Handover[];
    recent: Handover[];
    days: number;
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'My cash', href: '/admin/my-cash' }];
const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm';

function HandOver({ accounts, handTo, today }: { accounts: Props['accounts']; handTo: Props['hand_to']; today: string }) {
    const form = useForm({ from_account_id: accounts[0]?.id ?? '', to_account_id: '', amount: '', handed_on: today, note: '' });
    const from = accounts.find((a) => a.id === form.data.from_account_id);
    const free = from ? from.balance_cents - from.pending_out_cents : 0;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.my-cash.handovers.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset('amount', 'note'),
            onError: focusFirstError,
        });
    };

    return (
        <form onSubmit={submit} className="admin-panel max-w-2xl space-y-4 rounded-lg border p-4" noValidate>
            <h2 className="text-sm font-semibold">Hand cash over</h2>
            <p className="text-muted-foreground text-sm">
                Note it here when you give cash to the treasurer or another holder, or bank it. It moves in the books once they confirm they received
                it.
            </p>
            <FormErrorSummary errors={form.errors} action="noted" />
            <div className="grid gap-4 sm:grid-cols-2">
                {accounts.length > 1 && (
                    <div className="grid gap-2">
                        <Label htmlFor="from_account_id">From</Label>
                        <select
                            id="from_account_id"
                            className={selectClass}
                            value={form.data.from_account_id}
                            onChange={(e) => form.setData('from_account_id', e.target.value)}
                        >
                            {accounts.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                <div className="grid gap-2">
                    <Label htmlFor="to_account_id">To</Label>
                    <select
                        id="to_account_id"
                        className={selectClass}
                        value={form.data.to_account_id}
                        onChange={(e) => form.setData('to_account_id', e.target.value)}
                    >
                        <option value="">Choose…</option>
                        {handTo.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.kind === 'bank' ? `Banked: ${a.name}` : a.name}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.to_account_id} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="amount">Amount (LKR)</Label>
                    <Input
                        id="amount"
                        inputMode="decimal"
                        value={form.data.amount}
                        onChange={(e) => form.setData('amount', e.target.value.replace(/[^\d.,]/g, ''))}
                    />
                    <p className="text-muted-foreground text-xs">Up to {lkr(Math.max(0, free), true)}.</p>
                    <InputError message={form.errors.amount} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="handed_on">Date</Label>
                    <Input
                        id="handed_on"
                        type="date"
                        max={today}
                        value={form.data.handed_on}
                        onChange={(e) => form.setData('handed_on', e.target.value)}
                    />
                    <InputError message={form.errors.handed_on} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="note">Note</Label>
                    <Input
                        id="note"
                        placeholder="e.g. deposit slip no."
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                </div>
            </div>
            <Button type="submit" disabled={form.processing}>
                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                Note the handover
            </Button>
        </form>
    );
}

function HandoverTable({ rows, actions }: { rows: Handover[]; actions?: (h: Handover) => React.ReactNode }) {
    return (
        <div className="admin-panel overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <tbody>
                    {rows.map((h) => (
                        <tr key={h.id} className="border-t first:border-t-0">
                            <td className="px-4 py-2">
                                {h.from} → {h.to}
                                <span className="text-muted-foreground block text-xs">
                                    {formatDate(h.handed_on)}
                                    {h.started_by && ` · noted by ${h.started_by}`}
                                    {h.note && ` · ${h.note}`}
                                    {h.status === 'confirmed' && ` · received${h.entry_number ? ` (${h.entry_number})` : ''}`}
                                    {h.status === 'cancelled' && ' · cancelled'}
                                </span>
                            </td>
                            <td className="px-4 py-2 text-right tabular-nums">{lkr(h.amount_cents, true)}</td>
                            {actions && <td className="px-4 py-2 text-right whitespace-nowrap">{actions(h)}</td>}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** The association's cash a person holds, and handing it over. */
export default function MyCash({ books_open, accounts, hand_to, waiting_for_me, started_by_me, recent, days, today }: Props) {
    const [busy, setBusy] = useState<string | null>(null);
    const act = (url: string, id: string) =>
        router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(id), onFinish: () => setBusy(null) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="My cash" />
            <div className="space-y-8 p-4">
                <HeadingSmall
                    title="My cash"
                    description="The association's money you are holding: from ticket sales, fees or donations you took in cash."
                />
                <FlashMessage />

                {!books_open || accounts.length === 0 ? (
                    <p className="text-muted-foreground text-sm">You are not holding any of the association's cash.</p>
                ) : (
                    <>
                        <div className="grid gap-4 sm:grid-cols-3">
                            {accounts.map((a) => (
                                <div key={a.id} className="admin-panel rounded-lg border p-4">
                                    <p className="text-muted-foreground text-xs">{a.name}</p>
                                    <p className="text-xl font-semibold tabular-nums">{lkr(a.balance_cents, true)}</p>
                                    {a.pending_out_cents > 0 && (
                                        <p className="text-muted-foreground text-xs">
                                            {lkr(a.pending_out_cents, true)} handed over, not yet confirmed
                                        </p>
                                    )}
                                    {a.held_too_long_cents > 0 && (
                                        <p className="text-xs font-medium text-amber-700 dark:text-amber-400">
                                            {lkr(a.held_too_long_cents, true)} held more than {days} days: hand it over or bank it.
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                        {accounts.some((a) => a.balance_cents - a.pending_out_cents > 0) && (
                            <HandOver accounts={accounts} handTo={hand_to} today={today} />
                        )}
                    </>
                )}

                {waiting_for_me.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-semibold">Waiting for you to confirm</h2>
                        <HandoverTable
                            rows={waiting_for_me}
                            actions={(h) => (
                                <>
                                    <Button
                                        size="sm"
                                        disabled={busy === h.id}
                                        onClick={() => act(route('admin.my-cash.handovers.confirm', h.id), h.id)}
                                    >
                                        Received
                                    </Button>{' '}
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        disabled={busy === h.id}
                                        onClick={() => act(route('admin.my-cash.handovers.cancel', h.id), h.id)}
                                    >
                                        Not received
                                    </Button>
                                </>
                            )}
                        />
                    </section>
                )}

                {started_by_me.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-semibold">Handed over, waiting for the receiver</h2>
                        <HandoverTable
                            rows={started_by_me}
                            actions={(h) => (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    disabled={busy === h.id}
                                    onClick={() => act(route('admin.my-cash.handovers.cancel', h.id), h.id)}
                                >
                                    Cancel
                                </Button>
                            )}
                        />
                    </section>
                )}

                {recent.length > 0 && (
                    <section className="space-y-3">
                        <h2 className="text-sm font-semibold">Earlier handovers</h2>
                        <HandoverTable rows={recent} />
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
