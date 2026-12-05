import EventDetailsDialog from '@/components/admin/event-details-dialog';
import SectionLabel from '@/components/admin/section-label';
import FlashMessage from '@/components/domain/flash-message';
import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type EventRow, formatWhen, statusClass, statusLabel } from '@/types/events';
import { Head, Link } from '@inertiajs/react';
import { ChartColumn, Plus, Undo2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    events: EventRow[];
    refunds_due: number | null;
    can: { create: boolean };
}

export default function EventsIndex({ events, refunds_due, can }: Props) {
    const [creating, setCreating] = useState(false);

    return (
        <AppLayout breadcrumbs={[{ title: 'Events', href: '/admin/events' }]}>
            <Head title="Events" />
            <div className="space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <HeadingSmall title="Events" description="Ticket types, sales and tickets for each event." />
                    <div className="flex flex-wrap gap-2">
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
                    </div>
                </div>
                <FlashMessage />
                {refunds_due !== null && refunds_due > 0 && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"
                    >
                        <span className="flex items-center gap-2">
                            <Undo2 className="size-4 shrink-0" />
                            {refunds_due === 1
                                ? '1 online payment arrived after its tickets sold out and needs a refund.'
                                : `${refunds_due} online payments arrived after their tickets sold out and need refunds.`}
                        </span>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('admin.events.refunds')}>See refunds</Link>
                        </Button>
                    </div>
                )}
                {refunds_due === 0 && (
                    <p className="text-sm">
                        <Link href={route('admin.events.refunds')} className="text-muted-foreground hover:underline">
                            Refunds of late online payments
                        </Link>
                    </p>
                )}

                <section className="space-y-3">
                    <SectionLabel>{can.create ? 'All events' : 'Your events'}</SectionLabel>
                    {events.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border border-dashed p-6 text-sm">
                            {can.create ? 'Create the first event, then add its ticket types.' : 'You have not been appointed to an event yet.'}
                        </p>
                    ) : (
                        <div className="admin-panel overflow-x-auto rounded-lg border">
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
                                            <td className="px-4 py-2 text-right font-semibold whitespace-nowrap tabular-nums">
                                                {lkr(e.income_cents)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
            {creating && <EventDetailsDialog open={creating} onOpenChange={setCreating} />}
        </AppLayout>
    );
}
