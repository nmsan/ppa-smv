import { lkr } from '@/lib/money';
import { formatWhen } from '@/types/events';
import { Head } from '@inertiajs/react';
import { CheckCircle2, Clock, FileText, XCircle } from 'lucide-react';

interface Props {
    order: {
        status: 'pending' | 'paid' | 'declined' | 'cancelled' | 'needs_refund' | 'refunded';
        buyer_name: string;
        buyer_email: string | null;
        total_cents: number;
        expires_at: string;
        event: { id: string; name: string; venue: string | null; starts_at: string };
        tickets: { number: string; type: string; place: number; of: number; cancelled: boolean; url: string }[];
        pdf_url: string | null;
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
                    <section className="space-y-3">
                        <ul className="divide-y rounded-2xl border border-stone-300 bg-white">
                            {order.tickets.map((t) => (
                                <li key={t.number} className="flex items-center justify-between gap-3 p-4">
                                    <div>
                                        <p className="font-mono font-semibold">{t.number}</p>
                                        <p className="text-sm text-stone-600">
                                            {t.type}
                                            {t.of > 1 && ` · ${t.place} of ${t.of}`}
                                        </p>
                                    </div>
                                    <a href={t.url} className="text-maroon-800 text-sm font-semibold underline">
                                        Open ticket
                                    </a>
                                </li>
                            ))}
                        </ul>
                        {order.pdf_url && (
                            <a
                                href={order.pdf_url}
                                className="inline-flex items-center gap-2 rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium hover:bg-stone-50"
                            >
                                <FileText className="size-4" /> All tickets as a PDF
                            </a>
                        )}
                        <p className="text-xs text-stone-500">
                            Share each guest's ticket link with them. Anyone with a link can use that ticket, so keep them private.
                        </p>
                    </section>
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
