import { PageHeader, panel } from '@/components/accounts/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Cell = string | number | null;
type Column = { label: string; kind: 'text' | 'money' | 'date' };
type Row = { cells: Cell[]; style: 'line' | 'heading' | 'detail' | 'subtotal' | 'total'; entry_id: string | null };
type Table = { heading: string | null; columns: Column[]; rows: Row[] };
type Report = { key: string; title: string; period: string; notes: string[]; tables: Table[] };

interface Props {
    report: Report;
    reports: { key: string; label: string }[];
    filters: { year: string; from: string; to: string; account_id: string | null };
    years: { value: number; label: string }[];
    accounts: { id: string; name: string }[];
    can: { see_books: boolean };
}

/** Rupees with two decimals; a negative amount in brackets, as accounts are printed. */
function rupees(cents: number) {
    const text = (Math.abs(cents) / 100).toLocaleString('en-LK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return cents < 0 ? `(${text})` : text;
}

function show(value: Cell, kind: Column['kind']) {
    if (value === null) return '';
    if (kind === 'money') return rupees(Number(value));
    if (kind === 'date') return formatDate(String(value));
    return String(value);
}

/** Reports that take any dates rather than a whole year. */
const BY_DATES = ['receipts-and-payments', 'ledger'];

function ReportTable({ table, canOpen }: { table: Table; canOpen: boolean }) {
    return (
        <section className="space-y-2">
            {table.heading && <h3 className="text-sm font-semibold">{table.heading}</h3>}
            <div className={`${panel} overflow-x-auto`}>
                <table className="w-full text-sm">
                    <thead className="bg-muted/50">
                        <tr className="text-xs">
                            {table.columns.map((c, i) => (
                                <th key={i} className={cn('px-3 py-2 font-medium', c.kind === 'money' ? 'text-right' : 'text-left')}>
                                    {c.label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {table.rows.length === 0 && (
                            <tr className="border-t">
                                <td colSpan={table.columns.length} className="text-muted-foreground px-3 py-2">
                                    Nothing to show.
                                </td>
                            </tr>
                        )}
                        {table.rows.map((row, r) => (
                            <tr
                                key={r}
                                className={cn(
                                    'border-t align-top',
                                    row.style === 'heading' && 'font-semibold',
                                    row.style === 'subtotal' && 'font-medium',
                                    row.style === 'total' && 'border-foreground border-t-2 font-semibold',
                                    row.style === 'detail' && 'text-muted-foreground italic',
                                )}
                            >
                                {table.columns.map((c, i) => (
                                    <td
                                        key={i}
                                        className={cn(
                                            'px-3 py-1.5',
                                            c.kind === 'money' && 'text-right whitespace-nowrap tabular-nums',
                                            c.kind === 'date' && 'whitespace-nowrap',
                                            i === 0 && row.style === 'detail' && 'pl-8',
                                        )}
                                    >
                                        {(c.label === 'No.' || c.label === 'Entry') && row.entry_id && canOpen ? (
                                            <Link href={route('admin.accounts.entries.show', row.entry_id)} className="underline">
                                                {show(row.cells[i], c.kind)}
                                            </Link>
                                        ) : (
                                            show(row.cells[i], c.kind)
                                        )}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/** The association's reports: the yearly accounts, the event funds, and what the auditor asks for. Each can be printed or taken to Excel. */
export default function Reports({ report, reports, filters, years, accounts, can }: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const byDates = BY_DATES.includes(report.key);
    const query = {
        year: filters.year,
        ...(byDates ? { from: filters.from, to: filters.to } : {}),
        ...(filters.account_id ? { account_id: filters.account_id } : {}),
    };
    const go = (changes: Record<string, string | null>, key = report.key) =>
        router.get(route('admin.accounts.reports.show', key), { ...query, ...changes }, { preserveState: false });
    const applyDates: FormEventHandler = (e) => {
        e.preventDefault();
        go({ from, to });
    };
    const breadcrumbs: BreadcrumbItem[] = [
        ...(can.see_books ? [{ title: 'Accounts', href: '/admin/accounts' }] : []),
        { title: 'Reports', href: route('admin.accounts.reports.index') },
        { title: report.title, href: route('admin.accounts.reports.show', report.key) },
    ];
    const year = filters.year === 'all' ? null : filters.year;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={report.title} />
            <div className="space-y-6 p-4">
                <nav aria-label="Reports" className="flex flex-wrap gap-2 text-sm">
                    {reports.map((r) => (
                        <Link
                            key={r.key}
                            href={route('admin.accounts.reports.show', {
                                report: r.key,
                                year: filters.year === 'all' ? undefined : filters.year,
                            })}
                            aria-current={r.key === report.key ? 'page' : undefined}
                            className={cn(
                                'rounded-full border px-3.5 py-1.5 font-medium transition-colors',
                                r.key === report.key ? 'bg-primary text-primary-foreground border-transparent' : 'hover:bg-muted',
                            )}
                        >
                            {r.label}
                        </Link>
                    ))}
                </nav>

                <PageHeader title={report.title} description={`${report.period} · amounts in rupees`}>
                    <Button size="sm" variant="outline" asChild>
                        <a
                            href={route('admin.accounts.reports.download', { report: report.key, format: 'pdf', ...query })}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <FileText className="size-4" /> PDF
                        </a>
                    </Button>
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('admin.accounts.reports.download', { report: report.key, format: 'xlsx', ...query })}>
                            <Download className="size-4" /> Excel
                        </a>
                    </Button>
                </PageHeader>

                {report.key !== 'policies' && (years.length > 0 || byDates) && (
                    <div className={`${panel} flex flex-wrap items-end gap-4 p-4 text-sm`}>
                        {years.length > 0 && (
                            <div className="grid gap-1">
                                <Label htmlFor="year">Financial year</Label>
                                <select
                                    id="year"
                                    className="border-input bg-background h-9 rounded-md border px-2"
                                    value={filters.year}
                                    onChange={(e) => go({ year: e.target.value, from: null, to: null })}
                                >
                                    {report.key === 'event-funds' && <option value="all">All years</option>}
                                    {years.map((y) => (
                                        <option key={y.value} value={String(y.value)}>
                                            {y.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                        {byDates && (
                            <form onSubmit={applyDates} className="flex flex-wrap items-end gap-2">
                                <div className="grid gap-1">
                                    <Label htmlFor="from">From</Label>
                                    <Input id="from" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
                                </div>
                                <div className="grid gap-1">
                                    <Label htmlFor="to">To</Label>
                                    <Input id="to" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
                                </div>
                                <Button type="submit" size="sm" variant="outline">
                                    Show
                                </Button>
                            </form>
                        )}
                        {report.key === 'ledger' && (
                            <div className="grid gap-1">
                                <Label htmlFor="account_id">Account</Label>
                                <select
                                    id="account_id"
                                    className="border-input bg-background h-9 rounded-md border px-2"
                                    value={filters.account_id ?? ''}
                                    onChange={(e) => go({ account_id: e.target.value || null })}
                                >
                                    <option value="">Every account</option>
                                    {accounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                        {year && (
                            <p className="text-muted-foreground self-center">
                                The yearly accounts for {years.find((y) => String(y.value) === year)?.label ?? year}:{' '}
                                <a
                                    href={route('admin.accounts.reports.accounts', { year, format: 'pdf' })}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="underline"
                                >
                                    PDF
                                </a>{' '}
                                ·{' '}
                                <a href={route('admin.accounts.reports.accounts', { year, format: 'xlsx' })} className="underline">
                                    Excel
                                </a>
                            </p>
                        )}
                    </div>
                )}

                {report.key === 'policies' ? (
                    <ul className="max-w-3xl space-y-3 text-sm">
                        {report.tables[0]?.rows.map((row, i) => (
                            <li key={i}>
                                <span className="font-semibold">{row.cells[0]}.</span> {row.cells[1]}
                            </li>
                        ))}
                    </ul>
                ) : (
                    report.tables.map((table, i) => <ReportTable key={i} table={table} canOpen={can.see_books} />)
                )}

                {report.notes.length > 0 && (
                    <ul className="text-muted-foreground space-y-1 text-xs">
                        {report.notes.map((n) => (
                            <li key={n}>{n}</li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
