import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { type BookRow, formatDate } from '@/types/accounts';
import { Head, Link } from '@inertiajs/react';
import { FileDown } from 'lucide-react';

interface Props {
    event: { id: string; name: string; starts_at: string; status: string; status_label: string };
    fund: { id: string; name: string; closed: boolean } | null;
    book: {
        rows: BookRow[];
        total_in_cents: number;
        total_out_cents: number;
        balance_cents: number;
        by_account: { account: string; group: string; cents: number }[];
    };
    event_statement: { income_cents: number; expenses_cents: number; result_cents: number };
    can_see_books: boolean;
}

/** An event's money as the books see it, beside what the event's own statement says. */
export default function EventFund({ event, fund, book, event_statement, can_see_books }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        can_see_books ? { title: 'Accounts', href: '/admin/accounts' } : { title: 'Events', href: '/admin/events' },
        { title: event.name, href: route('admin.accounts.events.show', event.id) },
    ];
    const income = book.by_account.filter((a) => a.group !== 'expenditure');
    const spending = book.by_account.filter((a) => a.group === 'expenditure');
    const differs = book.balance_cents !== event_statement.result_cents;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${event.name} · fund`} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <HeadingSmall
                        title={`${event.name}: the event's fund`}
                        description={`${new Date(event.starts_at).toLocaleDateString('en-GB', { dateStyle: 'long' })} · ${event.status_label}${fund?.closed ? ' · fund closed' : ''}`}
                    />
                    <div className="flex gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('admin.events.money', event.id)}>Event money</Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('admin.accounts.events.pdf', event.id)} target="_blank" rel="noreferrer">
                                <FileDown className="size-4" />
                                PDF
                            </a>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    {[
                        ['Money in', book.total_in_cents],
                        ['Money out', book.total_out_cents],
                        [book.balance_cents >= 0 ? 'Surplus so far' : 'Deficit so far', Math.abs(book.balance_cents)],
                    ].map(([label, cents]) => (
                        <div key={label as string} className="admin-panel rounded-lg border p-4">
                            <p className="text-muted-foreground text-xs">{label}</p>
                            <p className="text-xl font-semibold tabular-nums">{lkr(cents as number)}</p>
                        </div>
                    ))}
                </div>

                {differs && (
                    <p className="rounded-md border border-amber-300 p-3 text-sm">
                        The event's own statement shows {event_statement.result_cents >= 0 ? 'a surplus' : 'a deficit'} of{' '}
                        {lkr(Math.abs(event_statement.result_cents))}. The difference is money not yet in the books: ticket sales not yet handed over,
                        or expenses entered on the event but not yet paid.
                    </p>
                )}

                {fund === null ? (
                    <p className="text-muted-foreground text-sm">Nothing has been received or paid for this event in the books yet.</p>
                ) : (
                    <>
                        <div className="grid gap-6 lg:grid-cols-2">
                            {[
                                ['Income', income],
                                ['Spending', spending],
                            ].map(([title, rows]) => (
                                <section key={title as string} className="space-y-2">
                                    <h2 className="text-sm font-semibold">{title as string}</h2>
                                    <div className="admin-panel rounded-lg border">
                                        <table className="w-full text-sm">
                                            <tbody>
                                                {(rows as typeof income).length === 0 && (
                                                    <tr>
                                                        <td className="text-muted-foreground px-4 py-2">None yet</td>
                                                    </tr>
                                                )}
                                                {(rows as typeof income).map((a) => (
                                                    <tr key={a.account} className="border-t first:border-t-0">
                                                        <td className="px-4 py-2">{a.account}</td>
                                                        <td className="px-4 py-2 text-right tabular-nums">{lkr(a.cents, true)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            ))}
                        </div>

                        <section className="space-y-2">
                            <h2 className="text-sm font-semibold">Every entry</h2>
                            <div className="admin-panel overflow-x-auto rounded-lg border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left">
                                        <tr>
                                            <th className="px-4 py-2 font-medium">Date</th>
                                            <th className="px-4 py-2 font-medium">No.</th>
                                            <th className="px-4 py-2 font-medium">Description</th>
                                            <th className="px-4 py-2 font-medium">Through</th>
                                            <th className="px-4 py-2 text-right font-medium">In</th>
                                            <th className="px-4 py-2 text-right font-medium">Out</th>
                                            <th className="px-4 py-2 text-right font-medium">Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {book.rows.map((r) => (
                                            <tr key={r.id} className={`border-t ${r.reversed || r.is_reversal ? 'text-muted-foreground' : ''}`}>
                                                <td className="px-4 py-2 whitespace-nowrap">{formatDate(r.entered_on)}</td>
                                                <td className="px-4 py-2 whitespace-nowrap">
                                                    {can_see_books ? (
                                                        <Link href={route('admin.accounts.entries.show', r.id)} className="hover:underline">
                                                            {r.number}
                                                        </Link>
                                                    ) : (
                                                        r.number
                                                    )}
                                                </td>
                                                <td className="px-4 py-2">
                                                    {r.description}
                                                    {r.counterparty && <span className="text-muted-foreground"> · {r.counterparty}</span>}
                                                </td>
                                                <td className="px-4 py-2">{r.via ?? '–'}</td>
                                                <td className="px-4 py-2 text-right tabular-nums">{r.in_cents > 0 ? lkr(r.in_cents, true) : ''}</td>
                                                <td className="px-4 py-2 text-right tabular-nums">{r.out_cents > 0 ? lkr(r.out_cents, true) : ''}</td>
                                                <td className="px-4 py-2 text-right tabular-nums">{lkr(r.balance_cents, true)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
