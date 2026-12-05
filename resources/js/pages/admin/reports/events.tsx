import FlashMessage from '@/components/domain/flash-message';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type EventStatus, formatWhen, statusClass } from '@/types/events';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface EventLine {
    id: string;
    name: string;
    starts_at: string;
    status: EventStatus;
    status_label: string;
    people: number;
    admitted: number;
    income_cents: number;
    expenses_cents: number;
    result_cents: number;
    outstanding_cents: number;
}

interface Props {
    from: string;
    to: string;
    events: EventLine[];
    totals: {
        events: number;
        cancelled: number;
        people: number;
        admitted: number;
        income_cents: number;
        expenses_cents: number;
        result_cents: number;
    };
    upcoming: {
        id: string;
        name: string;
        starts_at: string;
        status: EventStatus;
        status_label: string;
        people: number;
        capacity: number | null;
        places_left: number | null;
    }[];
    years: { year: number; events: number; held: number; admitted: number; raised_cents: number }[];
}

function Signed({ cents }: { cents: number }) {
    return (
        <span className={cn('tabular-nums', cents < 0 && 'text-red-700 dark:text-red-400')}>
            {cents < 0 ? '−' : ''}
            {lkr(Math.abs(cents))}
        </span>
    );
}

function Tile({ label, value, detail }: { label: string; value: React.ReactNode; detail?: string }) {
    return (
        <div className="admin-panel flex flex-col gap-1 rounded-xl border p-5">
            <span className="text-muted-foreground text-sm font-semibold">{label}</span>
            <span className="text-2xl font-extrabold tracking-tight">{value}</span>
            {detail && <span className="text-muted-foreground text-sm">{detail}</span>}
        </div>
    );
}

/** Every event in a date range side by side, what is coming up, and a line for each year for the AGM. */
export default function EventsReport({ from, to, events, totals, upcoming, years }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [range, setRange] = useState({ from, to });
    const thisYear = new Date().getFullYear();

    const apply = (e?: FormEvent, next = range) => {
        e?.preventDefault();
        router.get(route('admin.reports.events'), next, { preserveScroll: true, preserveState: true });
    };
    const preset = (year: number) => {
        const next = { from: `${year}-01-01`, to: `${year}-12-31` };
        setRange(next);
        apply(undefined, next);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Events', href: '/admin/events' },
                { title: 'Events report', href: route('admin.reports.events') },
            ]}
        >
            <Head title="Events report" />
            <div className="space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <HeadingSmall
                        title="Events report"
                        description="Every event side by side: people, money and the result. For committee meetings and the AGM."
                    />
                    <Button variant="outline" asChild>
                        <a href={route('admin.reports.events.export', { from, to })}>
                            <Download className="size-4" /> Download (CSV)
                        </a>
                    </Button>
                </div>
                <FlashMessage />

                <form onSubmit={apply} className="admin-panel flex flex-wrap items-end gap-3 rounded-xl border p-4">
                    <div className="grid gap-1">
                        <Label htmlFor="from">From</Label>
                        <Input id="from" type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor="to">To</Label>
                        <Input id="to" type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
                        <InputError message={errors.to} />
                    </div>
                    <Button type="submit">Show</Button>
                    <div className="flex gap-1" role="group" aria-label="Quick ranges">
                        {[thisYear, thisYear - 1].map((y) => (
                            <Button key={y} type="button" variant="ghost" size="sm" onClick={() => preset(y)}>
                                {y}
                            </Button>
                        ))}
                    </div>
                </form>

                <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">
                    <Tile
                        label="Events"
                        value={totals.events}
                        detail={totals.cancelled > 0 ? `and ${totals.cancelled} cancelled` : 'none cancelled'}
                    />
                    <Tile label="People" value={totals.people} detail={`${totals.admitted} came`} />
                    <Tile label="Income" value={lkr(totals.income_cents)} detail={`Expenses ${lkr(totals.expenses_cents)}`} />
                    <Tile
                        label={totals.result_cents >= 0 ? 'Surplus' : 'Deficit'}
                        value={<Signed cents={totals.result_cents} />}
                        detail="Cancelled events left out"
                    />
                </div>

                <section className="space-y-3">
                    <h2 className="font-bold">Events</h2>
                    {events.length === 0 ? (
                        <p className="admin-panel text-muted-foreground rounded-xl border px-5 py-4 text-sm">No events in these dates.</p>
                    ) : (
                        <div className="admin-panel overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="text-muted-foreground text-left text-xs">
                                    <tr className="border-b">
                                        <th className="px-4 py-2 font-semibold">Event</th>
                                        <th className="px-4 py-2 font-semibold">Status</th>
                                        <th className="px-4 py-2 text-right font-semibold">People</th>
                                        <th className="px-4 py-2 text-right font-semibold">Came</th>
                                        <th className="px-4 py-2 text-right font-semibold">Income</th>
                                        <th className="px-4 py-2 text-right font-semibold">Expenses</th>
                                        <th className="px-4 py-2 text-right font-semibold">Result</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {events.map((e) => (
                                        <tr key={e.id} className={cn('border-b last:border-0', e.status === 'cancelled' && 'text-muted-foreground')}>
                                            <td className="px-4 py-2">
                                                <Link href={route('admin.events.reports', e.id)} className="font-medium hover:underline">
                                                    {e.name}
                                                </Link>
                                                <span className="text-muted-foreground block text-xs">{formatWhen(e.starts_at)}</span>
                                            </td>
                                            <td className="px-4 py-2">
                                                <span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold', statusClass[e.status])}>
                                                    {e.status_label}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">{e.people}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{e.admitted}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{lkr(e.income_cents)}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{lkr(e.expenses_cents)}</td>
                                            <td className="px-4 py-2 text-right font-semibold">
                                                <Signed cents={e.result_cents} />
                                                {e.outstanding_cents > 0 && (
                                                    <span className="text-muted-foreground block text-xs font-normal">
                                                        +{lkr(e.outstanding_cents)} to come
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <div className="flex flex-wrap items-start gap-6">
                    <section className="min-w-0 flex-[1_1_22rem] space-y-3">
                        <h2 className="font-bold">Coming up</h2>
                        {upcoming.length === 0 ? (
                            <p className="admin-panel text-muted-foreground rounded-xl border px-5 py-4 text-sm">No events planned.</p>
                        ) : (
                            <ul className="admin-panel divide-y rounded-xl border">
                                {upcoming.map((u) => (
                                    <li key={u.id}>
                                        <Link
                                            href={route('admin.events.show', u.id)}
                                            className="hover:bg-muted/40 flex flex-wrap items-center justify-between gap-2 px-5 py-3"
                                        >
                                            <span>
                                                <span className="block font-medium">{u.name}</span>
                                                <span className="text-muted-foreground text-xs">{formatWhen(u.starts_at)}</span>
                                            </span>
                                            <span className="text-right text-sm">
                                                <span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold', statusClass[u.status])}>
                                                    {u.status_label}
                                                </span>
                                                <span className="text-muted-foreground block text-xs">
                                                    {u.capacity ? `${u.people} of ${u.capacity} sold` : `${u.people} sold`}
                                                </span>
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="min-w-0 flex-[1_1_22rem] space-y-3">
                        <h2 className="font-bold">Year by year</h2>
                        {years.length === 0 ? (
                            <p className="admin-panel text-muted-foreground rounded-xl border px-5 py-4 text-sm">No events yet.</p>
                        ) : (
                            <div className="admin-panel overflow-x-auto rounded-xl border">
                                <table className="w-full text-sm">
                                    <thead className="text-muted-foreground text-left text-xs">
                                        <tr className="border-b">
                                            <th className="px-4 py-2 font-semibold">Year</th>
                                            <th className="px-4 py-2 text-right font-semibold">Held</th>
                                            <th className="px-4 py-2 text-right font-semibold">Came</th>
                                            <th className="px-4 py-2 text-right font-semibold">Net raised</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {years.map((y) => (
                                            <tr key={y.year} className="border-b last:border-0">
                                                <td className="px-4 py-2 font-medium">
                                                    <button type="button" className="hover:underline" onClick={() => preset(y.year)}>
                                                        {y.year}
                                                    </button>
                                                </td>
                                                <td className="px-4 py-2 text-right tabular-nums">
                                                    {y.held}
                                                    {y.events > y.held && <span className="text-muted-foreground"> of {y.events}</span>}
                                                </td>
                                                <td className="px-4 py-2 text-right tabular-nums">{y.admitted}</td>
                                                <td className="px-4 py-2 text-right font-semibold">
                                                    <Signed cents={y.raised_cents} />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <p className="text-muted-foreground text-xs">Net raised counts events marked as held: their income less their expenses.</p>
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
