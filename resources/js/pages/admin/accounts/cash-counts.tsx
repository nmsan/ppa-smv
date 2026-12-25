import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary, { focusFirstError } from '@/components/domain/form-error-summary';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface Props {
    can: { keep: boolean; sign_off: boolean };
    accounts: { id: string; name: string; holder: string | null; balance_cents: number; last_counted_on: string | null }[];
    counts: {
        id: string;
        account: string;
        counted_on: string;
        counted_cents: number;
        book_cents: number;
        difference_cents: number;
        witness: string;
        note: string | null;
        counted_by: string | null;
        counted_by_me: boolean;
        entry_id: string | null;
        entry_number: string | null;
        signed_off_by: string | null;
        needs_sign_off: boolean;
    }[];
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Cash counts', href: '/admin/accounts/cash-counts' },
];
const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm';

function CountForm({ accounts, today }: { accounts: Props['accounts']; today: string }) {
    const form = useForm({ account_id: accounts[0]?.id ?? '', counted_on: today, counted: '', witness: '', note: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.cash-counts.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset('counted', 'witness', 'note'),
            onError: focusFirstError,
        });
    };

    return (
        <form onSubmit={submit} className="admin-panel max-w-2xl space-y-4 rounded-lg border p-4" noValidate>
            <h2 className="text-sm font-semibold">Count cash</h2>
            <FormErrorSummary errors={form.errors} action="recorded" />
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="account_id">Cash</Label>
                    <select
                        id="account_id"
                        className={selectClass}
                        value={form.data.account_id}
                        onChange={(e) => form.setData('account_id', e.target.value)}
                    >
                        {accounts.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name} (books: {lkr(a.balance_cents, true)})
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.account_id} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="counted_on">Date</Label>
                    <Input
                        id="counted_on"
                        type="date"
                        max={today}
                        value={form.data.counted_on}
                        onChange={(e) => form.setData('counted_on', e.target.value)}
                    />
                    <InputError message={form.errors.counted_on} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="counted">Counted (LKR)</Label>
                    <Input
                        id="counted"
                        inputMode="decimal"
                        value={form.data.counted}
                        onChange={(e) => form.setData('counted', e.target.value.replace(/[^\d.,]/g, ''))}
                    />
                    <InputError message={form.errors.counted} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="witness">Witnessed by</Label>
                    <Input id="witness" value={form.data.witness} onChange={(e) => form.setData('witness', e.target.value)} />
                    <InputError message={form.errors.witness} />
                </div>
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor="note">Note (optional)</Label>
                    <Input id="note" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                </div>
            </div>
            <Button type="submit" disabled={form.processing}>
                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                Record the count
            </Button>
        </form>
    );
}

/** Cash counted against the books, with a witness. A difference goes to Cash over/short and is signed off by the reviewer. */
export default function CashCounts({ can, accounts, counts, today }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Cash counts" />
            <div className="space-y-8 p-4">
                <HeadingSmall
                    title="Cash counts"
                    description="Count the cash with a witness. If it differs from the books, the difference is entered at once and the finance reviewer signs it off."
                />
                <FlashMessage />
                {can.keep && accounts.length > 0 && <CountForm accounts={accounts} today={today} />}

                <section className="space-y-3">
                    <h2 className="text-sm font-semibold">Counts</h2>
                    {counts.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No cash has been counted yet.</p>
                    ) : (
                        <div className="admin-panel overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Cash</th>
                                        <th className="px-3 py-2 text-right font-medium">Counted</th>
                                        <th className="px-3 py-2 text-right font-medium">Books</th>
                                        <th className="px-3 py-2 text-right font-medium">Difference</th>
                                        <th className="px-3 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {counts.map((c) => (
                                        <tr key={c.id} className="border-t align-top">
                                            <td className="px-3 py-2">
                                                {c.account}
                                                <span className="text-muted-foreground block text-xs">
                                                    {formatDate(c.counted_on)} · by {c.counted_by ?? 'someone'}, witnessed by {c.witness}
                                                    {c.note && ` · ${c.note}`}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">{lkr(c.counted_cents, true)}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">{lkr(c.book_cents, true)}</td>
                                            <td
                                                className={cn(
                                                    'px-3 py-2 text-right tabular-nums',
                                                    c.difference_cents !== 0 && 'font-medium text-amber-700 dark:text-amber-400',
                                                )}
                                            >
                                                {c.difference_cents === 0
                                                    ? 'Agreed'
                                                    : `${lkr(Math.abs(c.difference_cents), true)} ${c.difference_cents > 0 ? 'over' : 'short'}`}
                                                {c.entry_id && (
                                                    <Link href={route('admin.accounts.entries.show', c.entry_id)} className="block text-xs underline">
                                                        {c.entry_number}
                                                    </Link>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-right text-xs whitespace-nowrap">
                                                {c.signed_off_by ? (
                                                    `Signed off by ${c.signed_off_by}`
                                                ) : c.needs_sign_off && can.sign_off && !c.counted_by_me ? (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            router.post(
                                                                route('admin.accounts.cash-counts.sign-off', c.id),
                                                                {},
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                    >
                                                        Sign off
                                                    </Button>
                                                ) : c.needs_sign_off ? (
                                                    'Waiting for sign-off'
                                                ) : null}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
