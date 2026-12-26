import { Empty, MoneyTile, Notice, PageHeader, panel, Tiles } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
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
                <PageHeader
                    title={`${event.name}: the event's fund`}
                    description={`${new Date(event.starts_at).toLocaleDateString('en-GB', { dateStyle: 'long' })} · ${event.status_label}${fund?.closed ? ' · fund closed' : ''}`}
                >
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('admin.events.money', event.id)}>Event money</Link>
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <a href={route('admin.accounts.events.pdf', event.id)} target="_blank" rel="noreferrer">
                            <FileDown className="size-4" />
                            PDF
                        </a>
                    </Button>
                </PageHeader>

                <Tiles count={3}>
                    <MoneyTile label="Money in" cents={book.total_in_cents} />
                    <MoneyTile label="Money out" cents={book.total_out_cents} />
                    <MoneyTile
                        label={book.balance_cents >= 0 ? 'Surplus so far' : 'Deficit so far'}
                        cents={Math.abs(book.balance_cents)}
                        tone={book.balance_cents < 0 ? 'attention' : 'default'}
                        detail={book.balance_cents < 0 ? 'The general fund covers a deficit' : undefined}
                    />
                </Tiles>

                {differs && (
                    <Notice>
                        The event's own statement shows {event_statement.result_cents >= 0 ? 'a surplus' : 'a deficit'} of{' '}
                        <span className="font-medium whitespace-nowrap">{lkr(Math.abs(event_statement.result_cents))}</span>. The difference is money
                        not yet in the books: ticket sales not yet handed over, or expenses entered on the event but not yet paid.
                    </Notice>
                )}

                {fund === null ? (
                    <Empty>Nothing has been received or paid for this event in the books yet.</Empty>
                ) : (
                    <>
                        <div className="grid gap-6 lg:grid-cols-2">
                            {[
                                ['Income', income],
                                ['Spending', spending],
                            ].map(([title, rows]) => (
                                <section key={title as string} className="space-y-3">
                                    <SectionLabel>{title as string}</SectionLabel>
                                    <div className={panel}>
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
                                                        <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(a.cents, true)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </section>
                            ))}
                        </div>

                        <section className="space-y-3">
                            <SectionLabel>Every entry</SectionLabel>
                            <div className={`${panel} overflow-x-auto`}>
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
                                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                                    {r.in_cents > 0 ? lkr(r.in_cents, true) : ''}
                                                </td>
                                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                                    {r.out_cents > 0 ? lkr(r.out_cents, true) : ''}
                                                </td>
                                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(r.balance_cents, true)}</td>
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
