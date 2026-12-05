import EventWorkspace from '@/components/admin/events/event-workspace';
import SectionLabel from '@/components/admin/section-label';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { type EventCan, type EventDetails, formatWhen } from '@/types/events';
import { useForm } from '@inertiajs/react';
import { BellRing, CalendarClock, HandHeart, Megaphone, Receipt, Send, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

type Kind = 'cancelled' | 'rescheduled' | 'announced' | 'reminder' | 'task_assigned' | 'task_due' | 'task_overdue' | 'thanks' | 'expense_to_verify';

interface Notice {
    key: string;
    kind: Kind;
    title: string;
    at: string;
    sent: number;
    to: string | null;
    failed: { name: string; email: string | null; phone: string | null; reason: string | null }[];
}

interface Props {
    event: EventDetails;
    can: EventCan;
    notices: Notice[];
    announce: { all: number; batches: { key: number; members: number }[]; already: number } | null;
}

const kindIcon: Record<Kind, typeof Megaphone> = {
    cancelled: TriangleAlert,
    rescheduled: CalendarClock,
    announced: Megaphone,
    reminder: BellRing,
    task_assigned: CalendarClock,
    task_due: CalendarClock,
    task_overdue: CalendarClock,
    thanks: HandHeart,
    expense_to_verify: Receipt,
};

const people = (n: number) => `${n} ${n === 1 ? 'member' : 'members'}`;

/** Tell members tickets are on sale: choose who, see how many, then confirm. Nothing goes before the confirm. */
function Announce({ event, announce }: { event: EventDetails; announce: NonNullable<Props['announce']> }) {
    const form = useForm({ audience: 'all' as 'all' | 'batch', batch_key: '', message: '', confirmed: false as boolean });
    const [confirming, setConfirming] = useState(false);
    const reach = form.data.audience === 'all' ? announce.all : (announce.batches.find((b) => String(b.key) === form.data.batch_key)?.members ?? 0);
    const ready = reach > 0 && (form.data.audience === 'all' || form.data.batch_key !== '');

    const send = () => {
        form.transform((data) => ({ ...data, confirmed: true }));
        form.post(route('admin.events.announce', event.id), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirming(false);
                form.reset();
            },
            onError: () => setConfirming(false),
        });
    };

    return (
        <section className="admin-panel rounded-xl border">
            <div className="flex items-start gap-3 px-5 pt-5">
                <Megaphone className="text-primary mt-0.5 size-5 shrink-0" aria-hidden />
                <div>
                    <h2 className="font-bold">Announce the event</h2>
                    <p className="text-muted-foreground text-sm">
                        Email members that tickets are on sale. Each member hears once, even if you send to their batch first and everyone later.
                        {announce.already > 0 && ` ${people(announce.already)} told so far.`}
                    </p>
                </div>
            </div>
            <form
                className="grid gap-4 px-5 py-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (ready) setConfirming(true);
                }}
            >
                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-semibold">Who</legend>
                    <div className="flex flex-wrap gap-2">
                        {(['all', 'batch'] as const).map((value) => (
                            <label
                                key={value}
                                className={cn(
                                    'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm',
                                    form.data.audience === value ? 'border-primary bg-primary/5 font-semibold' : 'hover:bg-muted/40',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="audience"
                                    value={value}
                                    checked={form.data.audience === value}
                                    onChange={() => form.setData('audience', value)}
                                    className="accent-primary"
                                />
                                {value === 'all' ? `All members (${announce.all} not told yet)` : 'One batch'}
                            </label>
                        ))}
                        {form.data.audience === 'batch' && (
                            <select
                                aria-label="Batch"
                                className="border-input h-11 min-w-48 rounded-md border bg-transparent px-2 text-sm"
                                value={form.data.batch_key}
                                onChange={(e) => form.setData('batch_key', e.target.value)}
                            >
                                <option value="">Choose a batch…</option>
                                {announce.batches.map((b) => (
                                    <option key={b.key} value={b.key}>
                                        {b.key} batch · {people(b.members)}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>
                    <InputError message={form.errors.audience ?? form.errors.batch_key} />
                </fieldset>
                <div className="grid gap-2">
                    <Label htmlFor="announce-message">A line from the committee (optional)</Label>
                    <textarea
                        id="announce-message"
                        rows={2}
                        maxLength={1000}
                        className="border-input w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                        value={form.data.message}
                        onChange={(e) => form.setData('message', e.target.value)}
                        placeholder="Bring your batch mates: tables of ten get a special place."
                    />
                    <InputError message={form.errors.message} />
                </div>
                <div className="bg-muted/40 rounded-lg px-4 py-3 text-sm">
                    <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">What they will read</p>
                    <p className="mt-1 font-semibold">Tickets on sale: {event.name}</p>
                    <p>
                        Tickets for {event.name} are on sale now. It is on {formatWhen(event.starts_at)}
                        {event.venue ? ` at ${event.venue}` : ''}.
                    </p>
                    {form.data.message.trim() !== '' && <p className="mt-1">{form.data.message.trim()}</p>}
                    <p className="text-muted-foreground mt-1">…with the event's description and a link to buy tickets.</p>
                </div>
                <InputError message={form.errors.confirmed} />
                <div>
                    <Button type="submit" disabled={!ready}>
                        <Send className="size-4" />
                        {reach === 0 && (form.data.audience === 'all' || form.data.batch_key !== '')
                            ? 'Everyone here has been told'
                            : 'Review and send…'}
                    </Button>
                </div>
            </form>
            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`Send to ${people(reach)}?`}
                description={
                    form.data.audience === 'all'
                        ? 'Every member in good standing with an email who has not been told about this event yet gets one email now.'
                        : `Members of the ${form.data.batch_key} batch with an email who have not been told yet get one email now.`
                }
                confirmLabel={`Send ${reach} ${reach === 1 ? 'email' : 'emails'}`}
                cancelLabel="Not yet"
                processing={form.processing}
                onConfirm={send}
            />
        </section>
    );
}

export default function EventNotices({ event, can, notices, announce }: Props) {
    const [onlyFailed, setOnlyFailed] = useState(false);
    const shown = onlyFailed ? notices.filter((n) => n.failed.length > 0) : notices;
    const notReached = notices.reduce((sum, n) => sum + n.failed.length, 0);

    return (
        <EventWorkspace event={event} can={can} tab="notices">
            <div className="flex flex-wrap items-start gap-6">
                <div className="min-w-0 flex-[3_1_28rem] space-y-6">
                    {announce ? (
                        <Announce event={event} announce={announce} />
                    ) : (
                        event.status === 'draft' && (
                            <p className="admin-panel text-muted-foreground rounded-xl border px-5 py-4 text-sm">
                                Once sales are open you can announce the event to members from here.
                            </p>
                        )
                    )}

                    <section className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <SectionLabel>Sent</SectionLabel>
                            {notReached > 0 && (
                                <div className="flex gap-1" role="group" aria-label="Show">
                                    {[false, true].map((value) => (
                                        <Button
                                            key={String(value)}
                                            size="sm"
                                            variant={onlyFailed === value ? 'secondary' : 'ghost'}
                                            aria-pressed={onlyFailed === value}
                                            onClick={() => setOnlyFailed(value)}
                                        >
                                            {value ? `Not reached (${notReached})` : 'All'}
                                        </Button>
                                    ))}
                                </div>
                            )}
                        </div>
                        {shown.length === 0 ? (
                            <p className="admin-panel text-muted-foreground rounded-xl border px-5 py-4 text-sm">
                                Nothing has been sent about this event yet.
                            </p>
                        ) : (
                            <ol className="admin-panel divide-y rounded-xl border">
                                {shown.map((n) => {
                                    const Icon = kindIcon[n.kind] ?? BellRing;
                                    return (
                                        <li key={n.key} className="flex gap-3 px-5 py-4">
                                            <Icon className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
                                            <div className="min-w-0 flex-1 space-y-1">
                                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                                    <span className="font-semibold">{n.title}</span>
                                                    <span className="text-muted-foreground text-sm">{formatWhen(n.at)}</span>
                                                </div>
                                                <p className="text-sm">
                                                    {n.to && n.failed.length === 0 ? `To ${n.to}` : `${n.sent} sent`}
                                                    {n.failed.length > 0 && (
                                                        <span className="font-semibold text-red-700 dark:text-red-400">
                                                            {' '}
                                                            · {n.failed.length} not reached
                                                        </span>
                                                    )}
                                                </p>
                                                {n.failed.length > 0 && (
                                                    <ul className="bg-muted/40 mt-2 rounded-lg px-4 py-2 text-sm">
                                                        {n.failed.map((f, i) => (
                                                            <li key={i} className="flex flex-wrap justify-between gap-2 py-1">
                                                                <span className="font-medium">{f.name}</span>
                                                                <span className="text-muted-foreground">
                                                                    {[f.phone, f.email, f.reason].filter(Boolean).join(' · ')}
                                                                </span>
                                                            </li>
                                                        ))}
                                                    </ul>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ol>
                        )}
                    </section>
                </div>

                <aside className="admin-panel min-w-0 flex-[2_1_18rem] space-y-3 rounded-xl border p-5 text-sm">
                    <h2 className="font-bold">Sent without you</h2>
                    <ul className="text-muted-foreground space-y-2">
                        <li>
                            <span className="text-foreground font-medium">Reminders</span> to ticket holders two days before and on the morning of the
                            event, at 7 am.
                        </li>
                        <li>
                            <span className="text-foreground font-medium">Tasks:</span> to the person when a task is given, the day before it is due
                            and when it is overdue. Overdue tasks also go to the event admins.
                        </li>
                        <li>
                            <span className="text-foreground font-medium">Expenses</span> entered by an event admin go to the treasurer to verify.
                        </li>
                        <li>
                            <span className="text-foreground font-medium">Thank-yous</span> to sponsors and donors when their gift is recorded, unless
                            you untick it.
                        </li>
                        <li>
                            <span className="text-foreground font-medium">Cancelling or moving</span> the event tells every ticket holder.
                        </li>
                    </ul>
                    <p className="text-muted-foreground">
                        Nobody gets the same notice twice. People without an email are listed so someone can call them.
                    </p>
                </aside>
            </div>
        </EventWorkspace>
    );
}
