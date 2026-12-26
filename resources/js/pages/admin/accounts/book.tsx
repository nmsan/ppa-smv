import { MoneyTile, PageHeader, panel, Tiles } from '@/components/admin/page-parts';
import FlashMessage from '@/components/domain/flash-message';
import { Button } from '@/components/ui/button';
import { MonthPicker } from '@/components/ui/date-picker';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { type BookRow, formatDate } from '@/types/accounts';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, FileDown } from 'lucide-react';

interface Props {
    account: { id: string; name: string; group: string; group_label: string; is_money: boolean };
    month: { value: string; label: string; previous: string; next: string | null };
    book: { brought_down_cents: number; rows: BookRow[]; total_in_cents: number; total_out_cents: number; carried_down_cents: number };
    money_accounts: { id: string; name: string }[];
}

/** One account month by month, laid out as the treasurer's sheet was: b/d, the month's lines with a running balance, c/d. */
export default function AccountBook({ account, month, book, money_accounts }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Accounts', href: '/admin/accounts' },
        { title: account.name, href: route('admin.accounts.books.show', { account: account.id, month: month.value }) },
    ];
    const inLabel = account.is_money ? 'Received' : 'Debit';
    const outLabel = account.is_money ? 'Paid' : 'Credit';
    const go = (m: string) => router.get(route('admin.accounts.books.show', { account: account.id, month: m }), {}, { preserveScroll: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${account.name} · ${month.label}`} />
            <div className="space-y-6 p-4">
                <PageHeader
                    title={account.name}
                    description={`${account.is_money ? 'Cash book' : `Ledger · ${account.group_label}`} · ${month.label}`}
                >
                    {account.is_money && money_accounts.length > 1 && (
                        <select
                            aria-label="Account"
                            className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                            value={account.id}
                            onChange={(e) => router.get(route('admin.accounts.books.show', { account: e.target.value, month: month.value }))}
                        >
                            {money_accounts.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                        </select>
                    )}
                    <div className="flex items-center" role="group" aria-label="Month">
                        <Button
                            variant="outline"
                            size="icon"
                            className="rounded-r-none"
                            aria-label="Previous month"
                            onClick={() => go(month.previous)}
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <MonthPicker
                            aria-label="Month"
                            className="h-9 rounded-none border-x-0"
                            value={month.value}
                            max={month.next ? undefined : month.value}
                            onChange={go}
                        />
                        <Button
                            variant="outline"
                            size="icon"
                            className="rounded-l-none"
                            aria-label="Next month"
                            disabled={!month.next}
                            onClick={() => month.next && go(month.next)}
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <a href={route('admin.accounts.books.pdf', { account: account.id, month: month.value })} target="_blank" rel="noreferrer">
                            <FileDown className="size-4" />
                            PDF
                        </a>
                    </Button>
                </PageHeader>
                <FlashMessage />

                <Tiles>
                    <MoneyTile label="Brought down" cents={book.brought_down_cents} detail={`At the start of ${month.label}`} />
                    <MoneyTile label={inLabel} cents={book.total_in_cents} detail={`In ${month.label}`} />
                    <MoneyTile label={outLabel} cents={book.total_out_cents} detail={`In ${month.label}`} />
                    <MoneyTile
                        label="Carried down"
                        cents={book.carried_down_cents}
                        detail={`${book.rows.length} ${book.rows.length === 1 ? 'entry' : 'entries'} this month`}
                        tone={account.is_money && book.carried_down_cents < 0 ? 'attention' : 'default'}
                    />
                </Tiles>

                <div className={`${panel} overflow-x-auto`}>
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">Date</th>
                                <th className="px-4 py-2 font-medium">No.</th>
                                <th className="px-4 py-2 font-medium">Description</th>
                                <th className="px-4 py-2 text-right font-medium">{inLabel}</th>
                                <th className="px-4 py-2 text-right font-medium">{outLabel}</th>
                                <th className="px-4 py-2 text-right font-medium">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr className="border-t italic">
                                <td className="px-4 py-2" colSpan={5}>
                                    Balance brought down
                                </td>
                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(book.brought_down_cents, true)}</td>
                            </tr>
                            {book.rows.length === 0 && (
                                <tr className="border-t">
                                    <td colSpan={6} className="text-muted-foreground px-4 py-2">
                                        Nothing entered this month.
                                    </td>
                                </tr>
                            )}
                            {book.rows.map((r) => (
                                <tr key={r.id} className={`border-t ${r.reversed || r.is_reversal ? 'text-muted-foreground' : ''}`}>
                                    <td className="px-4 py-2 whitespace-nowrap">{formatDate(r.entered_on)}</td>
                                    <td className="px-4 py-2 whitespace-nowrap">
                                        <Link href={route('admin.accounts.entries.show', r.id)} className="hover:underline">
                                            {r.number}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-2">
                                        {r.description}
                                        {r.counterparty && <span className="text-muted-foreground"> · {r.counterparty}</span>}
                                        {r.reversed && <span className="text-muted-foreground text-xs"> (reversed)</span>}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                        {r.in_cents > 0 ? lkr(r.in_cents, true) : ''}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                        {r.out_cents > 0 ? lkr(r.out_cents, true) : ''}
                                    </td>
                                    <td
                                        className={`px-4 py-2 text-right whitespace-nowrap tabular-nums ${r.balance_cents < 0 ? 'text-destructive' : ''}`}
                                    >
                                        {lkr(r.balance_cents, true)}
                                    </td>
                                </tr>
                            ))}
                            <tr className="bg-muted/50 border-t font-semibold">
                                <td className="px-4 py-2" colSpan={3}>
                                    Totals
                                </td>
                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(book.total_in_cents, true)}</td>
                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(book.total_out_cents, true)}</td>
                                <td />
                            </tr>
                            <tr className="border-t italic">
                                <td className="px-4 py-2" colSpan={5}>
                                    Balance carried down
                                </td>
                                <td className="px-4 py-2 text-right font-semibold whitespace-nowrap tabular-nums">
                                    {lkr(book.carried_down_cents, true)}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
