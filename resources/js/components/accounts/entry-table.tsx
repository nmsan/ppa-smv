import { lkr } from '@/lib/money';
import { type EntrySummary, formatDate } from '@/types/accounts';
import { Link } from '@inertiajs/react';

/** A list of entries; a reversed one is struck through, and its reversal sits beside it. */
export default function EntryTable({ entries }: { entries: EntrySummary[] }) {
    return (
        <div className="admin-panel overflow-x-auto rounded-lg border">
            <table className="w-full text-sm">
                <thead className="bg-muted/50 text-left">
                    <tr>
                        <th className="px-4 py-2 font-medium">Date</th>
                        <th className="px-4 py-2 font-medium">No.</th>
                        <th className="px-4 py-2 font-medium">What</th>
                        <th className="px-4 py-2 text-right font-medium">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    {entries.map((e) => (
                        <tr key={e.id} className={`border-t ${e.reversed ? 'text-muted-foreground line-through' : ''}`}>
                            <td className="px-4 py-2 whitespace-nowrap">{formatDate(e.entered_on)}</td>
                            <td className="px-4 py-2 whitespace-nowrap">
                                <Link href={route('admin.accounts.entries.show', e.id)} className="font-medium hover:underline">
                                    {e.number}
                                </Link>
                            </td>
                            <td className="px-4 py-2">
                                {e.description}
                                <span className="text-muted-foreground block text-xs">
                                    {e.kind_label}
                                    {e.counterparty && ` · ${e.counterparty}`}
                                </span>
                            </td>
                            <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(e.amount_cents, true)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
