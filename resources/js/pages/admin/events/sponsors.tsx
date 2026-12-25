import { FundPicker, MoneyAccountPicker } from '@/components/accounts/books-pickers';
import EventWorkspace from '@/components/admin/events/event-workspace';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BooksChoices } from '@/types/accounts';
import { type EventCan, type EventDetails, shortDate } from '@/types/events';
import { router, useForm, usePage } from '@inertiajs/react';
import { HandCoins, Link2, Lock, Package, Plus, Search, X } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

interface SupporterRef {
    id: string;
    name: string;
    email: string | null;
    phone: string | null;
}

interface Line {
    id: string;
    supporter: SupporterRef;
    amount_cents: number;
    received_on: string | null;
    reference: string | null;
    anonymous: boolean;
    pledge_id: string | null;
    voided: boolean;
    void_reason: string | null;
}

interface SponsorRow {
    key: string;
    pledge_id: string | null;
    supporter: SupporterRef;
    package: string | null;
    pledged_cents: number;
    received_cents: number;
    owed_cents: number;
    agreed_on: string | null;
    notes: string | null;
    voided: boolean;
    void_reason: string | null;
    benefits: { id: string; description: string; delivered: boolean }[];
    payments: Line[];
}

interface PackageRow {
    id: string;
    name: string;
    amount_cents: number;
    benefits: string[];
    pledges: number;
}

interface Found {
    id: string;
    name: string;
    kind: 'business' | 'individual';
    email: string | null;
}

interface Props {
    event: EventDetails;
    can: EventCan;
    linked: { id: string; name: string } | null;
    summary: { pledged_cents: number; sponsorship_cents: number; owed_cents: number; donation_cents: number; donors: number };
    sponsors: SponsorRow[];
    donations: Line[];
    packages: PackageRow[];
    unlinked_fundraising_events: { id: string; name: string }[];
    supporter_search: string;
    supporters: Found[];
    can_void: boolean;
    books: BooksChoices | null;
}

function localToday() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** Gold, Silver and Bronze get their colours; any other package a neutral chip. */
function PackageChip({ name }: { name: string }) {
    const key = name.toLowerCase();
    const tone = key.includes('gold')
        ? 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'
        : key.includes('silver')
          ? 'bg-slate-200 text-slate-800 dark:bg-slate-800 dark:text-slate-100'
          : key.includes('bronze')
            ? 'bg-orange-100 text-orange-900 dark:bg-orange-950 dark:text-orange-200'
            : key.includes('platinum')
              ? 'bg-indigo-100 text-indigo-900 dark:bg-indigo-950 dark:text-indigo-200'
              : 'bg-muted text-foreground';
    return <span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', tone)}>{name}</span>;
}

type SupporterFields = {
    supporter_id: string;
    new_supporter_name: string;
    new_supporter_kind: 'business' | 'individual';
    new_supporter_email: string;
    new_supporter_phone: string;
};

/**
 * Pick the supporter by typing their name (results come from the server as
 * you type), or add a new one there and then.
 */
function SupporterPicker({
    eventId,
    search,
    found,
    data,
    setData,
    errors,
}: {
    eventId: string;
    search: string;
    found: Found[];
    data: SupporterFields;
    setData: (field: keyof SupporterFields, value: string) => void;
    errors: Partial<Record<string, string>>;
}) {
    const [query, setQuery] = useState(search);
    const [picked, setPicked] = useState<Found | null>(null);
    const [adding, setAdding] = useState(false);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.get(route('admin.events.sponsors', eventId), query.trim() ? { supporter: query } : {}, {
                only: ['supporters', 'supporter_search'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 250);
        return () => clearTimeout(timer);
    }, [query, eventId]);

    if (picked) {
        return (
            <div className="flex items-center gap-3 rounded-lg border px-3 py-2">
                <span className="min-w-0 flex-1">
                    <span className="block font-semibold">{picked.name}</span>
                    <span className="text-muted-foreground block text-xs">{picked.email ?? 'No email: no thank-you can be sent'}</span>
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                        setPicked(null);
                        setData('supporter_id', '');
                    }}
                >
                    Change
                </Button>
            </div>
        );
    }

    if (adding) {
        return (
            <div className="grid gap-3 rounded-lg border p-3">
                <div className="flex items-center justify-between">
                    <span className="text-sm font-semibold">New supporter</span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => {
                            setAdding(false);
                            setData('new_supporter_name', '');
                        }}
                    >
                        Search instead
                    </Button>
                </div>
                <Input
                    aria-label="Name"
                    placeholder="Name of the business or person"
                    value={data.new_supporter_name}
                    onChange={(e) => setData('new_supporter_name', e.target.value)}
                />
                <InputError message={errors.new_supporter_name} />
                <div className="flex gap-4 text-sm">
                    {(['business', 'individual'] as const).map((k) => (
                        <label key={k} className="flex items-center gap-2">
                            <input type="radio" checked={data.new_supporter_kind === k} onChange={() => setData('new_supporter_kind', k)} />
                            {k === 'business' ? 'A business' : 'A person'}
                        </label>
                    ))}
                </div>
                <Input
                    type="email"
                    aria-label="Email"
                    placeholder="Email, for the thank-you (optional)"
                    value={data.new_supporter_email}
                    onChange={(e) => setData('new_supporter_email', e.target.value)}
                />
                <InputError message={errors.new_supporter_email} />
                <Input
                    aria-label="Phone"
                    placeholder="Phone (optional)"
                    value={data.new_supporter_phone}
                    onChange={(e) => setData('new_supporter_phone', e.target.value)}
                />
            </div>
        );
    }

    return (
        <div className="grid gap-2">
            <div className="relative">
                <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden />
                <Input
                    aria-label="Find the supporter"
                    className="h-11 pl-9"
                    placeholder="Search supporters by name"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    autoComplete="off"
                />
            </div>
            {query.trim().length >= 2 && (
                <ul className="divide-y rounded-lg border" aria-live="polite">
                    {found.map((f) => (
                        <li key={f.id}>
                            <button
                                type="button"
                                className="hover:bg-muted/60 w-full px-3 py-2 text-left"
                                onClick={() => {
                                    setPicked(f);
                                    setData('supporter_id', f.id);
                                }}
                            >
                                <span className="block font-medium">{f.name}</span>
                                <span className="text-muted-foreground block text-xs">
                                    {[f.kind === 'business' ? 'Business' : 'Person', f.email].filter(Boolean).join(' · ')}
                                </span>
                            </button>
                        </li>
                    ))}
                    <li>
                        <button
                            type="button"
                            className="text-primary hover:bg-muted/60 flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-semibold"
                            onClick={() => {
                                setAdding(true);
                                setData('new_supporter_name', query.trim());
                            }}
                        >
                            <Plus className="size-4" /> Add “{query.trim()}” as a new supporter
                        </button>
                    </li>
                </ul>
            )}
            <InputError message={errors.supporter_id} />
        </div>
    );
}

const blankSupporter: SupporterFields = {
    supporter_id: '',
    new_supporter_name: '',
    new_supporter_kind: 'business',
    new_supporter_email: '',
    new_supporter_phone: '',
};

/** Record sponsorship or donation: one sheet, sponsorship or donation first, then who, then the money. */
function RecordSupport({ props, open, onOpenChange }: { props: Props; open: boolean; onOpenChange: (o: boolean) => void }) {
    const form = useForm({
        type: 'sponsorship' as 'sponsorship' | 'donation',
        ...blankSupporter,
        pledge_id: '',
        amount: '',
        received_on: localToday(),
        reference: '',
        note: '',
        anonymous: false as boolean,
        send_thanks: true as boolean,
        money_account_id: '',
        fund_id: '',
    });
    const pledges = props.sponsors.filter((s) => s.pledge_id && !s.voided && s.supporter.id === form.data.supporter_id);

    return (
        <Sheet open={open} onOpenChange={(o) => !form.processing && onOpenChange(o)}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Record sponsorship or donation</SheetTitle>
                    <SheetDescription>It goes on the supporter's account in Fundraising too.</SheetDescription>
                </SheetHeader>
                <form
                    className="grid gap-5 px-4 pb-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('admin.events.contributions.store', props.event.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                onOpenChange(false);
                            },
                        });
                    }}
                >
                    <div className="bg-muted grid grid-cols-2 gap-1 rounded-lg p-1" role="radiogroup" aria-label="Kind">
                        {(['sponsorship', 'donation'] as const).map((t) => (
                            <button
                                key={t}
                                type="button"
                                role="radio"
                                aria-checked={form.data.type === t}
                                onClick={() => form.setData('type', t)}
                                className={cn(
                                    'min-h-10 rounded-md text-sm font-semibold capitalize',
                                    form.data.type === t ? 'bg-background shadow-sm' : 'text-muted-foreground',
                                )}
                            >
                                {t}
                            </button>
                        ))}
                    </div>
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">{form.data.type === 'sponsorship' ? 'Sponsor' : 'Donor'}</span>
                        <SupporterPicker
                            eventId={props.event.id}
                            search={props.supporter_search}
                            found={props.supporters}
                            data={form.data}
                            setData={(f, v) => form.setData(f, v as never)}
                            errors={form.errors}
                        />
                    </div>
                    {form.data.type === 'sponsorship' && pledges.length > 0 && (
                        <div className="grid gap-2">
                            <Label htmlFor="pledge">Toward their pledge</Label>
                            <select
                                id="pledge"
                                className="border-input h-11 rounded-md border bg-transparent px-3 text-sm"
                                value={form.data.pledge_id}
                                onChange={(e) => form.setData('pledge_id', e.target.value)}
                            >
                                <option value="">Not toward a pledge</option>
                                {pledges.map((p) => (
                                    <option key={p.pledge_id} value={p.pledge_id ?? ''}>
                                        {p.package ?? 'Pledge'} · {lkr(p.pledged_cents)} · {lkr(p.owed_cents)} owed
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.pledge_id} />
                        </div>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="support-amount">Amount (LKR)</Label>
                            <Input
                                id="support-amount"
                                inputMode="decimal"
                                className="h-11"
                                placeholder="50,000"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                            />
                            <InputError message={form.errors.amount} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="support-date">Received on</Label>
                            <Input
                                id="support-date"
                                type="date"
                                className="h-11"
                                max={localToday()}
                                value={form.data.received_on}
                                onChange={(e) => form.setData('received_on', e.target.value)}
                            />
                            <InputError message={form.errors.received_on} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="support-reference">Receipt or cheque number (optional)</Label>
                        <Input id="support-reference" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} />
                    </div>
                    <MoneyAccountPicker
                        books={props.books}
                        method="bank_transfer"
                        value={form.data.money_account_id}
                        onChange={(v) => form.setData('money_account_id', v)}
                        error={form.errors.money_account_id}
                    />
                    <FundPicker
                        books={props.books}
                        value={form.data.fund_id}
                        onChange={(v) => form.setData('fund_id', v)}
                        error={form.errors.fund_id}
                        defaultLabel="This event's fund"
                    />
                    {form.data.type === 'donation' && (
                        <label className="flex items-start gap-2 text-sm">
                            <Checkbox
                                checked={form.data.anonymous}
                                onCheckedChange={(c) => form.setData('anonymous', c === true)}
                                className="mt-0.5"
                            />
                            <span>
                                Anonymous
                                <span className="text-muted-foreground block text-xs">
                                    Kept off the public donors page. The treasurer still sees the name.
                                </span>
                            </span>
                        </label>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.send_thanks} onCheckedChange={(c) => form.setData('send_thanks', c === true)} />
                        Email them a thank-you
                    </label>
                    <Button type="submit" className="min-h-12" disabled={form.processing}>
                        Save {form.data.type}
                    </Button>
                </form>
            </SheetContent>
        </Sheet>
    );
}

function NewPledge({ props, open, onOpenChange }: { props: Props; open: boolean; onOpenChange: (o: boolean) => void }) {
    const form = useForm({ ...blankSupporter, package_id: '', amount: '', agreed_on: localToday(), benefits: '', notes: '' });

    return (
        <Sheet open={open} onOpenChange={(o) => !form.processing && onOpenChange(o)}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>New pledge</SheetTitle>
                    <SheetDescription>What a sponsor has agreed to give, and what they get in return.</SheetDescription>
                </SheetHeader>
                <form
                    className="grid gap-5 px-4 pb-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) => ({ ...d, benefits: d.benefits.split('\n') }));
                        form.post(route('admin.events.pledges.store', props.event.id), {
                            preserveScroll: true,
                            onSuccess: () => {
                                form.reset();
                                onOpenChange(false);
                            },
                        });
                    }}
                >
                    <div className="grid gap-2">
                        <span className="text-sm leading-none font-medium">Sponsor</span>
                        <SupporterPicker
                            eventId={props.event.id}
                            search={props.supporter_search}
                            found={props.supporters}
                            data={form.data}
                            setData={(f, v) => form.setData(f, v as never)}
                            errors={form.errors}
                        />
                    </div>
                    {props.packages.length > 0 && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm leading-none font-medium">Package</legend>
                            <div className="flex flex-wrap gap-2">
                                {[{ id: '', name: 'Own amount', amount_cents: 0 }, ...props.packages].map((p) => (
                                    <button
                                        key={p.id || 'custom'}
                                        type="button"
                                        aria-pressed={form.data.package_id === p.id}
                                        onClick={() => form.setData('package_id', p.id)}
                                        className={cn(
                                            'min-h-10 rounded-full border px-3 text-sm font-medium',
                                            form.data.package_id === p.id ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted',
                                        )}
                                    >
                                        {p.name}
                                        {p.amount_cents > 0 && ` · ${lkr(p.amount_cents)}`}
                                    </button>
                                ))}
                            </div>
                            <InputError message={form.errors.package_id} />
                        </fieldset>
                    )}
                    <div className="grid grid-cols-2 gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="pledge-amount">{form.data.package_id ? 'Amount (if different)' : 'Amount agreed'}</Label>
                            <Input
                                id="pledge-amount"
                                inputMode="decimal"
                                className="h-11"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                            />
                            <InputError message={form.errors.amount} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="pledge-date">Agreed on</Label>
                            <Input
                                id="pledge-date"
                                type="date"
                                className="h-11"
                                value={form.data.agreed_on}
                                onChange={(e) => form.setData('agreed_on', e.target.value)}
                            />
                            <InputError message={form.errors.agreed_on} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="pledge-benefits">Extra benefits promised (one per line)</Label>
                        <textarea
                            id="pledge-benefits"
                            rows={3}
                            className="border-input rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={form.data.benefits}
                            onChange={(e) => form.setData('benefits', e.target.value)}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="pledge-notes">Notes (optional)</Label>
                        <Input id="pledge-notes" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                    </div>
                    <Button type="submit" className="min-h-12" disabled={form.processing}>
                        Save pledge
                    </Button>
                </form>
            </SheetContent>
        </Sheet>
    );
}

function ManagePackages({ props, open, onOpenChange }: { props: Props; open: boolean; onOpenChange: (o: boolean) => void }) {
    const blank = { name: '', amount: '', benefits: '' };
    const form = useForm(blank);
    const [editing, setEditing] = useState<string | null>(null);

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle>Sponsorship packages</SheetTitle>
                    <SheetDescription>Set them up once. Pledges keep the benefits they were agreed with.</SheetDescription>
                </SheetHeader>
                <div className="grid gap-5 px-4 pb-6">
                    <ul className="divide-y rounded-lg border">
                        {props.packages.length === 0 && <li className="text-muted-foreground px-3 py-3 text-sm">No packages yet.</li>}
                        {props.packages.map((p) => (
                            <li key={p.id} className="space-y-1 px-3 py-3">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="flex items-center gap-2">
                                        <PackageChip name={p.name} />
                                        <span className="font-semibold tabular-nums">{lkr(p.amount_cents)}</span>
                                    </span>
                                    {props.can.plan_budget && (
                                        <span className="flex gap-1">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => {
                                                    setEditing(p.id);
                                                    form.setData({
                                                        name: p.name,
                                                        amount: (p.amount_cents / 100).toLocaleString('en-LK'),
                                                        benefits: p.benefits.join('\n'),
                                                    });
                                                }}
                                            >
                                                Edit
                                            </Button>
                                            {p.pledges === 0 && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-destructive"
                                                    onClick={() =>
                                                        router.delete(route('admin.events.packages.destroy', [props.event.id, p.id]), {
                                                            preserveScroll: true,
                                                        })
                                                    }
                                                >
                                                    Remove
                                                </Button>
                                            )}
                                        </span>
                                    )}
                                </div>
                                {p.benefits.length > 0 && <p className="text-muted-foreground text-sm">{p.benefits.join(' · ')}</p>}
                                {p.pledges > 0 && <p className="text-xs">{p.pledges} pledged</p>}
                            </li>
                        ))}
                    </ul>
                    {props.can.plan_budget && (
                        <form
                            className="grid gap-3 rounded-lg border p-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                const done = {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        form.setData(blank);
                                        setEditing(null);
                                    },
                                };
                                if (editing) form.put(route('admin.events.packages.update', [props.event.id, editing]), done);
                                else form.post(route('admin.events.packages.store', props.event.id), done);
                            }}
                        >
                            <span className="text-sm font-semibold">{editing ? 'Edit package' : 'Add a package'}</span>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="grid gap-1">
                                    <Input
                                        aria-label="Package name"
                                        placeholder="Gold"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                    />
                                    <InputError message={form.errors.name} />
                                </div>
                                <div className="grid gap-1">
                                    <Input
                                        aria-label="Price"
                                        inputMode="decimal"
                                        placeholder="250,000"
                                        value={form.data.amount}
                                        onChange={(e) => form.setData('amount', e.target.value)}
                                    />
                                    <InputError message={form.errors.amount} />
                                </div>
                            </div>
                            <textarea
                                aria-label="Benefits, one per line"
                                rows={3}
                                placeholder={'Logo on the banner\nTable for 10'}
                                className="border-input rounded-md border bg-transparent px-3 py-2 text-sm"
                                value={form.data.benefits}
                                onChange={(e) => form.setData('benefits', e.target.value)}
                            />
                            <div className="flex gap-2">
                                <Button type="submit" disabled={form.processing}>
                                    {editing ? 'Save' : 'Add package'}
                                </Button>
                                {editing && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => {
                                            setEditing(null);
                                            form.setData(blank);
                                        }}
                                    >
                                        Cancel
                                    </Button>
                                )}
                            </div>
                        </form>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

/** A void with a reason, for a payment or a pledge. */
function VoidWithReason({ title, url, onClose }: { title: string; url: string; onClose: () => void }) {
    const form = useForm({ reason: '' });
    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={title}
            description="It stops counting but stays in the records with your reason."
            confirmLabel="Void"
            tone="danger"
            processing={form.processing}
            onConfirm={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <div className="grid gap-2">
                <Label htmlFor="void-reason">Reason</Label>
                <Input id="void-reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                <InputError message={form.errors.reason} />
            </div>
        </ConfirmDialog>
    );
}

function SponsorSheet({
    props,
    row,
    onClose,
    onVoid,
}: {
    props: Props;
    row: SponsorRow;
    onClose: () => void;
    onVoid: (title: string, url: string) => void;
}) {
    const today = localToday();
    return (
        <Sheet open onOpenChange={(o) => !o && onClose()}>
            <SheetContent className="w-full overflow-y-auto sm:max-w-md">
                <SheetHeader>
                    <SheetTitle className="flex items-center gap-2">
                        {row.supporter.name} {row.package && <PackageChip name={row.package} />}
                    </SheetTitle>
                    <SheetDescription>
                        {[row.supporter.email, row.supporter.phone].filter(Boolean).join(' · ') || 'No contact details'}
                    </SheetDescription>
                </SheetHeader>
                <div className="grid gap-6 px-4 pb-6">
                    {row.voided && (
                        <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-900 dark:bg-red-950 dark:text-red-100">
                            Pledge voided: {row.void_reason}
                        </p>
                    )}
                    <dl className="grid grid-cols-3 gap-2 text-sm">
                        <div>
                            <dt className="text-muted-foreground">Pledged</dt>
                            <dd className="font-bold tabular-nums">{row.pledge_id ? lkr(row.pledged_cents) : '–'}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Received</dt>
                            <dd className="font-bold tabular-nums">{lkr(row.received_cents)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Owed</dt>
                            <dd className={cn('font-bold tabular-nums', row.owed_cents > 0 && 'text-red-700 dark:text-red-400')}>
                                {lkr(row.owed_cents)}
                            </dd>
                        </div>
                    </dl>
                    {row.agreed_on && (
                        <p className="text-muted-foreground -mt-3 text-sm">
                            Agreed {shortDate(row.agreed_on, today)}
                            {row.notes && ` · ${row.notes}`}
                        </p>
                    )}

                    {row.benefits.length > 0 && (
                        <section className="grid gap-2">
                            <h3 className="font-semibold">
                                Benefits · {row.benefits.filter((b) => b.delivered).length}/{row.benefits.length} given
                            </h3>
                            <ul className="grid gap-1">
                                {row.benefits.map((b) => (
                                    <li key={b.id}>
                                        <label className="flex min-h-10 items-center gap-3 text-sm">
                                            <Checkbox
                                                checked={b.delivered}
                                                onCheckedChange={(c) =>
                                                    router.put(
                                                        route('admin.events.benefits.update', [props.event.id, b.id]),
                                                        { delivered: c === true },
                                                        { preserveScroll: true, preserveState: true },
                                                    )
                                                }
                                            />
                                            <span className={cn(b.delivered && 'text-muted-foreground line-through')}>{b.description}</span>
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section className="grid gap-2">
                        <h3 className="font-semibold">Payments</h3>
                        {row.payments.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nothing received yet.</p>
                        ) : (
                            <ul className="divide-y rounded-lg border text-sm">
                                {row.payments.map((p) => (
                                    <li key={p.id} className={cn('flex items-center gap-3 px-3 py-2', p.voided && 'opacity-60')}>
                                        <span className="min-w-0 flex-1">
                                            <span className={cn('font-semibold tabular-nums', p.voided && 'line-through')}>
                                                {lkr(p.amount_cents)}
                                            </span>
                                            <span className="text-muted-foreground block text-xs">
                                                {[
                                                    p.received_on && shortDate(p.received_on, today),
                                                    p.reference,
                                                    p.voided && `voided: ${p.void_reason}`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                        {props.can_void && !p.voided && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="text-destructive"
                                                onClick={() =>
                                                    onVoid(
                                                        `Void ${lkr(p.amount_cents)} from ${row.supporter.name}?`,
                                                        route('admin.events.contributions.void', [props.event.id, p.id]),
                                                    )
                                                }
                                            >
                                                Void
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {props.can_void && row.pledge_id && !row.voided && (
                        <Button
                            variant="outline"
                            className="text-destructive"
                            onClick={() =>
                                onVoid(
                                    `Void the pledge from ${row.supporter.name}?`,
                                    route('admin.events.pledges.void', [props.event.id, row.pledge_id ?? '']),
                                )
                            }
                        >
                            Void pledge…
                        </Button>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}

function Tile({ label, value, children }: { label: string; value: string; children?: ReactNode }) {
    return (
        <div className="flex min-w-0 flex-1 basis-48 flex-col gap-1 p-5">
            <span className="text-muted-foreground text-sm font-semibold">{label}</span>
            <span className="text-2xl font-extrabold tracking-tight tabular-nums">{value}</span>
            {children}
        </div>
    );
}

export default function EventSponsors(props: Props) {
    const { event, can, linked, summary, sponsors, donations, can_void } = props;
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [recording, setRecording] = useState(false);
    const [pledging, setPledging] = useState(false);
    const [packagesOpen, setPackagesOpen] = useState(false);
    const [openRow, setOpenRow] = useState<string | null>(null);
    const [voiding, setVoiding] = useState<{ title: string; url: string } | null>(null);
    const linkForm = useForm({ fundraising_event_id: '' });
    const today = localToday();
    const row = sponsors.find((s) => s.key === openRow) ?? null;
    const paidShare = summary.pledged_cents > 0 ? Math.min(1, summary.sponsorship_cents / summary.pledged_cents) : 0;

    return (
        <EventWorkspace
            event={event}
            can={can}
            tab="sponsors"
            hideFormError={recording || pledging || packagesOpen || voiding !== null}
            action={
                <Button onClick={() => setRecording(true)}>
                    <HandCoins className="size-4" /> Record sponsorship or donation
                </Button>
            }
        >
            {!linked && props.unlinked_fundraising_events.length > 0 && (
                <form
                    className="admin-panel flex flex-wrap items-end gap-3 rounded-xl border p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        linkForm.post(route('admin.events.fundraising.link', event.id), { preserveScroll: true });
                    }}
                >
                    <div className="grid min-w-60 flex-1 gap-1">
                        <Label htmlFor="link-fundraising">Already recording this event's sponsors in Fundraising?</Label>
                        <select
                            id="link-fundraising"
                            className="border-input h-10 rounded-md border bg-transparent px-3 text-sm"
                            value={linkForm.data.fundraising_event_id}
                            onChange={(e) => linkForm.setData('fundraising_event_id', e.target.value)}
                        >
                            <option value="">Choose the fundraising event…</option>
                            {props.unlinked_fundraising_events.map((f) => (
                                <option key={f.id} value={f.id}>
                                    {f.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={linkForm.errors.fundraising_event_id ?? errors.fundraising_event_id} />
                    </div>
                    <Button type="submit" variant="outline" disabled={!linkForm.data.fundraising_event_id || linkForm.processing}>
                        <Link2 className="size-4" /> Link it
                    </Button>
                    <p className="text-muted-foreground w-full text-xs">
                        Otherwise the first sponsorship or donation recorded here starts the event's own records.
                    </p>
                </form>
            )}

            <section aria-label="Totals" className="admin-panel flex flex-wrap rounded-xl border sm:divide-x">
                <Tile label="Pledged" value={lkr(summary.pledged_cents)}>
                    {summary.pledged_cents > 0 && (
                        <span className="bg-muted mt-1 h-1.5 overflow-hidden rounded-full" aria-hidden>
                            <span className="bg-primary block h-1.5" style={{ width: `${Math.round(paidShare * 100)}%` }} />
                        </span>
                    )}
                </Tile>
                <Tile label="Sponsorship received" value={lkr(summary.sponsorship_cents)} />
                <Tile label="Owed" value={lkr(summary.owed_cents)}>
                    {summary.owed_cents > 0 && <span className="text-sm font-semibold text-red-700 dark:text-red-400">Still to come in</span>}
                </Tile>
                <Tile label="Donations" value={lkr(summary.donation_cents)}>
                    <span className="text-muted-foreground text-sm">
                        {summary.donors} {summary.donors === 1 ? 'donation' : 'donations'}
                    </span>
                </Tile>
            </section>

            <section className="admin-panel rounded-xl border">
                <div className="flex flex-wrap items-center justify-between gap-2 px-5 pt-5 pb-3">
                    <h2 className="font-bold">Sponsors</h2>
                    <span className="flex gap-2">
                        <Button variant="outline" size="sm" onClick={() => setPackagesOpen(true)}>
                            <Package className="size-4" /> Packages
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => setPledging(true)}>
                            <Plus className="size-4" /> New pledge
                        </Button>
                    </span>
                </div>
                {sponsors.length === 0 ? (
                    <p className="text-muted-foreground border-t px-5 py-4 text-sm">
                        No sponsors yet. Record a pledge when a sponsor agrees, then their payments as they come in.
                    </p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm tabular-nums">
                            <thead>
                                <tr className="text-muted-foreground border-t text-xs tracking-wide uppercase">
                                    <th className="px-5 py-2 text-left font-semibold">Sponsor</th>
                                    <th className="px-2 py-2 text-right font-semibold">Pledged</th>
                                    <th className="px-2 py-2 text-right font-semibold">Received</th>
                                    <th className="px-2 py-2 text-right font-semibold">Owed</th>
                                    <th className="px-5 py-2 text-right font-semibold">Benefits</th>
                                </tr>
                            </thead>
                            <tbody>
                                {sponsors.map((s) => (
                                    <tr
                                        key={s.key}
                                        className={cn('hover:bg-muted/40 cursor-pointer border-t', s.voided && 'opacity-60')}
                                        onClick={() => setOpenRow(s.key)}
                                    >
                                        <td className="px-5 py-3">
                                            <button
                                                type="button"
                                                className="flex flex-wrap items-center gap-2 text-left font-semibold hover:underline"
                                                onClick={() => setOpenRow(s.key)}
                                            >
                                                <span className={cn(s.voided && 'line-through')}>{s.supporter.name}</span>
                                                {s.package && <PackageChip name={s.package} />}
                                                {s.voided && <span className="text-xs font-normal">voided</span>}
                                            </button>
                                        </td>
                                        <td className="px-2 py-3 text-right">{s.pledge_id ? lkr(s.pledged_cents) : '–'}</td>
                                        <td className="px-2 py-3 text-right">{lkr(s.received_cents)}</td>
                                        <td className={cn('px-2 py-3 text-right', s.owed_cents > 0 && 'font-bold text-red-700 dark:text-red-400')}>
                                            {lkr(s.owed_cents)}
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            {s.benefits.length === 0
                                                ? '–'
                                                : `${s.benefits.filter((b) => b.delivered).length}/${s.benefits.length} given`}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section className="admin-panel rounded-xl border">
                <h2 className="px-5 pt-5 pb-3 font-bold">
                    Donations <span className="text-muted-foreground font-normal">· {donations.filter((d) => !d.voided).length}</span>
                </h2>
                {donations.length === 0 ? (
                    <p className="text-muted-foreground border-t px-5 py-4 text-sm">No donations yet.</p>
                ) : (
                    <ul className="divide-y border-t text-sm">
                        {donations.map((d) => (
                            <li key={d.id} className={cn('flex items-center gap-3 px-5 py-2.5', d.voided && 'opacity-60')}>
                                <span className="min-w-0 flex-1">
                                    {d.anonymous ? (
                                        <span
                                            className="inline-flex items-center gap-1.5 font-medium"
                                            title={`Anonymous in public. Given by ${d.supporter.name}`}
                                        >
                                            <Lock className="size-3.5" aria-hidden /> Anonymous
                                            <span className="text-muted-foreground font-normal">({d.supporter.name})</span>
                                        </span>
                                    ) : (
                                        <span className="font-medium">{d.supporter.name}</span>
                                    )}
                                    <span className="text-muted-foreground block text-xs">
                                        {[d.received_on && shortDate(d.received_on, today), d.reference, d.voided && `voided: ${d.void_reason}`]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <span className={cn('font-semibold tabular-nums', d.voided && 'line-through')}>{lkr(d.amount_cents)}</span>
                                {can_void && !d.voided && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Void donation from ${d.supporter.name}`}
                                        onClick={() =>
                                            setVoiding({
                                                title: `Void ${lkr(d.amount_cents)} from ${d.supporter.name}?`,
                                                url: route('admin.events.contributions.void', [event.id, d.id]),
                                            })
                                        }
                                    >
                                        <X className="size-4" />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {linked && <p className="text-muted-foreground text-xs">Recorded in Fundraising under “{linked.name}”, on each supporter's account.</p>}

            <RecordSupport props={props} open={recording} onOpenChange={setRecording} />
            <NewPledge props={props} open={pledging} onOpenChange={setPledging} />
            <ManagePackages props={props} open={packagesOpen} onOpenChange={setPackagesOpen} />
            {row && <SponsorSheet props={props} row={row} onClose={() => setOpenRow(null)} onVoid={(title, url) => setVoiding({ title, url })} />}
            {voiding && <VoidWithReason title={voiding.title} url={voiding.url} onClose={() => setVoiding(null)} />}
        </EventWorkspace>
    );
}
