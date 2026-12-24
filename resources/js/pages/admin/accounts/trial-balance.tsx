import HeadingSmall from '@/components/heading-small';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    as_of: string;
    month: string;
    rows: { id: string; name: string; group: string; group_label: string; debit_cents: number; credit_cents: number }[];
    total_debit_cents: number;
    total_credit_cents: number;
    balanced: boolean;
    funds: { id: string; name: string; kind_label: string; balance_cents: number }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Trial balance', href: '/admin/accounts/trial-balance' },
];

/** Every account's balance at a month end. The two columns are equal because every entry balances. */
export default function TrialBalance({ as_of, month, rows, total_debit_cents, total_credit_cents, balanced, funds }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Trial balance" />
            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <HeadingSmall title="Trial balance" description={`At the end of ${formatDate(as_of)}`} />
                    <input
                        type="month"
                        aria-label="Month"
                        className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                        value={month}
                        onChange={(e) => e.target.value && router.get(route('admin.accounts.trial-balance', { month: e.target.value }))}
                    />
                </div>

                <div className="admin-panel overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">Account</th>
                                <th className="px-4 py-2 font-medium">Group</th>
                                <th className="px-4 py-2 text-right font-medium">Debit</th>
                                <th className="px-4 py-2 text-right font-medium">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground px-4 py-2">
                                        Nothing in the books by this date.
                                    </td>
                                </tr>
                            )}
                            {rows.map((r) => (
                                <tr key={r.id} className="border-t">
                                    <td className="px-4 py-2">
                                        <Link href={route('admin.accounts.books.show', { account: r.id, month })} className="hover:underline">
                                            {r.name}
                                        </Link>
                                    </td>
                                    <td className="text-muted-foreground px-4 py-2">{r.group_label}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{r.debit_cents > 0 ? lkr(r.debit_cents, true) : ''}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{r.credit_cents > 0 ? lkr(r.credit_cents, true) : ''}</td>
                                </tr>
                            ))}
                            <tr className="bg-muted/50 border-t font-semibold">
                                <td className="px-4 py-2" colSpan={2}>
                                    Totals {balanced ? '· they agree' : '· they do not agree; tell the developer'}
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">{lkr(total_debit_cents, true)}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{lkr(total_credit_cents, true)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {funds.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="text-sm font-semibold">The fund balances, by fund</h2>
                        <div className="admin-panel rounded-lg border">
                            <table className="w-full text-sm">
                                <tbody>
                                    {funds.map((f) => (
                                        <tr key={f.id} className="border-t first:border-t-0">
                                            <td className="px-4 py-2">
                                                {f.name}
                                                <span className="text-muted-foreground text-xs"> · {f.kind_label}</span>
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">{lkr(f.balance_cents, true)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
