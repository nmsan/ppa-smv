import { Notice, PageHeader, panel, Status } from '@/components/admin/page-parts';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { type EntrySummary, formatDate } from '@/types/accounts';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileDown, Paperclip, Undo2 } from 'lucide-react';
import { useState } from 'react';

interface Line {
    account: string;
    account_id: string;
    group: string;
    fund: string | null;
    event_id: string | null;
    debit_cents: number;
    credit_cents: number;
    memo: string | null;
    source: { kind: string; label: string; event_id: string } | null;
}

interface Props {
    entry: EntrySummary & {
        reference: string | null;
        cheque_number: string | null;
        paper_receipt_number: string | null;
        has_evidence: boolean;
        no_evidence_reason: string | null;
        entered_by: string | null;
        entered_at: string;
        signed_off_at: string | null;
        signed_off_by: string | null;
        reverses: { id: string; number: string } | null;
        reversal: { id: string; number: string } | null;
        lines: Line[];
    };
    can: { reverse: boolean; sign_off: boolean; receipt: boolean };
}

export default function JournalEntryPage({ entry, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Accounts', href: '/admin/accounts' },
        { title: entry.number, href: route('admin.accounts.entries.show', entry.id) },
    ];
    const [reversing, setReversing] = useState(false);
    const [signing, setSigning] = useState(false);
    const form = useForm({ reason: '' });
    const debits = entry.lines.reduce((s, l) => s + l.debit_cents, 0);
    const credits = entry.lines.reduce((s, l) => s + l.credit_cents, 0);

    const facts: [string, string | null][] = [
        ['Date', formatDate(entry.entered_on)],
        ['Kind', entry.kind_label],
        [entry.kind === 'payment' ? 'Paid to' : 'From', entry.counterparty],
        ['Reference', entry.reference],
        ['Cheque no.', entry.cheque_number],
        ['Paper receipt no.', entry.paper_receipt_number],
        ['No bill because', entry.no_evidence_reason],
        [
            'Entered by',
            entry.entered_by &&
                `${entry.entered_by}, ${new Date(entry.entered_at).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' })}`,
        ],
        [
            'Signed off',
            entry.signed_off_by && `${entry.signed_off_by}, ${new Date(entry.signed_off_at!).toLocaleDateString('en-GB', { dateStyle: 'medium' })}`,
        ],
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={entry.number} />
            <div className="max-w-4xl space-y-6 p-4">
                <PageHeader title={`${entry.number} · ${entry.description}`} description={entry.kind_label}>
                    {entry.has_evidence && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('admin.accounts.entries.evidence', entry.id)} target="_blank" rel="noreferrer">
                                <Paperclip className="size-4" />
                                Bill
                            </a>
                        </Button>
                    )}
                    {can.receipt && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('admin.accounts.entries.receipt', entry.id)} target="_blank" rel="noreferrer">
                                <FileDown className="size-4" />
                                Official receipt
                            </a>
                        </Button>
                    )}
                    {can.sign_off && (
                        <Button
                            size="sm"
                            disabled={signing}
                            onClick={() =>
                                router.post(
                                    route('admin.accounts.entries.sign-off', entry.id),
                                    {},
                                    { preserveScroll: true, onStart: () => setSigning(true), onFinish: () => setSigning(false) },
                                )
                            }
                        >
                            Sign off
                        </Button>
                    )}
                    {can.reverse && (
                        <Button variant="outline" size="sm" onClick={() => setReversing(true)}>
                            <Undo2 className="size-4" />
                            Reverse
                        </Button>
                    )}
                </PageHeader>
                <FlashMessage />

                {entry.reversal && (
                    <Notice icon={Undo2}>
                        Reversed by{' '}
                        <Link href={route('admin.accounts.entries.show', entry.reversal.id)} className="font-medium underline">
                            {entry.reversal.number}
                        </Link>
                        . It no longer counts; both stay in the books.
                    </Notice>
                )}
                {entry.reverses && (
                    <Notice tone="info" icon={Undo2}>
                        This reverses{' '}
                        <Link href={route('admin.accounts.entries.show', entry.reverses.id)} className="font-medium underline">
                            {entry.reverses.number}
                        </Link>
                        .
                    </Notice>
                )}

                <div className={`${panel} p-5`}>
                    {(entry.signed_off_by || entry.reversal) && (
                        <div className="mb-4 flex flex-wrap gap-2">
                            {entry.signed_off_by && <Status tone="done">Signed off</Status>}
                            {entry.reversal && <Status tone="stopped">Reversed</Status>}
                        </div>
                    )}
                    <dl className="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
                        {facts
                            .filter(([, v]) => v)
                            .map(([k, v]) => (
                                <div key={k} className="grid gap-0.5">
                                    <dt className="text-muted-foreground text-xs">{k}</dt>
                                    <dd>{v}</dd>
                                </div>
                            ))}
                    </dl>
                </div>

                <div className={`${panel} overflow-x-auto`}>
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left">
                            <tr>
                                <th className="px-4 py-2 font-medium">Account</th>
                                <th className="px-4 py-2 font-medium">Fund</th>
                                <th className="px-4 py-2 text-right font-medium">Debit</th>
                                <th className="px-4 py-2 text-right font-medium">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {entry.lines.map((l, i) => (
                                <tr key={i} className="border-t">
                                    <td className="px-4 py-2">
                                        {l.account}
                                        {l.memo && <span className="text-muted-foreground block text-xs">{l.memo}</span>}
                                        {l.source && (
                                            <span className="text-muted-foreground block text-xs">
                                                Also the event's expense ·{' '}
                                                <Link href={route('admin.events.money', l.source.event_id)} className="underline">
                                                    event money
                                                </Link>
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-2">
                                        {l.fund && l.event_id ? (
                                            <Link href={route('admin.accounts.events.show', l.event_id)} className="hover:underline">
                                                {l.fund}
                                            </Link>
                                        ) : (
                                            (l.fund ?? '–')
                                        )}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                        {l.debit_cents > 0 ? lkr(l.debit_cents, true) : ''}
                                    </td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                        {l.credit_cents > 0 ? lkr(l.credit_cents, true) : ''}
                                    </td>
                                </tr>
                            ))}
                            <tr className="bg-muted/50 border-t font-semibold">
                                <td className="px-4 py-2" colSpan={2}>
                                    Totals
                                </td>
                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(debits, true)}</td>
                                <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(credits, true)}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p className="text-muted-foreground text-xs">
                    Entries are never changed or deleted. A mistake is put right by reversing the entry and entering it again.
                </p>

                <ConfirmDialog
                    open={reversing}
                    onOpenChange={setReversing}
                    title={`Reverse ${entry.number}?`}
                    description="A new entry, dated today, cancels this one. Both stay in the books. If this paid an event's bill, that expense is voided too."
                    confirmLabel="Reverse"
                    tone="danger"
                    processing={form.processing}
                    onConfirm={() => form.post(route('admin.accounts.entries.reverse', entry.id), { onSuccess: () => setReversing(false) })}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="reason">Why</Label>
                        <Input id="reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} autoFocus />
                        <InputError message={form.errors.reason} />
                    </div>
                </ConfirmDialog>
            </div>
        </AppLayout>
    );
}
