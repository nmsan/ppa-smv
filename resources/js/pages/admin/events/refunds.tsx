import { MoneyAccountPicker } from '@/components/accounts/books-pickers';
import SectionLabel from '@/components/admin/section-label';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BooksChoices } from '@/types/accounts';
import { formatWhen } from '@/types/events';
import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useState } from 'react';

interface RefundRow {
    id: string;
    event: string;
    buyer_name: string;
    buyer_phone: string | null;
    buyer_email: string | null;
    total_cents: number;
    payment_reference: string | null;
    paid_at: string | null;
    refunded_at: string | null;
    refunded_by: string | null;
    refund_reference: string | null;
    refund_note: string | null;
}

/** Records a refund made in the gateway's dashboard or at the bank. */
function RecordRefund({ order, books }: { order: RefundRow; books: BooksChoices | null }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reference: '', note: '', money_account_id: '' });
    const errors = form.errors as Record<string, string>;

    return (
        <>
            <Button size="sm" onClick={() => setOpen(true)} aria-label={`Record the refund to ${order.buyer_name}`}>
                <CheckCircle2 className="size-4" /> Refunded
            </Button>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title={`Refund ${lkr(order.total_cents)} to ${order.buyer_name}`}
                description="Refund the payment in the payment gateway or at the bank first, then record its reference here. This cannot be undone."
                confirmLabel="Record refund"
                processing={form.processing}
                onConfirm={() =>
                    form.post(route('admin.events.orders.refunded', order.id), { preserveScroll: true, onSuccess: () => setOpen(false) })
                }
            >
                <div className="grid gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor={`reference-${order.id}`}>Refund reference</Label>
                        <Input
                            id={`reference-${order.id}`}
                            value={form.data.reference}
                            onChange={(e) => form.setData('reference', e.target.value)}
                            placeholder="From the gateway or the bank"
                        />
                        <InputError message={errors.reference ?? errors.form} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`note-${order.id}`}>Note (optional)</Label>
                        <Input
                            id={`note-${order.id}`}
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                            placeholder="Refunded to the card"
                        />
                    </div>
                    <MoneyAccountPicker
                        books={books}
                        method="bank_transfer"
                        id={`money_account_id-${order.id}`}
                        label="Paid back from"
                        suggestion="Held by the payment provider"
                        value={form.data.money_account_id}
                        onChange={(v) => form.setData('money_account_id', v)}
                        error={errors.money_account_id}
                    />
                </div>
            </ConfirmDialog>
        </>
    );
}

export default function Refunds({ due, refunded, books }: { due: RefundRow[]; refunded: RefundRow[]; books: BooksChoices | null }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Events', href: '/admin/events' },
                { title: 'Refunds', href: '/admin/events/refunds' },
            ]}
        >
            <Head title="Refunds" />
            <div className="space-y-8 p-4">
                <HeadingSmall
                    title="Refunds"
                    description="Online payments that arrived after the buyer's places had sold out. No tickets were issued, so each one is refunded in full."
                />
                <FlashMessage />

                <section className="space-y-3">
                    <SectionLabel>To refund</SectionLabel>
                    {due.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border border-dashed p-6 text-sm">Nothing to refund.</p>
                    ) : (
                        <div className="admin-panel overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Buyer</th>
                                        <th className="px-4 py-2 font-medium">Event</th>
                                        <th className="px-4 py-2 font-medium">Paid</th>
                                        <th className="px-4 py-2 text-right font-medium">Amount</th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {due.map((o) => (
                                        <tr key={o.id} className="border-t align-top">
                                            <td className="px-4 py-2">
                                                <div className="font-medium">{o.buyer_name}</div>
                                                {o.buyer_email && (
                                                    <a
                                                        href={`mailto:${o.buyer_email}`}
                                                        className="text-muted-foreground block text-xs hover:underline"
                                                    >
                                                        {o.buyer_email}
                                                    </a>
                                                )}
                                                {o.buyer_phone && <div className="text-muted-foreground text-xs">{o.buyer_phone}</div>}
                                            </td>
                                            <td className="px-4 py-2">{o.event}</td>
                                            <td className="px-4 py-2 text-xs whitespace-nowrap">
                                                {formatWhen(o.paid_at)}
                                                {o.payment_reference && <div className="text-muted-foreground font-mono">{o.payment_reference}</div>}
                                            </td>
                                            <td className="px-4 py-2 text-right font-semibold whitespace-nowrap tabular-nums">
                                                {lkr(o.total_cents)}
                                            </td>
                                            <td className="px-2 py-1 text-right">
                                                <RecordRefund books={books} order={o} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {refunded.length > 0 && (
                    <section className="space-y-3">
                        <SectionLabel>Refunded</SectionLabel>
                        <div className="admin-panel overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Buyer</th>
                                        <th className="px-4 py-2 font-medium">Event</th>
                                        <th className="px-4 py-2 font-medium">Refund</th>
                                        <th className="px-4 py-2 text-right font-medium">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {refunded.map((o) => (
                                        <tr key={o.id} className="border-t align-top">
                                            <td className="px-4 py-2 font-medium">{o.buyer_name}</td>
                                            <td className="px-4 py-2">{o.event}</td>
                                            <td className="px-4 py-2 text-xs">
                                                <span className="font-mono">{o.refund_reference}</span>
                                                <div className="text-muted-foreground">
                                                    {formatWhen(o.refunded_at)}
                                                    {o.refunded_by && ` · ${o.refunded_by}`}
                                                </div>
                                                {o.refund_note && <div className="text-muted-foreground">{o.refund_note}</div>}
                                            </td>
                                            <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(o.total_cents)}</td>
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
