import PageHeader from '@/components/public/page-header';
import { Section } from '@/components/public/section';
import TicketEventCard, { type TicketedEvent } from '@/components/public/ticket-event-card';
import PublicLayout from '@/layouts/public-layout';
import { Link } from '@inertiajs/react';

export default function Events({ events }: { events: TicketedEvent[] }) {
    return (
        <PublicLayout title="Tickets">
            <PageHeader title="Tickets" crumbs={[{ title: 'Tickets' }]} />
            <Section className="max-w-6xl space-y-6">
                <p className="max-w-3xl text-neutral-700">
                    Buy tickets for the association's events online. Each guest gets their own ticket with a QR code, by email, to show at the
                    entrance.
                </p>
                {events.length === 0 ? (
                    <div className="rounded-xl bg-white p-8 text-center text-neutral-700 shadow-sm ring-1 ring-black/5">
                        <p className="font-semibold">No tickets are on sale right now.</p>
                        <p className="mt-1 text-sm">
                            See{' '}
                            <Link href="/news" className="text-maroon-800 underline">
                                news and events
                            </Link>{' '}
                            for what is coming up.
                        </p>
                    </div>
                ) : (
                    <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {events.map((e) => (
                            <li key={e.id}>
                                <TicketEventCard event={e} />
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </PublicLayout>
    );
}
