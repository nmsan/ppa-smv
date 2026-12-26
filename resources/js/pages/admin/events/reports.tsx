import EventWorkspace from '@/components/admin/events/event-workspace';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type EventCan, type EventDetails, shortDate } from '@/types/events';
import { Link } from '@inertiajs/react';
import { ChevronRight, Download, FileText } from 'lucide-react';
import { type ReactNode } from 'react';

interface CountCents {
    count: number;
    cents: number;
}

interface Props {
    event: EventDetails;
    can: EventCan;
    tickets: {
        people: number;
        revenue_cents: number;
        sales: number;
        capacity: number | null;
        types: { name: string; price_cents: number; people: number; revenue_cents: number; cancelled: number; left: number | null }[];
        methods: { method: string; sales: number; revenue_cents: number }[];
        days: { day: string; sales: number; people: number; revenue_cents: number }[];
    };
    participation: { people: number; admitted: number; no_shows: number | null; by_hour: { hour: string; admitted: number }[] };
    payments: { received: CountCents; pending_online: CountCents; refunds_due: CountCents; refunds_done: CountCents; voided_sales: CountCents };
    statement: {
        income: { actual_cents: number; budget_cents: number };
        expenses: { actual_cents: number; budget_cents: number; unverified_cents: number };
        result: { actual_cents: number; budget_cents: number };
        outstanding_cents: number;
    };
    support: {
        pledged_cents: number;
        sponsorship_cents: number;
        owed_cents: number;
        donation_cents: number;
        sponsors: number;
        donors: number;
        benefits: number;
        benefits_given: number;
    };
    tasks: {
        total: number;
        done: number;
        overdue: number;
        unassigned: number;
        by_person: { name: string; responsibility: string | null; total: number; done: number; overdue: number }[];
    };
}

const downloads = [
    { report: 'participants', label: 'Participant list', hint: 'Ticket numbers and names, for the gate' },
    { report: 'no-shows', label: 'No-shows', hint: 'Valid tickets nobody used' },
    { report: 'sales', label: 'Sales', hint: 'Every sale, voided ones with the reason' },
    { report: 'expenses', label: 'Expenses', hint: 'With whether each is verified' },
    { report: 'sponsors', label: 'Sponsors & donations', hint: 'Every gift received' },
];

function Panel({
    title,
    link,
    children,
    className,
}: {
    title: string;
    link?: { href: string; label: string };
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('admin-panel min-w-0 space-y-4 rounded-xl border p-5', className)}>
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="font-bold">{title}</h2>
                {link && (
                    <Link href={link.href} className="text-primary inline-flex items-center gap-1 text-sm font-medium hover:underline">
                        {link.label} <ChevronRight className="size-3.5" aria-hidden />
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}

function Figure({ label, value, detail, tone }: { label: string; value: string; detail?: string; tone?: 'good' | 'bad' }) {
    return (
        <div className="min-w-32 flex-1">
            <p className="text-muted-foreground text-sm">{label}</p>
            <p
                className={cn(
                    'mt-1 text-lg font-semibold whitespace-nowrap tabular-nums sm:text-2xl',
                    tone === 'good' && 'text-green-700 dark:text-green-400',
                    tone === 'bad' && 'text-red-700 dark:text-red-400',
                )}
            >
                {value}
            </p>
            {detail && <p className="text-muted-foreground text-sm">{detail}</p>}
        </div>
    );
}

function Meter({ value, of, label }: { value: number; of: number; label: string }) {
    const share = of > 0 ? Math.min(1, value / of) : 0;
    return (
        <div className="space-y-1">
            <div className="flex justify-between text-sm">
                <span>{label}</span>
                <span className="whitespace-nowrap tabular-nums">
                    {value} of {of}
                </span>
            </div>
            <div className="bg-muted h-2 overflow-hidden rounded-full" aria-hidden>
                <div className="bg-primary h-2 rounded-full" style={{ width: `${Math.round(share * 100)}%` }} />
            </div>
        </div>
    );
}

/** Horizontal bars, longest first is not imposed: rows keep their order (days, hours). */
function Bars({ rows, empty }: { rows: { label: string; value: number; text: string }[]; empty: string }) {
    if (rows.length === 0) return <p className="text-muted-foreground text-sm">{empty}</p>;
    const max = Math.max(...rows.map((r) => r.value), 1);
    return (
        <ul className="space-y-1.5">
            {rows.map((r) => (
                <li key={r.label} className="grid grid-cols-[5.5rem_1fr_auto] items-center gap-3 text-sm">
                    <span className="text-muted-foreground tabular-nums">{r.label}</span>
                    <span className="bg-muted h-2.5 overflow-hidden rounded-full" aria-hidden>
                        <span
                            className="bg-primary/80 block h-2.5 rounded-full"
                            style={{ width: `${Math.max(2, Math.round((r.value / max) * 100))}%` }}
                        />
                    </span>
                    <span className="whitespace-nowrap tabular-nums">{r.text}</span>
                </li>
            ))}
        </ul>
    );
}

function Row({ label, count, cents, note }: { label: string; count?: number; cents: number; note?: string }) {
    return (
        <div className="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
            <span>
                {label}
                {count !== undefined && <span className="text-muted-foreground"> · {count}</span>}
                {note && <span className="text-muted-foreground block text-xs">{note}</span>}
            </span>
            <span className="font-semibold whitespace-nowrap tabular-nums">{lkr(cents)}</span>
        </div>
    );
}

export default function EventReports({ event, can, tickets, participation, payments, statement, support, tasks }: Props) {
    const surplus = statement.result.actual_cents >= 0;
    const anySupport = support.pledged_cents + support.sponsorship_cents + support.donation_cents > 0;

    return (
        <EventWorkspace event={event} can={can} tab="reports">
            <section className="admin-panel rounded-xl border">
                <div className="flex flex-wrap items-center justify-between gap-3 px-5 pt-5 pb-3">
                    <div>
                        <h2 className="font-bold">Downloads</h2>
                        <p className="text-muted-foreground text-sm">Spreadsheets open in Excel. Names only: no phone numbers, emails or NICs.</p>
                    </div>
                    <a
                        href={route('admin.events.reports.statement', event.id)}
                        className="bg-primary text-primary-foreground hover:bg-primary/90 inline-flex min-h-10 items-center gap-2 rounded-md px-4 text-sm font-medium"
                    >
                        <FileText className="size-4" aria-hidden /> Statement (PDF)
                    </a>
                </div>
                <ul className="grid grid-cols-[repeat(auto-fill,minmax(14rem,1fr))] border-t">
                    {downloads.map((d) => (
                        <li key={d.report}>
                            <a
                                href={route('admin.events.reports.export', { event: event.id, report: d.report })}
                                className="hover:bg-muted/40 flex h-full items-start gap-3 px-5 py-3"
                            >
                                <Download className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
                                <span>
                                    <span className="block text-sm font-semibold">{d.label}</span>
                                    <span className="text-muted-foreground block text-xs">{d.hint}</span>
                                </span>
                            </a>
                        </li>
                    ))}
                </ul>
            </section>

            <div className="grid gap-6 lg:grid-cols-2">
                <Panel title="Ticket sales" link={{ href: route('admin.events.tickets', event.id), label: 'Tickets' }} className="lg:col-span-2">
                    <div className="flex flex-wrap gap-6">
                        <Figure
                            label="People"
                            value={tickets.capacity ? `${tickets.people} / ${tickets.capacity}` : `${tickets.people}`}
                            detail={tickets.capacity ? `${Math.max(0, tickets.capacity - tickets.people)} places left` : 'No capacity set'}
                        />
                        <Figure
                            label="Ticket income"
                            value={lkr(tickets.revenue_cents)}
                            detail={`${tickets.sales} ${tickets.sales === 1 ? 'sale' : 'sales'}`}
                        />
                        {tickets.methods.map((m) => (
                            <Figure
                                key={m.method}
                                label={m.method}
                                value={lkr(m.revenue_cents)}
                                detail={`${m.sales} ${m.sales === 1 ? 'sale' : 'sales'}`}
                            />
                        ))}
                    </div>
                    {tickets.types.length > 0 && (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr className="border-b">
                                        <th className="py-2 pr-3 font-semibold">Ticket type</th>
                                        <th className="py-2 pr-3 text-right font-semibold">Price</th>
                                        <th className="py-2 pr-3 text-right font-semibold">People</th>
                                        <th className="py-2 pr-3 text-right font-semibold">Income</th>
                                        <th className="py-2 pr-3 text-right font-semibold">Cancelled</th>
                                        <th className="py-2 text-right font-semibold">Left</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {tickets.types.map((t) => (
                                        <tr key={t.name} className="border-b last:border-0">
                                            <td className="py-2 pr-3 font-medium">{t.name}</td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap tabular-nums">{lkr(t.price_cents)}</td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap tabular-nums">{t.people}</td>
                                            <td className="py-2 pr-3 text-right whitespace-nowrap tabular-nums">{lkr(t.revenue_cents)}</td>
                                            <td className="text-muted-foreground py-2 pr-3 text-right whitespace-nowrap tabular-nums">
                                                {t.cancelled || '–'}
                                            </td>
                                            <td className="py-2 text-right whitespace-nowrap tabular-nums">{t.left ?? '–'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <div>
                        <h3 className="mb-2 text-sm font-semibold">Sales by day</h3>
                        <Bars
                            rows={tickets.days.map((d) => ({
                                label: shortDate(d.day, event.starts_at),
                                value: d.people,
                                text: `${d.people} · ${lkr(d.revenue_cents)}`,
                            }))}
                            empty="No sales yet."
                        />
                    </div>
                </Panel>

                <Panel title="Who came">
                    <Meter value={participation.admitted} of={participation.people} label="Let in at the gate" />
                    <p className="text-sm">
                        {participation.no_shows === null ? (
                            <span className="text-muted-foreground">No-shows are counted once the event starts.</span>
                        ) : (
                            <>
                                <span className="font-semibold">{participation.no_shows}</span>{' '}
                                {participation.no_shows === 1 ? 'no-show' : 'no-shows'}
                            </>
                        )}
                    </p>
                    <div>
                        <h3 className="mb-2 text-sm font-semibold">Arrivals by hour</h3>
                        <Bars
                            rows={participation.by_hour.map((h) => ({ label: h.hour, value: h.admitted, text: String(h.admitted) }))}
                            empty="Nobody let in yet."
                        />
                    </div>
                </Panel>

                <Panel title="Payments">
                    <div className="divide-y">
                        <Row label="Received" count={payments.received.count} cents={payments.received.cents} />
                        <Row
                            label="Online orders being paid"
                            count={payments.pending_online.count}
                            cents={payments.pending_online.cents}
                            note="Places held while the buyer pays"
                        />
                        <Row
                            label="Refunds due"
                            count={payments.refunds_due.count}
                            cents={payments.refunds_due.cents}
                            note="Paid online after places ran out"
                        />
                        <Row label="Refunded" count={payments.refunds_done.count} cents={payments.refunds_done.cents} />
                        <Row
                            label="Voided sales"
                            count={payments.voided_sales.count}
                            cents={payments.voided_sales.cents}
                            note="Not counted anywhere"
                        />
                    </div>
                </Panel>

                <Panel title="Income and expenses" link={{ href: route('admin.events.money', event.id), label: 'Money' }}>
                    <div className="flex flex-wrap gap-6">
                        <Figure label="Income" value={lkr(statement.income.actual_cents)} detail={`Budget ${lkr(statement.income.budget_cents)}`} />
                        <Figure
                            label="Expenses"
                            value={lkr(statement.expenses.actual_cents)}
                            detail={`Budget ${lkr(statement.expenses.budget_cents)}`}
                        />
                        <Figure
                            label={surplus ? 'Surplus' : 'Deficit'}
                            value={lkr(Math.abs(statement.result.actual_cents))}
                            tone={surplus ? 'good' : 'bad'}
                            detail={`Budgeted ${lkr(statement.result.budget_cents)}`}
                        />
                    </div>
                    {(statement.outstanding_cents > 0 || statement.expenses.unverified_cents > 0) && (
                        <ul className="text-muted-foreground space-y-1 text-sm">
                            {statement.outstanding_cents > 0 && <li>{lkr(statement.outstanding_cents)} still to come in.</li>}
                            {statement.expenses.unverified_cents > 0 && (
                                <li>{lkr(statement.expenses.unverified_cents)} of expenses not verified yet.</li>
                            )}
                        </ul>
                    )}
                </Panel>

                <Panel title="Sponsorship and donations" link={{ href: route('admin.events.sponsors', event.id), label: 'Sponsors' }}>
                    {anySupport ? (
                        <>
                            <div className="divide-y">
                                <Row label="Pledged" cents={support.pledged_cents} />
                                <Row label="Sponsorship received" count={support.sponsors} cents={support.sponsorship_cents} />
                                <Row label="Pledged, not yet received" cents={support.owed_cents} />
                                <Row label="Donations" count={support.donors} cents={support.donation_cents} />
                            </div>
                            {support.benefits > 0 && <Meter value={support.benefits_given} of={support.benefits} label="Sponsor benefits given" />}
                        </>
                    ) : (
                        <p className="text-muted-foreground text-sm">No sponsorships or donations yet.</p>
                    )}
                </Panel>

                <Panel title="Tasks" link={{ href: route('admin.events.tasks', event.id), label: 'Tasks' }}>
                    {tasks.total === 0 ? (
                        <p className="text-muted-foreground text-sm">No tasks yet.</p>
                    ) : (
                        <>
                            <Meter value={tasks.done} of={tasks.total} label="Done" />
                            <p className="text-sm">
                                {tasks.overdue > 0 ? (
                                    <span className="font-semibold text-red-700 dark:text-red-400">{tasks.overdue} overdue</span>
                                ) : (
                                    <span className="text-muted-foreground">Nothing overdue</span>
                                )}
                                {tasks.unassigned > 0 && <span className="text-muted-foreground"> · {tasks.unassigned} with nobody</span>}
                            </p>
                            {tasks.by_person.length > 0 && (
                                <ul className="divide-y text-sm">
                                    {tasks.by_person.map((p) => (
                                        <li key={p.name} className="flex flex-wrap items-baseline justify-between gap-2 py-2">
                                            <span>
                                                <span className="font-medium">{p.name}</span>
                                                {p.responsibility && <span className="text-muted-foreground"> · {p.responsibility}</span>}
                                            </span>
                                            <span className="whitespace-nowrap tabular-nums">
                                                {p.done} of {p.total} done
                                                {p.overdue > 0 && (
                                                    <span className="font-semibold text-red-700 dark:text-red-400"> · {p.overdue} overdue</span>
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </>
                    )}
                </Panel>
            </div>
        </EventWorkspace>
    );
}
