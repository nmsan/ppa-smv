import EventWorkspace from '@/components/admin/events/event-workspace';
import SectionLabel from '@/components/admin/section-label';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type EventCan, type EventDetails, formatWhen } from '@/types/events';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, ExternalLink, Plus, ScanLine, Ticket, X } from 'lucide-react';

interface Need {
    key: string;
    title: string;
    detail: string;
    tab: 'tickets' | 'refunds' | 'tasks' | 'money' | 'notices' | null;
}

interface NoticeRow {
    kind: 'cancelled' | 'rescheduled';
    title: string;
    at: string;
    sent: number;
    failed: { name: string; email: string | null; phone: string | null; reason: string | null }[];
}

interface Props {
    event: EventDetails;
    can: EventCan;
    summary: {
        people_sold: number;
        capacity: number | null;
        places_left: number | null;
        income_cents: number;
        sales: number;
        admitted: number;
        ticket_types: number;
        tasks_done: number;
        tasks_total: number;
    };
    needs: Need[];
    notices: NoticeRow[];
    admins: { id: number; name: string; email: string }[];
    public_url: string;
    gate_url: string;
}

function Tile({ label, value, detail, fill, href }: { label: string; value: string; detail: string; fill?: number; href?: string }) {
    const body = (
        <>
            <span className="text-muted-foreground text-sm font-semibold">{label}</span>
            <span className="text-3xl font-extrabold tracking-tight tabular-nums">{value}</span>
            {fill !== undefined && (
                <span className="bg-muted h-1.5 overflow-hidden rounded-full" aria-hidden>
                    <span className="bg-primary block h-1.5" style={{ width: `${Math.min(100, Math.round(fill * 100))}%` }} />
                </span>
            )}
            <span className="text-muted-foreground text-sm">{detail}</span>
        </>
    );
    const className = 'admin-panel flex flex-col gap-2 rounded-xl border p-5';

    return href ? (
        <Link href={href} className={cn(className, 'hover:border-primary/40 transition-colors')}>
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}

function Admins({ eventId, admins, canAppoint }: { eventId: string; admins: Props['admins']; canAppoint: boolean }) {
    const form = useForm({ email: '' });
    const { errors } = usePage().props as { errors: Record<string, string> };
    const save = (emails: string[], onSuccess?: () => void) =>
        router.put(route('admin.events.admins', eventId), { emails }, { preserveScroll: true, onSuccess });

    return (
        <section className="admin-panel space-y-3 rounded-xl border p-5">
            <div>
                <h2 className="font-bold">Event admins</h2>
                <p className="text-muted-foreground text-sm">They manage this event's ticket types and sales, and open or close sales.</p>
            </div>
            <ul className="divide-y">
                {admins.length === 0 && <li className="text-muted-foreground py-2 text-sm">No event admins yet.</li>}
                {admins.map((a) => (
                    <li key={a.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                        <span className="flex items-center gap-3">
                            <span
                                className="bg-accent text-accent-foreground flex size-8 items-center justify-center rounded-full text-xs font-bold"
                                aria-hidden
                            >
                                {a.name
                                    .split(' ')
                                    .map((w) => w[0])
                                    .slice(0, 2)
                                    .join('')}
                            </span>
                            <span>
                                <span className="font-medium">{a.name}</span>
                                <span className="text-muted-foreground block text-xs">{a.email}</span>
                            </span>
                        </span>
                        {canAppoint && (
                            <Button
                                variant="ghost"
                                size="sm"
                                aria-label={`Remove ${a.name}`}
                                onClick={() => save(admins.filter((x) => x.id !== a.id).map((x) => x.email))}
                            >
                                <X className="size-4" />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {canAppoint && (
                <form
                    className="flex flex-wrap items-start gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save([...admins.map((a) => a.email), form.data.email], () => form.reset());
                    }}
                >
                    <div className="grid min-w-56 flex-1 gap-1">
                        <Input
                            type="email"
                            aria-label="Email of the new event admin"
                            placeholder="Their sign-in email"
                            value={form.data.email}
                            onChange={(e) => form.setData('email', e.target.value)}
                        />
                        <InputError message={errors.emails} />
                    </div>
                    <Button type="submit" variant="outline">
                        <Plus className="size-4" /> Add admin
                    </Button>
                </form>
            )}
        </section>
    );
}

export default function EventOverview({ event, can, summary, needs, notices, admins, public_url, gate_url }: Props) {
    const needHref = (n: Need) =>
        n.tab === 'tickets'
            ? route('admin.events.tickets', event.id)
            : n.tab === 'refunds'
              ? route('admin.events.refunds')
              : n.tab === 'tasks'
                ? route('admin.events.tasks', event.id)
                : n.tab === 'money'
                  ? route('admin.events.money', event.id)
                  : n.tab === 'notices'
                    ? route('admin.events.notices', event.id)
                    : null;
    const live = event.status !== 'draft';

    return (
        <EventWorkspace
            event={event}
            can={can}
            tab="overview"
            action={
                can.sell && (
                    <Button asChild>
                        <Link href={route('admin.events.tickets', event.id)}>
                            <Ticket className="size-4" /> Sell tickets
                        </Link>
                    </Button>
                )
            }
        >
            <div className="grid grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] gap-4">
                <Tile
                    label="People"
                    value={summary.capacity === null ? `${summary.people_sold}` : `${summary.people_sold} / ${summary.capacity}`}
                    detail={summary.places_left === null ? 'No capacity set' : `${summary.places_left} places left`}
                    fill={summary.capacity ? summary.people_sold / summary.capacity : undefined}
                    href={route('admin.events.tickets', event.id)}
                />
                <Tile
                    label="Ticket income"
                    value={lkr(summary.income_cents)}
                    detail={`${summary.sales} ${summary.sales === 1 ? 'sale' : 'sales'}`}
                    href={route('admin.events.tickets', event.id)}
                />
                <Tile
                    label="At the gate"
                    value={`${summary.admitted}`}
                    detail={summary.people_sold > 0 ? `of ${summary.people_sold} let in` : 'Nobody let in yet'}
                    fill={summary.people_sold > 0 ? summary.admitted / summary.people_sold : undefined}
                />
                <Tile
                    label="Tasks"
                    value={summary.tasks_total === 0 ? '–' : `${summary.tasks_done} / ${summary.tasks_total}`}
                    detail={summary.tasks_total === 0 ? 'No tasks yet' : 'done'}
                    fill={summary.tasks_total > 0 ? summary.tasks_done / summary.tasks_total : undefined}
                    href={route('admin.events.tasks', event.id)}
                />
            </div>

            <div className="flex flex-wrap items-start gap-6">
                <section className="admin-panel min-w-0 flex-[3_1_26rem] rounded-xl border">
                    <h2 className="px-5 pt-5 font-bold">Needs you</h2>
                    <p className="text-muted-foreground px-5 pb-3 text-sm">Only what someone has to do now.</p>
                    {needs.length === 0 ? (
                        <p className="flex items-center gap-2 border-t px-5 py-4 text-sm">
                            <CheckCircle2 className="size-4 text-green-700 dark:text-green-400" aria-hidden /> Nothing needs you right now.
                        </p>
                    ) : (
                        <ul>
                            {needs.map((n) => {
                                const href = needHref(n);
                                const inner = (
                                    <>
                                        <span className="mt-1.5 size-2.5 shrink-0 rounded-full bg-amber-600" aria-hidden />
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-sm font-semibold">{n.title}</span>
                                            <span className="text-muted-foreground block text-sm">{n.detail}</span>
                                        </span>
                                        {href && <ChevronRight className="text-muted-foreground mt-1 size-4 shrink-0" aria-hidden />}
                                    </>
                                );
                                return (
                                    <li key={n.key} className="border-t">
                                        {href ? (
                                            <Link href={href} className="hover:bg-muted/40 flex gap-3 px-5 py-3">
                                                {inner}
                                            </Link>
                                        ) : (
                                            <div className="flex gap-3 px-5 py-3">{inner}</div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>

                <div className="flex min-w-0 flex-[2_1_20rem] flex-col gap-6">
                    {live && (
                        <section className="admin-panel space-y-3 rounded-xl border p-5">
                            <h2 className="font-bold">Share with helpers</h2>
                            <div className="flex flex-wrap gap-2">
                                <Button variant="outline" asChild>
                                    <a href={public_url} target="_blank" rel="noreferrer">
                                        <ExternalLink className="size-4" /> Public ticket page
                                    </a>
                                </Button>
                                <Button variant="outline" asChild>
                                    <a
                                        href={gate_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        title="Share this link with the committee members at the entrance"
                                    >
                                        <ScanLine className="size-4" /> Gate scanner
                                    </a>
                                </Button>
                            </div>
                        </section>
                    )}
                    <Admins eventId={event.id} admins={admins} canAppoint={can.appoint_admins} />
                </div>
            </div>

            {notices.length > 0 && (
                <section className="space-y-3">
                    <SectionLabel>Notices sent</SectionLabel>
                    <ul className="admin-panel divide-y rounded-xl border">
                        {notices.map((n) => (
                            <li key={`${n.kind}-${n.at}`} className="space-y-2 px-5 py-4">
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <span className="font-semibold">{n.title}</span>
                                    <span className="text-muted-foreground text-sm">{formatWhen(n.at)}</span>
                                </div>
                                <p className="text-sm">
                                    {n.sent} sent
                                    {n.failed.length > 0 && (
                                        <span className="font-semibold text-red-700 dark:text-red-400"> · {n.failed.length} not reached</span>
                                    )}
                                </p>
                                {n.failed.length > 0 && (
                                    <ul className="bg-muted/40 rounded-lg px-4 py-2 text-sm">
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
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </EventWorkspace>
    );
}
