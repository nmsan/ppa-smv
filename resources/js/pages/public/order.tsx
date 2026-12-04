import { lkr } from '@/lib/money';
import { type SharedData } from '@/types';
import { formatWhen } from '@/types/events';
import { Head, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Clock, FileText, LoaderCircle, XCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

interface OrderTicket {
    id: string;
    number: string;
    type: string;
    place: number;
    of: number;
    cancelled: boolean;
    admitted: boolean;
    holder: string;
    url: string;
}

interface Props {
    order: {
        status: 'pending' | 'paid' | 'declined' | 'cancelled' | 'needs_refund' | 'refunded';
        buyer_name: string;
        buyer_email: string | null;
        total_cents: number;
        expires_at: string;
        event: { id: string; name: string; venue: string | null; starts_at: string };
        tickets: OrderTicket[];
        pdf_url: string | null;
        names_url: string | null;
    };
}

const messages: Record<Props['order']['status'], { tone: string; title: string; text: string }> = {
    paid: {
        tone: 'border-green-300 bg-green-50 text-green-900',
        title: 'Payment received. Here are your tickets.',
        text: 'Keep this page, or save the PDF. Each person shows their own QR code at the entrance.',
    },
    pending: {
        tone: 'border-amber-300 bg-amber-50 text-amber-900',
        title: 'Waiting for your payment.',
        text: 'If you have paid, this page updates in a moment. Refresh it to check.',
    },
    declined: {
        tone: 'border-red-300 bg-red-50 text-red-900',
        title: 'The payment was declined.',
        text: 'No money was taken and no tickets were issued. You can try again.',
    },
    cancelled: {
        tone: 'border-stone-300 bg-white text-stone-800',
        title: 'The payment was cancelled.',
        text: 'No tickets were issued. You can start again whenever you like.',
    },
    needs_refund: {
        tone: 'border-amber-300 bg-amber-50 text-amber-900',
        title: 'Your payment arrived after the tickets sold out.',
        text: 'We are sorry. The treasurer will refund you in full and contact you by email.',
    },
    refunded: {
        tone: 'border-stone-300 bg-white text-stone-800',
        title: 'Your payment has been refunded.',
        text: 'The tickets sold out before your payment arrived, so it was refunded in full. We are sorry, and hope to see you at our next event.',
    },
};

/**
 * The order's tickets, each with a box for the guest who will use it. A blank
 * box, or the buyer's own name, leaves the buyer's name on the ticket.
 */
function Tickets({ namesUrl, buyer, tickets, pdfUrl }: { namesUrl: string | null; buyer: string; tickets: OrderTicket[]; pdfUrl: string | null }) {
    const { flash } = usePage<SharedData>().props;
    const editable = (t: OrderTicket) => !t.cancelled && !t.admitted;
    const form = useForm<{ names: Record<string, string> }>({
        names: Object.fromEntries(tickets.filter(editable).map((t) => [t.id, t.holder === buyer ? '' : t.holder])),
    });
    const errors = form.errors as Record<string, string>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ names: Object.entries(d.names).map(([ticket_id, name]) => ({ ticket_id, name: name.trim() })) }));
        if (namesUrl) form.put(namesUrl, { preserveScroll: true });
    };

    return (
        <section className="space-y-3">
            <form onSubmit={submit}>
                <ul className="divide-y rounded-2xl border border-stone-300 bg-white">
                    {tickets.map((t) => (
                        <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                            <div className="min-w-32">
                                <p className="font-mono font-semibold">{t.number}</p>
                                <p className="text-sm text-stone-600">
                                    {t.type}
                                    {t.of > 1 && ` · ${t.place} of ${t.of}`}
                                    {t.admitted && ' · used'}
                                    {t.cancelled && ' · cancelled'}
                                </p>
                            </div>
                            {editable(t) ? (
                                <div className="min-w-48 flex-1">
                                    <label htmlFor={`guest-${t.id}`} className="sr-only">
                                        Guest name for {t.number}
                                    </label>
                                    <input
                                        id={`guest-${t.id}`}
                                        value={form.data.names[t.id] ?? ''}
                                        onChange={(e) => form.setData('names', { ...form.data.names, [t.id]: e.target.value })}
                                        placeholder={buyer}
                                        maxLength={150}
                                        className="h-10 w-full rounded-md border border-stone-300 px-3 text-sm"
                                    />
                                </div>
                            ) : (
                                <p className="flex-1 text-sm">{t.holder}</p>
                            )}
                            <a href={t.url} className="text-maroon-800 text-sm font-semibold underline">
                                Open ticket
                            </a>
                        </li>
                    ))}
                </ul>
                {namesUrl && tickets.some(editable) && (
                    <div className="mt-3 flex flex-wrap items-center gap-3">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="bg-maroon-800 inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                        >
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />} Save guest names
                        </button>
                        {form.recentlySuccessful && flash.success && <span className="text-sm text-green-800">{flash.success}</span>}
                    </div>
                )}
                {(errors.form || errors.names) && <p className="mt-2 text-sm text-red-800">{errors.form ?? errors.names}</p>}
            </form>
            {pdfUrl && (
                <a
                    href={pdfUrl}
                    className="inline-flex items-center gap-2 rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium hover:bg-stone-50"
                >
                    <FileText className="size-4" /> All tickets as a PDF
                </a>
            )}
            <p className="text-xs text-stone-500">
                Put each guest's name on their ticket, then share their ticket link with them. Anyone with a link can use that ticket, so keep them
                private.
            </p>
        </section>
    );
}

export default function OrderPage({ order }: Props) {
    const message = messages[order.status];
    const Icon = order.status === 'paid' ? CheckCircle2 : order.status === 'pending' ? Clock : XCircle;

    return (
        <div className="min-h-screen bg-stone-100 px-4 py-8 text-stone-900">
            <Head title={`Your tickets · ${order.event.name}`}>
                <meta name="robots" content="noindex" />
            </Head>
            <div className="mx-auto max-w-2xl space-y-6">
                <p className="text-maroon-800 text-center text-sm font-semibold">Past Pupils' Association · Senanayake Central College, Madampe</p>
                <div role="status" className={`flex gap-3 rounded-2xl border p-5 ${message.tone}`}>
                    <Icon className="mt-0.5 size-5 shrink-0" />
                    <div>
                        <p className="font-semibold">{message.title}</p>
                        <p className="text-sm">{message.text}</p>
                    </div>
                </div>

                <section className="rounded-2xl border border-stone-300 bg-white p-6">
                    <h1 className="font-serif text-2xl font-bold">{order.event.name}</h1>
                    <p className="text-stone-600">
                        {formatWhen(order.event.starts_at)}
                        {order.event.venue && ` · ${order.event.venue}`}
                    </p>
                    <p className="mt-2 text-sm">
                        {order.buyer_name} · {lkr(order.total_cents)}
                    </p>
                </section>

                {order.tickets.length > 0 && (
                    <Tickets namesUrl={order.names_url} buyer={order.buyer_name} tickets={order.tickets} pdfUrl={order.pdf_url} />
                )}

                {(order.status === 'declined' || order.status === 'cancelled') && (
                    <a
                        href={`/events/${order.event.id}/tickets`}
                        className="bg-maroon-800 inline-flex rounded-md px-5 py-2.5 font-semibold text-white"
                    >
                        Try again
                    </a>
                )}
            </div>
        </div>
    );
}
