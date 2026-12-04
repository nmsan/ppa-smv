import { formatWhen } from '@/types/events';
import { Head } from '@inertiajs/react';
import { CheckCircle2, Download, FileText, XCircle } from 'lucide-react';

interface TicketProps {
    ticket: {
        url: string;
        number: string;
        status: 'valid' | 'cancelled' | 'admitted';
        admitted_at: string | null;
        type: string;
        colour: string;
        place: number;
        of: number;
        holder: string;
        member_number: string | null;
        artwork_url: string | null;
        event: { name: string; venue: string | null; starts_at: string; description: string | null };
    };
    qr_svg: string | null;
}

/** Dark text on a light pill, white on a dark one: the same rule as the drawn ticket. */
function readableOn(hex: string) {
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
    return (0.299 * r + 0.587 * g + 0.114 * b) / 255 > 0.6 ? '#1a1a1a' : '#ffffff';
}

export default function TicketPage({ ticket, qr_svg }: TicketProps) {
    const { event } = ticket;
    const label = `${ticket.type}${ticket.of > 1 ? ` · ${ticket.place} of ${ticket.of}` : ''}`;

    return (
        <div className="min-h-screen bg-stone-100 px-4 py-8 text-stone-900">
            <Head title={`${ticket.number} · ${event.name}`}>
                <meta name="robots" content="noindex" />
            </Head>
            <div className="mx-auto max-w-3xl space-y-5">
                <p className="text-maroon-800 text-center text-sm font-semibold">Past Pupils' Association · Senanayake Central College, Madampe</p>

                {ticket.status === 'cancelled' && (
                    <div role="alert" className="flex items-center gap-2 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                        <XCircle className="size-4 shrink-0" /> This ticket was cancelled and will not be accepted at the entrance.
                    </div>
                )}
                {ticket.status === 'admitted' && (
                    <div
                        role="status"
                        className="flex items-center gap-2 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900"
                    >
                        <CheckCircle2 className="size-4 shrink-0" /> Admitted {formatWhen(ticket.admitted_at)}.
                    </div>
                )}

                <article className="flex flex-col overflow-hidden rounded-2xl border border-stone-300 bg-white md:flex-row">
                    <div className="bg-maroon-800 relative min-h-56 md:w-2/3">
                        {ticket.artwork_url ? (
                            <img src={ticket.artwork_url} alt="" className="absolute inset-0 size-full object-cover" />
                        ) : (
                            <div className="flex h-full flex-col justify-end gap-2 p-6 md:p-8">
                                <img src="/images/brand/logo.png" alt="" className="mb-auto size-16" />
                                <h1 className="font-serif text-3xl font-bold text-white">{event.name}</h1>
                                <p className="text-gold-300">{formatWhen(event.starts_at)}</p>
                                {event.venue && <p className="text-gold-300">{event.venue}</p>}
                            </div>
                        )}
                    </div>
                    <div className="flex flex-col items-center gap-2 border-t-2 border-dashed border-stone-300 p-6 text-center md:w-1/3 md:border-t-0 md:border-l-2">
                        {qr_svg ? (
                            <div
                                className="size-52"
                                role="img"
                                aria-label={`QR code for ticket ${ticket.number}`}
                                dangerouslySetInnerHTML={{ __html: qr_svg }}
                            />
                        ) : (
                            <div className="flex size-52 items-center justify-center bg-stone-100 text-xl font-bold text-red-800">Cancelled</div>
                        )}
                        <span
                            className="mt-2 rounded-md px-3 py-1 text-xs font-bold tracking-wider uppercase"
                            style={{ background: ticket.colour, color: readableOn(ticket.colour) }}
                        >
                            {label}
                        </span>
                        <p className="font-mono text-2xl font-bold">{ticket.number}</p>
                        <p className="font-semibold">{ticket.holder}</p>
                        <p className="text-sm text-stone-600">{formatWhen(event.starts_at)}</p>
                        <p className="text-sm text-stone-600">{ticket.member_number ? `Member ${ticket.member_number}` : event.venue}</p>
                    </div>
                </article>

                {ticket.artwork_url && (
                    <div className="text-center">
                        <h1 className="font-serif text-2xl font-bold">{event.name}</h1>
                        <p className="text-stone-600">
                            {formatWhen(event.starts_at)}
                            {event.venue && ` · ${event.venue}`}
                        </p>
                    </div>
                )}
                {event.description && <p className="text-center text-sm whitespace-pre-line text-stone-700">{event.description}</p>}

                <div className="flex flex-wrap justify-center gap-2">
                    <a
                        href={`${ticket.url}.png`}
                        download
                        className="inline-flex items-center gap-2 rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium hover:bg-stone-50"
                    >
                        <Download className="size-4" /> Save picture
                    </a>
                    <a
                        href={`${ticket.url}.pdf`}
                        className="inline-flex items-center gap-2 rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium hover:bg-stone-50"
                    >
                        <FileText className="size-4" /> PDF to print
                    </a>
                </div>
                <p className="text-center text-xs text-stone-500">
                    Show this QR code at the entrance. Each person needs their own ticket. Keep the link private: anyone with it can use the ticket.
                </p>
            </div>
        </div>
    );
}
