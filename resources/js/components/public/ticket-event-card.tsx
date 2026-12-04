import { lkr } from '@/lib/money';
import { formatWhen } from '@/types/events';
import { CalendarDays, MapPin, Ticket } from 'lucide-react';

export interface TicketedEvent {
    id: string;
    name: string;
    venue: string | null;
    starts_at: string;
    artwork_url: string | null;
    from_price_cents: number | null;
    sold_out: boolean;
    tickets_url: string;
}

/** One event with tickets on sale: its artwork (or the crest), when and where, the lowest price and a Buy button. */
export default function TicketEventCard({ event }: { event: TicketedEvent }) {
    return (
        <article className="flex h-full flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-black/5">
            <div className="bg-maroon-800 relative aspect-[5/3]">
                {event.artwork_url ? (
                    <img src={event.artwork_url} alt="" className="absolute inset-0 size-full object-cover" loading="lazy" />
                ) : (
                    <div className="flex size-full items-center justify-center">
                        <img src="/images/brand/logo.png" alt="" className="size-20 opacity-90" />
                    </div>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-2 p-5">
                <h3 className="text-maroon-900 text-xl font-bold">{event.name}</h3>
                <p className="flex items-center gap-2 text-sm text-neutral-600">
                    <CalendarDays className="size-4 shrink-0" /> {formatWhen(event.starts_at)}
                </p>
                {event.venue && (
                    <p className="flex items-center gap-2 text-sm text-neutral-600">
                        <MapPin className="size-4 shrink-0" /> {event.venue}
                    </p>
                )}
                <div className="mt-auto flex items-center justify-between gap-3 pt-3">
                    <p className="text-sm text-neutral-700">
                        {event.sold_out ? (
                            <span className="font-semibold text-red-800">Sold out</span>
                        ) : (
                            event.from_price_cents !== null && (
                                <>
                                    From <span className="font-semibold">{lkr(event.from_price_cents)}</span>
                                </>
                            )
                        )}
                    </p>
                    {!event.sold_out && (
                        <a
                            href={event.tickets_url}
                            className="bg-maroon-800 hover:bg-maroon-900 inline-flex items-center gap-2 rounded-md px-4 py-2 text-sm font-semibold text-white"
                        >
                            <Ticket className="size-4" /> Buy tickets
                        </a>
                    )}
                </div>
            </div>
        </article>
    );
}
