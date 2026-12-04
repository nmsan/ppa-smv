import { SectionTitle } from '@/components/public/section';
import TicketEventCard, { type TicketedEvent } from '@/components/public/ticket-event-card';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

/** Events with tickets on sale now. Shown only when there are some. */
export default function TicketsSection({ events }: { events: TicketedEvent[] }) {
    if (events.length === 0) {
        return null;
    }

    return (
        <section className="bg-white">
            <div className="mx-auto max-w-7xl px-4 py-20 sm:px-6 md:py-24">
                <SectionTitle
                    kicker="Tickets"
                    description="Buy online and get each guest's ticket by email."
                    action={
                        <Link href="/events" className="text-maroon-700 inline-flex items-center gap-1.5 font-semibold hover:underline">
                            All tickets
                            <ArrowRight className="size-4" />
                        </Link>
                    }
                >
                    Tickets on sale
                </SectionTitle>
                <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {events.map((e) => (
                        <li key={e.id}>
                            <TicketEventCard event={e} />
                        </li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
