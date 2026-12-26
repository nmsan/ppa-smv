import { Field } from '@/components/accounts/forms';
import { Empty, Notice, PageHeader, panel, Status } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
import FlashMessage from '@/components/domain/flash-message';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Import = {
    id: string;
    file_name: string;
    entry_count: number;
    first_date: string;
    last_date: string;
    imported_by: string | null;
    imported_at: string;
    signed_off_by: string | null;
    signed_off_at: string | null;
    can_sign_off: boolean;
};

type Check = {
    dry_run: boolean;
    ok: boolean;
    errors: string[];
    entries: { ref: string; number: string; date: string; kind: string; description: string; banked_cents: number }[];
    events_created: string[];
    trial_balance: { name: string; debit_cents: number; credit_cents: number }[];
    balances: { name: string; cents: number }[];
    as_of: string | null;
};

interface Props {
    can: { keep: boolean; sign_off: boolean };
    opens_on: string | null;
    money_accounts: { code: string; name: string; kind: string | null }[];
    imports: Import[];
    check: Check | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Bring in the spreadsheet', href: '/admin/accounts/imports' },
];

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/** Step 1: an exported tab in, a first mapping file out (a download, so it goes by fetch rather than Inertia). */
function DraftMapping({ props }: { props: Props }) {
    const [layout, setLayout] = useState<'bank_details' | 'cash_book'>('bank_details');
    const [sheet, setSheet] = useState<File | null>(null);
    const [from, setFrom] = useState(props.opens_on ?? '');
    const [account, setAccount] = useState('bank');
    const [prefix, setPrefix] = useState('E04');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit: FormEventHandler = async (e) => {
        e.preventDefault();
        setBusy(true);
        setErrors({});
        const body = new FormData();
        if (sheet) body.append('sheet', sheet);
        body.append('layout', layout);
        body.append('from', from);
        body.append('account', account);
        if (layout === 'cash_book') body.append('prefix', prefix);
        try {
            const res = await fetch(route('admin.accounts.imports.draft'), {
                method: 'POST',
                body,
                headers: { 'X-XSRF-TOKEN': csrfToken(), Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) {
                const json = await res.json().catch(() => ({}));
                const found: Record<string, string> = {};
                for (const [field, messages] of Object.entries((json.errors ?? {}) as Record<string, string[] | string>)) {
                    found[field] = Array.isArray(messages) ? messages[0] : messages;
                }
                setErrors(Object.keys(found).length > 0 ? found : { sheet: json.message ?? 'The mapping could not be drafted.' });
                return;
            }
            const name = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'mapping.csv';
            const url = URL.createObjectURL(await res.blob());
            const a = document.createElement('a');
            a.href = url;
            a.download = name;
            a.click();
            URL.revokeObjectURL(url);
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className={`${panel} space-y-4 p-5`}>
            <div className="space-y-1">
                <h2 className="flex items-center gap-2 font-semibold">
                    <span className="bg-primary text-primary-foreground inline-flex size-6 items-center justify-center rounded-full text-xs">1</span>
                    Draft a mapping
                </h2>
                <p className="text-muted-foreground text-sm">
                    Export a tab of the spreadsheet (File → Download → CSV) and get back a mapping file with a row for each line. Only what is certain
                    is filled in: bank charges, cash withdrawals and the bank's reversals. NICs, phone and account numbers are left out.
                </p>
            </div>
            <fieldset className="flex flex-wrap gap-4 text-sm">
                <legend className="sr-only">Which tab</legend>
                {[
                    ['bank_details', 'The Bank Details tab'],
                    ['cash_book', "An event's cash book (its cash columns)"],
                ].map(([value, label]) => (
                    <label key={value} className="flex items-center gap-2">
                        <input
                            type="radio"
                            name="layout"
                            checked={layout === value}
                            onChange={() => {
                                setLayout(value as typeof layout);
                                setAccount(value === 'bank_details' ? 'bank' : 'cash-treasurer');
                            }}
                        />
                        {label}
                    </label>
                ))}
            </fieldset>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Field id="sheet" label="The exported tab" error={errors.sheet ?? errors.file}>
                    <Input id="sheet" type="file" accept=".csv,.xlsx" onChange={(e) => setSheet(e.target.files?.[0] ?? null)} />
                </Field>
                <Field id="from" label="From" error={errors.from} hint="Lines before this are left out">
                    <DatePicker id="from" value={from} onChange={(v) => setFrom(v)} />
                </Field>
                <Field id="account" label="Into which account" error={errors.account}>
                    <select
                        id="account"
                        className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                        value={account}
                        onChange={(e) => setAccount(e.target.value)}
                    >
                        {props.money_accounts
                            .filter((a) => (layout === 'bank_details' ? a.kind === 'bank' : a.kind === 'cash'))
                            .map((a) => (
                                <option key={a.code} value={a.code}>
                                    {a.name}
                                </option>
                            ))}
                    </select>
                </Field>
                {layout === 'cash_book' && (
                    <Field id="prefix" label="Refs start with" error={errors.prefix}>
                        <Input id="prefix" value={prefix} onChange={(e) => setPrefix(e.target.value)} />
                    </Field>
                )}
            </div>
            <Button type="submit" disabled={busy || !sheet}>
                <Download className="size-4" /> Draft the mapping
            </Button>
        </form>
    );
}

/** Step 2: the checked mapping in, a dry run first, then the real thing. */
function BringIn() {
    const form = useForm<{ mapping: File | null; events: File | null; dry_run: boolean }>({ mapping: null, events: null, dry_run: true });
    const send = (dryRun: boolean) => {
        form.transform((d) => ({ ...d, dry_run: dryRun }));
        form.post(route('admin.accounts.imports.store'), { forceFormData: true, preserveScroll: true, preserveState: true });
    };
    const { props } = usePage<{ check: Check | null }>();
    const checked = props.check?.ok && props.check.dry_run;

    return (
        <section className={`${panel} space-y-4 p-5`}>
            <div className="space-y-1">
                <h2 className="flex items-center gap-2 font-semibold">
                    <span className="bg-primary text-primary-foreground inline-flex size-6 items-center justify-center rounded-full text-xs">2</span>
                    Check it, then bring it in
                </h2>
                <p className="text-muted-foreground text-sm">
                    Give each row its account, and split or gross up a line until its amounts add up to what was banked. The check posts everything as
                    it would be, shows the trial balance and the balances reached, and undoes it all. Agree those to the bank statement before
                    bringing it in.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="mapping" label="The checked mapping file" error={form.errors.mapping}>
                    <Input id="mapping" type="file" accept=".csv,.xlsx" onChange={(e) => form.setData('mapping', e.target.files?.[0] ?? null)} />
                </Field>
                <Field id="events" label="Events to create as held (optional)" error={form.errors.events} hint="Columns: name, held_on, venue">
                    <Input id="events" type="file" accept=".csv,.xlsx" onChange={(e) => form.setData('events', e.target.files?.[0] ?? null)} />
                </Field>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="button" variant="outline" disabled={form.processing || !form.data.mapping} onClick={() => send(true)}>
                    Check (changes nothing)
                </Button>
                <Button type="button" disabled={form.processing || !form.data.mapping || !checked} onClick={() => send(false)}>
                    Bring it in
                </Button>
            </div>
        </section>
    );
}

function CheckResult({ check }: { check: Check }) {
    if (!check.ok) {
        return (
            <section className="space-y-2 rounded-xl border border-red-300 bg-red-50 p-4 dark:border-red-500/40 dark:bg-red-950/30">
                <h2 className="font-semibold">Nothing was brought in. Put these right in the mapping file:</h2>
                <ul className="list-disc space-y-1 pl-5 text-sm">
                    {check.errors.map((e) => (
                        <li key={e}>{e}</li>
                    ))}
                </ul>
            </section>
        );
    }

    return (
        <section className="space-y-4">
            <Notice tone="done">
                <span className="font-medium">{check.dry_run ? 'The check passed. Nothing has been kept yet.' : 'Brought in.'}</span>{' '}
                {check.entries.length} entries
                {check.events_created.length > 0 && `, and the events ${check.events_created.join(', ')}`}.
            </Notice>
            <div className="grid gap-4 lg:grid-cols-2">
                <div className={`${panel} p-4`}>
                    <h3 className="mb-2 text-sm font-semibold">Balances at {check.as_of ? formatDate(check.as_of) : 'the end'}</h3>
                    <ul className="space-y-1 text-sm">
                        {check.balances.map((b) => (
                            <li key={b.name} className="flex justify-between gap-4">
                                <span>{b.name}</span>
                                <span className="whitespace-nowrap tabular-nums">{lkr(b.cents, true)}</span>
                            </li>
                        ))}
                    </ul>
                </div>
                <div className={`${panel} p-4`}>
                    <h3 className="mb-2 text-sm font-semibold">Trial balance</h3>
                    <table className="w-full text-sm">
                        <tbody>
                            {check.trial_balance.map((r) => (
                                <tr key={r.name}>
                                    <td>{r.name}</td>
                                    <td className="text-right whitespace-nowrap tabular-nums">{r.debit_cents ? lkr(r.debit_cents, true) : ''}</td>
                                    <td className="text-right whitespace-nowrap tabular-nums">{r.credit_cents ? lkr(r.credit_cents, true) : ''}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
            <div className={`${panel} max-h-[32rem] overflow-auto`}>
                <table className="w-full text-sm">
                    <thead className="bg-muted sticky top-0 text-xs">
                        <tr>
                            <th className="px-3 py-2 text-left">Ref</th>
                            <th className="px-3 py-2 text-left">No.</th>
                            <th className="px-3 py-2 text-left">Date</th>
                            <th className="px-3 py-2 text-left">Entry</th>
                            <th className="px-3 py-2 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        {check.entries.map((e) => (
                            <tr key={e.ref} className="border-t">
                                <td className="px-3 py-1.5 whitespace-nowrap">{e.ref}</td>
                                <td className="px-3 py-1.5 whitespace-nowrap">{e.number}</td>
                                <td className="px-3 py-1.5 whitespace-nowrap">{formatDate(e.date)}</td>
                                <td className="px-3 py-1.5">
                                    {e.description}
                                    <span className="text-muted-foreground block text-xs">{e.kind}</span>
                                </td>
                                <td className="px-3 py-1.5 text-right whitespace-nowrap tabular-nums">{lkr(e.banked_cents, true)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/** Bringing in the spreadsheet: draft a mapping from a tab, check it, bring it in, and the reviewer signs it off. */
export default function Imports(props: Props) {
    const { can, imports, check, opens_on } = props;
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Bring in the spreadsheet" />
            <div className="space-y-6 p-4">
                <PageHeader
                    title="Bring in the spreadsheet"
                    description={
                        opens_on
                            ? `The books opened on ${formatDate(opens_on)}. Lines from then on can be brought in, with their sheet reference kept on each entry.`
                            : 'Enter the opening position on Accounts → Setup first.'
                    }
                />
                <FlashMessage />
                {errors.form && <Notice>{errors.form}</Notice>}
                {!opens_on && (
                    <Button variant="outline" asChild>
                        <Link href={route('admin.accounts.setup')}>Go to Setup</Link>
                    </Button>
                )}
                {can.keep && opens_on && (
                    <>
                        <DraftMapping props={props} />
                        <BringIn />
                    </>
                )}
                {check && <CheckResult check={check} />}

                <section className="space-y-3">
                    <SectionLabel>Brought in so far</SectionLabel>
                    {imports.length === 0 ? (
                        <Empty>Nothing yet.</Empty>
                    ) : (
                        <div className={`${panel} overflow-x-auto`}>
                            <table className="w-full text-sm">
                                <tbody>
                                    {imports.map((i) => (
                                        <tr key={i.id} className="border-t align-top first:border-t-0">
                                            <td className="px-3 py-2">
                                                {i.file_name}
                                                <span className="text-muted-foreground block text-xs">
                                                    {i.entry_count} entries, {formatDate(i.first_date)} to {formatDate(i.last_date)} · by{' '}
                                                    {i.imported_by} on {formatDate(i.imported_at)}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right text-xs">
                                                {i.signed_off_at ? (
                                                    <Status tone="done">Signed off by {i.signed_off_by}</Status>
                                                ) : i.can_sign_off ? (
                                                    <Button
                                                        size="sm"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            router.post(
                                                                route('admin.accounts.imports.sign-off', i.id),
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                    onStart: () => setBusy(true),
                                                                    onFinish: () => setBusy(false),
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Sign off
                                                    </Button>
                                                ) : (
                                                    <Status tone="waiting">Waiting for the finance reviewer</Status>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
