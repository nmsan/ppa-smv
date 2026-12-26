import EventDetailsDialog from '@/components/admin/event-details-dialog';
import { Empty, Notice, PageHeader, panel } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
import FlashMessage from '@/components/domain/flash-message';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type EventRow, formatWhen, statusClass, statusLabel } from '@/types/events';
import { Head, Link } from '@inertiajs/react';
import { ChartColumn, ChevronDown, Plus, Undo2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    events: EventRow[];
    refunds_due: number | null;
    can: { create: boolean };
}

function EventCard({ event }: { event: EventRow }) {
    const fill = event.capacity ? Math.min(1, event.people_sold / event.capacity) : null;

    return (
        <Link href={route('admin.events.show', event.id)} className={cn(panel, 'hover:border-primary/40 flex flex-col gap-3 p-5 transition-colors')}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="truncate font-semibold">{event.name}</p>
                    <p className="text-muted-foreground text-sm">{formatWhen(event.starts_at)}</p>
                    {event.venue && <p className="text-muted-foreground truncate text-xs">{event.venue}</p>}
                </div>
                <span className={cn('shrink-0 rounded-full px-2 py-0.5 text-xs font-medium', statusClass[event.status])}>
                    {statusLabel[event.status]}
                </span>
            </div>
            <div className="mt-auto space-y-1.5">
                <div className="flex items-baseline justify-between gap-3 text-sm">
                    <span className="whitespace-nowrap tabular-nums">
                        <span className="font-semibold">{event.people_sold}</span>
                        {event.capacity !== null && <span className="text-muted-foreground"> / {event.capacity}</span>} people
                    </span>
                    <span className="font-semibold whitespace-nowrap tabular-nums">{lkr(event.income_cents)}</span>
                </div>
                {fill !== null && (
                    <div className="bg-muted h-1.5 overflow-hidden rounded-full" aria-hidden>
                        <div className="bg-primary h-full rounded-full" style={{ width: `${fill * 100}%` }} />
                    </div>
                )}
            </div>
        </Link>
    );
}

function PastTable({ events }: { events: EventRow[] }) {
    return (
        <div className={`${panel} overflow-x-auto`}>
            <table className="w-full text-sm">
                <thead className="bg-muted/50 text-left">
                    <tr>
                        <th className="px-4 py-2 font-medium">Event</th>
                        <th className="px-4 py-2 font-medium">When</th>
                        <th className="px-4 py-2 font-medium">Status</th>
                        <th className="px-4 py-2 text-right font-medium">People</th>
                        <th className="px-4 py-2 text-right font-medium">Income</th>
                    </tr>
                </thead>
                <tbody>
                    {events.map((e) => (
                        <tr key={e.id} className="hover:bg-muted/30 border-t">
                            <td className="px-4 py-2">
                                <Link href={route('admin.events.show', e.id)} className="font-medium hover:underline">
                                    {e.name}
                                </Link>
                                {e.venue && <div className="text-muted-foreground text-xs">{e.venue}</div>}
                            </td>
                            <td className="px-4 py-2 whitespace-nowrap">{formatWhen(e.starts_at)}</td>
                            <td className="px-4 py-2">
                                <span className={cn('rounded-full px-2 py-0.5 text-xs font-medium', statusClass[e.status])}>
                                    {statusLabel[e.status]}
                                </span>
                            </td>
                            <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                {e.people_sold}
                                {e.capacity !== null && <span className="text-muted-foreground"> / {e.capacity}</span>}
                            </td>
                            <td className="px-4 py-2 text-right font-semibold whitespace-nowrap tabular-nums">{lkr(e.income_cents)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** Held and cancelled events are over; everything else, including one still on sale after its date, is still to deal with. */
const isOver = (e: EventRow) => e.status === 'held' || e.status === 'cancelled';

export default function EventsIndex({ events, refunds_due, can }: Props) {
    const [creating, setCreating] = useState(false);
    const upcoming = events.filter((e) => !isOver(e)).sort((a, b) => a.starts_at.localeCompare(b.starts_at));
    const past = events.filter(isOver);

    return (
        <AppLayout breadcrumbs={[{ title: 'Events', href: '/admin/events' }]}>
            <Head title="Events" />
            <div className="space-y-8 p-4">
                <PageHeader title="Events" description="Ticket types, sales and tickets for each event.">
                    {refunds_due === 0 && (
                        <Button variant="ghost" asChild>
                            <Link href={route('admin.events.refunds')}>
                                <Undo2 className="size-4" /> Refunds
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href={route('admin.reports.events')}>
                            <ChartColumn className="size-4" /> Events report
                        </Link>
                    </Button>
                    {can.create && (
                        <Button onClick={() => setCreating(true)}>
                            <Plus className="size-4" /> New event
                        </Button>
                    )}
                </PageHeader>
                <FlashMessage />
                {refunds_due !== null && refunds_due > 0 && (
                    <div role="status">
                        <Notice
                            icon={Undo2}
                            actions={
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={route('admin.events.refunds')}>See refunds</Link>
                                </Button>
                            }
                        >
                            {refunds_due === 1
                                ? '1 online payment arrived after its tickets sold out and needs a refund.'
                                : `${refunds_due} online payments arrived after their tickets sold out and need refunds.`}
                        </Notice>
                    </div>
                )}

                {events.length === 0 ? (
                    <Empty>
                        {can.create ? 'Create the first event, then add its ticket types.' : 'You have not been appointed to an event yet.'}
                    </Empty>
                ) : (
                    <>
                        <section className="space-y-3">
                            <SectionLabel>Coming up</SectionLabel>
                            {upcoming.length === 0 ? (
                                <Empty>Nothing planned yet.</Empty>
                            ) : (
                                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                    {upcoming.map((e) => (
                                        <EventCard key={e.id} event={e} />
                                    ))}
                                </div>
                            )}
                        </section>

                        {past.length > 0 && (
                            <details className="group space-y-3" open={upcoming.length === 0}>
                                <summary className="flex cursor-pointer list-none items-center gap-2 [&::-webkit-details-marker]:hidden">
                                    <SectionLabel>Past · {past.length}</SectionLabel>
                                    <ChevronDown className="text-muted-foreground size-4 transition-transform group-open:rotate-180" aria-hidden />
                                </summary>
                                <div className="pt-3">
                                    <PastTable events={past} />
                                </div>
                            </details>
                        )}
                    </>
                )}
            </div>
            {creating && <EventDetailsDialog open={creating} onOpenChange={setCreating} />}
        </AppLayout>
    );
}
