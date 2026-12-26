import EventDetailsDialog from '@/components/admin/event-details-dialog';
import { Notice } from '@/components/admin/page-parts';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type EventCan, type EventDetails, formatWhen, statusClass } from '@/types/events';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

export type EventTab = 'overview' | 'tickets' | 'committee' | 'tasks' | 'money' | 'sponsors' | 'run-sheet' | 'documents' | 'notices' | 'reports';

const tabs: { key: EventTab; label: string; route: string }[] = [
    { key: 'overview', label: 'Overview', route: 'admin.events.show' },
    { key: 'tickets', label: 'Tickets', route: 'admin.events.tickets' },
    { key: 'committee', label: 'Committee', route: 'admin.events.committee' },
    { key: 'tasks', label: 'Tasks', route: 'admin.events.tasks' },
    { key: 'run-sheet', label: 'Run sheet', route: 'admin.events.run-sheet' },
    { key: 'money', label: 'Money', route: 'admin.events.money' },
    { key: 'sponsors', label: 'Sponsors', route: 'admin.events.sponsors' },
    { key: 'documents', label: 'Documents', route: 'admin.events.documents' },
    { key: 'notices', label: 'Notices', route: 'admin.events.notices' },
    { key: 'reports', label: 'Reports', route: 'admin.events.reports' },
];

/** Cancelling tells every ticket holder, so it asks for the reason they will read. */
function CancelEventDialog({ event, open, onOpenChange }: { event: EventDetails; open: boolean; onOpenChange: (open: boolean) => void }) {
    const form = useForm({ reason: '' });

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Cancel ${event.name}?`}
            description="Sales and the gate stop at once. Everyone holding a ticket, and the event admins, get an email with your reason. This cannot be undone."
            confirmLabel="Cancel the event"
            cancelLabel="Keep it"
            tone="danger"
            processing={form.processing}
            onConfirm={() => form.post(route('admin.events.cancel', event.id), { preserveScroll: true, onSuccess: () => onOpenChange(false) })}
        >
            <div className="grid gap-2">
                <Label htmlFor="cancel-reason">Reason, as ticket holders will read it</Label>
                <textarea
                    id="cancel-reason"
                    rows={3}
                    className="border-input w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    placeholder="The hotel has closed for repairs. We will announce a new date soon."
                />
                <InputError message={form.errors.reason} />
            </div>
        </ConfirmDialog>
    );
}

/**
 * The frame of every page of an event's workspace: the header with the
 * event's status and one main action, a ⋯ menu for the rarer ones, and the
 * tabs. Each tab is its own page and URL (docs/design/events-ux.md).
 */
export default function EventWorkspace({
    event,
    can,
    tab,
    action,
    hideFormError = false,
    children,
}: {
    event: EventDetails;
    can: EventCan;
    tab: EventTab;
    action?: ReactNode;
    /** While a dialog on the page shows the error itself. */
    hideFormError?: boolean;
    children: ReactNode;
}) {
    const [editing, setEditing] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const post = (name: string) => router.post(route(name, event.id), {}, { preserveScroll: true });
    const current = tabs.find((t) => t.key === tab);
    const currentTab = useRef<HTMLAnchorElement>(null);

    // On a narrow screen the later tabs sit off to the right; bring the open one into view.
    useEffect(() => {
        currentTab.current?.scrollIntoView({ block: 'nearest', inline: 'center' });
    }, [tab]);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Events', href: '/admin/events' },
                { title: event.name, href: route('admin.events.show', event.id) },
            ]}
        >
            <Head title={tab === 'overview' ? event.name : `${current?.label} · ${event.name}`} />
            <header className="border-b px-4 pt-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 space-y-1">
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-bold tracking-tight">{event.name}</h1>
                            <span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', statusClass[event.status])}>
                                {event.status_label}
                            </span>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {[
                                formatWhen(event.starts_at),
                                event.venue ?? 'No venue yet',
                                event.category_label,
                                event.visibility === 'members' ? 'Members only' : null,
                                event.sales_close_at && event.status === 'on_sale' ? `sales close ${formatWhen(event.sales_close_at)}` : null,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {action}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline" size="icon" aria-label="More actions for this event">
                                    <MoreHorizontal className="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-56">
                                {can.edit && <DropdownMenuItem onSelect={() => setEditing(true)}>Edit details</DropdownMenuItem>}
                                {can.open_sales && <DropdownMenuItem onSelect={() => post('admin.events.open')}>Open sales</DropdownMenuItem>}
                                {can.close_sales && <DropdownMenuItem onSelect={() => post('admin.events.close')}>Close sales</DropdownMenuItem>}
                                {can.mark_held && <DropdownMenuItem onSelect={() => post('admin.events.held')}>Mark as held</DropdownMenuItem>}
                                {can.duplicate && (
                                    <DropdownMenuItem onSelect={() => post('admin.events.duplicate')}>Duplicate for next time</DropdownMenuItem>
                                )}
                                {can.cancel && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={() => setCancelling(true)}>
                                            Cancel event…
                                        </DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
                <nav
                    aria-label="Event sections"
                    className="mt-3 -mb-px flex gap-1 overflow-x-auto pr-8 [mask-image:linear-gradient(to_right,black_calc(100%-2rem),transparent)] [scrollbar-width:none]"
                >
                    {tabs.map((t) => (
                        <Link
                            key={t.key}
                            ref={t.key === tab ? currentTab : undefined}
                            href={route(t.route, event.id)}
                            aria-current={t.key === tab ? 'page' : undefined}
                            className={cn(
                                'flex min-h-11 shrink-0 items-center border-b-[3px] px-3 text-sm',
                                t.key === tab
                                    ? 'border-primary text-primary font-semibold'
                                    : 'text-muted-foreground hover:text-foreground border-transparent font-medium',
                            )}
                        >
                            {t.label}
                        </Link>
                    ))}
                </nav>
            </header>
            <div className="space-y-6 p-4">
                <FlashMessage />
                {errors.form && !hideFormError && !cancelling && (
                    <div role="alert">
                        <Notice tone="danger">{errors.form}</Notice>
                    </div>
                )}
                {event.status === 'cancelled' && (
                    <Notice tone="danger">
                        <p className="font-semibold">Cancelled {event.cancelled_at && formatWhen(event.cancelled_at)}</p>
                        <p>{event.cancel_reason}</p>
                    </Notice>
                )}
                {children}
            </div>
            {editing && <EventDetailsDialog open={editing} onOpenChange={setEditing} event={event} />}
            {can.cancel && <CancelEventDialog event={event} open={cancelling} onOpenChange={setCancelling} />}
        </AppLayout>
    );
}
