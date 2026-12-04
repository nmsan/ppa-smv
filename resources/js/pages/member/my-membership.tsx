import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary, { focusFirstError } from '@/components/domain/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AccountLayout, { AccountCard } from '@/layouts/account-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { dueLabel, type TaskRow } from '@/types/events';
import { categoryLabel, type MembershipPlan } from '@/types/membership';
import { router, useForm, usePage } from '@inertiajs/react';
import { BadgeCheck, ClipboardList, Clock, HandCoins, HandHeart, LoaderCircle, Lock, Search, Ticket, UserPlus } from 'lucide-react';
import { type ComponentProps, type FormEventHandler, useEffect, useState } from 'react';

interface Membership {
    status: 'applied' | 'approved' | 'active' | 'expiring' | 'lapsed' | 'rejected';
    number: string | null;
    category: string;
    locked: boolean;
    fullName: string;
    email: string | null;
    phone: string | null;
    whatsapp: string | null;
    nic: string | null;
    olYear: number | null;
    alYear: number | null;
    batchKey: number | null;
    country: string | null;
    since: string;
    fromRegister: boolean;
    /** The fee agreed when they asked to join; null for old register records. */
    feeCents: number | null;
}

type FormData = Record<string, string>;

const statusText: Record<Membership['status'], { title: string; text: string }> = {
    applied: {
        title: 'Request under review',
        text: 'The committee will review your request. You can still correct your details below.',
    },
    approved: { title: 'Approved', text: 'Your request is approved.' },
    active: { title: 'Member', text: 'Your membership is active.' },
    expiring: { title: 'Renewal due soon', text: 'Your membership is due for renewal.' },
    lapsed: { title: 'Membership lapsed', text: 'Please contact the treasurer to renew.' },
    rejected: { title: 'Application not approved', text: 'Please contact the secretary for details.' },
};

function formatDate(iso: string) {
    return new Date(iso + 'T00:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
}

function TextField({
    of: form,
    name,
    label,
    help,
    ...props
}: { of: ReturnType<typeof useForm<FormData>>; name: string; label: string; help?: string } & ComponentProps<typeof Input>) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Input
                id={name}
                value={form.data[name] ?? ''}
                onChange={(e) => form.setData(name, e.target.value)}
                disabled={form.processing}
                {...props}
            />
            {help && <p className="text-muted-foreground text-xs">{help}</p>}
            <InputError message={form.errors[name]} />
        </div>
    );
}

function LockedField({ label, value }: { label: string; value: string | null }) {
    return (
        <div className="grid gap-2">
            <Label className="flex items-center gap-1.5">
                {label} <Lock className="text-muted-foreground size-3" aria-label="locked" />
            </Label>
            <p className="bg-muted/50 rounded-md border px-3 py-2 text-sm">{value || '–'}</p>
        </div>
    );
}

function SubmitButton({ processing, children }: { processing: boolean; children: React.ReactNode }) {
    return (
        <Button type="submit" disabled={processing}>
            {processing && <LoaderCircle className="size-4 animate-spin" />}
            {children}
        </Button>
    );
}

/** Not a member yet: apply, or link an existing record from the old register. */
function Join({ plans }: { plans: MembershipPlan[] }) {
    const { auth } = usePage<SharedData>().props;
    const [mode, setMode] = useState<'new' | 'existing'>('new');
    const apply = useForm<FormData>({
        full_name: auth.user.name,
        email: auth.user.email,
        phone: '',
        nic: '',
        ol_year: '',
        al_year: '',
        category: plans.length === 1 ? plans[0].category : '',
    });
    const claim = useForm<FormData>({ membership_number: '', phone: '', nic: '' });

    const submitApply: FormEventHandler = (e) => {
        e.preventDefault();
        apply.post(route('my-membership.apply'), { preserveScroll: 'errors', onError: focusFirstError });
    };
    const submitClaim: FormEventHandler = (e) => {
        e.preventDefault();
        claim.post(route('my-membership.claim'), { preserveScroll: 'errors', onError: focusFirstError });
    };

    const choice = (key: 'new' | 'existing', Icon: typeof UserPlus, title: string, text: string) => (
        <button
            type="button"
            onClick={() => setMode(key)}
            aria-pressed={mode === key}
            className={cn(
                'flex gap-3 rounded-2xl border bg-white p-4 text-left transition-colors',
                mode === key ? 'border-maroon-800 ring-maroon-800 ring-1' : 'border-neutral-200 hover:border-neutral-300',
            )}
        >
            <Icon className="mt-0.5 size-5 shrink-0" />
            <span>
                <span className="block font-semibold">{title}</span>
                <span className="text-muted-foreground text-sm">{text}</span>
            </span>
        </button>
    );

    return (
        <div className="space-y-6">
            <AccountCard>
                <p className="text-muted-foreground text-sm">Your account is ready</p>
                <p className="mt-1 text-xl font-semibold">One more step to become a member</p>
                <p className="text-muted-foreground mt-1 text-sm">
                    Membership is open to anyone who studied at Senanayake Central College for at least one year.
                </p>
            </AccountCard>

            <div className="grid gap-3 sm:grid-cols-2">
                {choice('new', UserPlus, "I'm joining for the first time", 'Choose annual or life membership and send your request for review.')}
                {choice('existing', Search, "I'm already a member", 'Find your record from the association register with your membership number.')}
            </div>

            {mode === 'new' ? (
                <form
                    onSubmit={submitApply}
                    className="space-y-5 rounded-2xl border border-neutral-200 bg-white p-5 shadow-[var(--shadow-card)] sm:p-6"
                    noValidate
                >
                    <FormErrorSummary errors={apply.errors} action="sent" />
                    <fieldset className="space-y-3">
                        <legend className="text-sm font-medium">Membership you are asking for</legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {plans.map((p) => (
                                <label
                                    key={p.category}
                                    className={cn(
                                        'flex cursor-pointer gap-3 rounded-2xl border bg-white p-4 transition-colors',
                                        apply.data.category === p.category
                                            ? 'border-maroon-800 ring-maroon-800 ring-1'
                                            : 'border-neutral-200 hover:border-neutral-300',
                                    )}
                                >
                                    <input
                                        type="radio"
                                        name="category"
                                        value={p.category}
                                        checked={apply.data.category === p.category}
                                        onChange={() => apply.setData('category', p.category)}
                                        className="accent-maroon-800 mt-1 size-4"
                                    />
                                    <span>
                                        <span className="block font-semibold">{p.name}</span>
                                        {p.nameSi && (
                                            <span lang="si" className="text-muted-foreground block text-sm">
                                                {p.nameSi}
                                            </span>
                                        )}
                                        <span className="mt-1 block text-lg font-bold tabular-nums">
                                            {lkr(p.feeCents)}{' '}
                                            <span className="text-muted-foreground text-sm font-normal">{p.recurring ? 'per year' : 'one time'}</span>
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={apply.errors.category} />
                        <p className="text-muted-foreground text-sm">
                            You don't pay now. Once the committee approves your request, an office bearer will contact you to collect the fee (cash,
                            bank transfer or cheque).
                        </p>
                    </fieldset>
                    <TextField of={apply} name="full_name" label="Full name" required autoComplete="name" />
                    <TextField of={apply} name="email" label="Email" type="email" required autoComplete="email" />
                    <TextField of={apply} name="phone" label="Mobile number" required placeholder="0771234567" autoComplete="tel" />
                    <TextField of={apply} name="nic" label="NIC number" required placeholder="199812345678 or 981234567V" />
                    <div className="grid grid-cols-2 gap-4">
                        <TextField of={apply} name="ol_year" label="O/L year" type="number" min={1940} max={2100} />
                        <TextField of={apply} name="al_year" label="A/L year" type="number" min={1940} max={2100} />
                    </div>
                    <p className="text-muted-foreground text-sm">Enter at least one year. Leave A/L blank if you left school after O/L.</p>
                    <SubmitButton processing={apply.processing}>Send my request</SubmitButton>
                </form>
            ) : (
                <form
                    onSubmit={submitClaim}
                    className="space-y-5 rounded-2xl border border-neutral-200 bg-white p-5 shadow-[var(--shadow-card)] sm:p-6"
                    noValidate
                >
                    <FormErrorSummary errors={claim.errors} action="found" />
                    <TextField
                        of={claim}
                        name="membership_number"
                        label="Membership number"
                        required
                        placeholder="M-123"
                        help="On your membership card or receipt. Ask the secretary if you don't know it."
                    />
                    <p className="text-sm">To prove it's you, enter one of the details the association has on file:</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField of={claim} name="phone" label="Mobile number" placeholder="0771234567" autoComplete="tel" />
                        <TextField of={claim} name="nic" label="or NIC number" />
                    </div>
                    <SubmitButton processing={claim.processing}>Find my record</SubmitButton>
                </form>
            )}
        </div>
    );
}

/** Applicant or member: status, and the details they can keep up to date. */
function Details({ m }: { m: Membership }) {
    const form = useForm<FormData>({
        full_name: m.fullName,
        email: m.email ?? '',
        phone: m.phone ?? '',
        whatsapp: m.whatsapp ?? '',
        nic: m.locked ? '' : (m.nic ?? ''),
        ol_year: m.olYear ? String(m.olYear) : '',
        al_year: m.alYear ? String(m.alYear) : '',
        country: m.country ?? '',
    });
    const status = statusText[m.status];
    const isMember = ['approved', 'active', 'expiring'].includes(m.status);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('my-membership.update'), { preserveScroll: 'errors', onError: focusFirstError });
    };

    return (
        <div className="space-y-6">
            <AccountCard className={cn('flex gap-4', m.status === 'applied' && 'border-amber-500/50 bg-amber-50')}>
                {isMember ? <BadgeCheck className="size-8 shrink-0 text-green-700" /> : <Clock className="size-8 shrink-0 text-amber-600" />}
                <div>
                    <p className="text-muted-foreground text-sm">{status.title}</p>
                    <p className="text-2xl font-semibold">{m.number ?? 'No number yet'}</p>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {status.text}
                        {isMember && ` ${categoryLabel[m.category] ?? m.category} member`}
                        {m.batchKey && ` · A/L ${m.batchKey} batch`}
                    </p>
                </div>
            </AccountCard>

            <FeeCard m={m} />

            <form
                onSubmit={submit}
                className="space-y-6 rounded-2xl border border-neutral-200 bg-white p-5 shadow-[var(--shadow-card)] sm:p-6"
                noValidate
            >
                <h2 className="font-semibold">Your details</h2>
                <FormErrorSummary errors={form.errors} action="saved" />

                {m.locked ? (
                    <div className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <LockedField label="Full name" value={m.fullName} />
                            <LockedField label="NIC number" value={m.nic} />
                            <LockedField label="O/L year" value={m.olYear ? String(m.olYear) : null} />
                            <LockedField label="A/L year" value={m.alYear ? String(m.alYear) : null} />
                        </div>
                        <p className="text-muted-foreground text-xs">
                            These decide your batch and identify you, so only the membership secretary can change them. Please contact the secretary
                            if something is wrong.
                        </p>
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField of={form} name="full_name" label="Full name" required />
                        <TextField of={form} name="nic" label="NIC number" />
                        <TextField of={form} name="ol_year" label="O/L year" type="number" min={1940} max={2100} />
                        <TextField of={form} name="al_year" label="A/L year" type="number" min={1940} max={2100} />
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        of={form}
                        name="email"
                        label="Email"
                        type="email"
                        autoComplete="email"
                        help="Receipts and renewal reminders are sent here."
                    />
                    <TextField of={form} name="phone" label="Mobile number" placeholder="0771234567" autoComplete="tel" />
                    <TextField of={form} name="whatsapp" label="WhatsApp number" placeholder="0771234567" />
                    <TextField of={form} name="country" label="Country you live in" placeholder="Sri Lanka" />
                </div>

                <div className="flex items-center gap-3">
                    <SubmitButton processing={form.processing}>Save my details</SubmitButton>
                    {form.recentlySuccessful && <span className="text-sm text-green-700">Saved</span>}
                </div>
            </form>
        </div>
    );
}

/** What happens about the fee at each stage. Nothing is paid online in this phase. */
function FeeCard({ m }: { m: Membership }) {
    if (m.feeCents === null || !['applied', 'approved'].includes(m.status)) return null;
    const plan = `${categoryLabel[m.category] ?? m.category} membership`;

    return (
        <AccountCard className="flex gap-4">
            <HandCoins className="text-maroon-700 size-8 shrink-0" />
            <div>
                <p className="text-muted-foreground text-sm">{plan} fee</p>
                <p className="text-2xl font-semibold whitespace-nowrap tabular-nums">
                    {lkr(m.feeCents)}
                    <span className="text-muted-foreground ml-1 text-sm font-normal">{m.category === 'annual' ? 'per year' : 'one time'}</span>
                </p>
                <p className="text-muted-foreground mt-1 text-sm">
                    {m.status === 'applied'
                        ? "You don't pay now. If the committee approves your request, an office bearer will contact you to collect it."
                        : 'An office bearer will contact you to collect the fee by cash, bank transfer or cheque. Your membership becomes active once the treasurer records it.'}
                </p>
            </div>
        </AccountCard>
    );
}

interface Giving {
    donation_cents: number;
    sponsorship_cents: number;
    count: number;
}

function GivingCard({ giving }: { giving: Giving }) {
    const total = giving.donation_cents + giving.sponsorship_cents;
    if (giving.count === 0) return null;

    return (
        <AccountCard className="border-gold-400/60 bg-gold-100/60 flex gap-4">
            <HandHeart className="text-maroon-700 size-8 shrink-0" />
            <div>
                <p className="text-muted-foreground text-sm">Thank you for giving back</p>
                <p className="text-2xl font-semibold whitespace-nowrap tabular-nums">{lkr(total)}</p>
                <p className="text-muted-foreground mt-1 text-sm">
                    {giving.count === 1 ? 'One contribution' : `${giving.count} contributions`} recorded by the treasurer
                    {giving.donation_cents > 0 &&
                        giving.sponsorship_cents > 0 &&
                        ` (${lkr(giving.donation_cents)} donated, ${lkr(giving.sponsorship_cents)} sponsored)`}
                    .
                </p>
            </div>
        </AccountCard>
    );
}

interface MyEvent {
    id: string;
    name: string;
    venue: string | null;
    starts_at: string;
    upcoming: boolean;
    tickets: { number: string; type: string; place: number; of: number; holder: string; status: 'valid' | 'admitted' | 'cancelled'; url: string }[];
}

const whenLabel = (value: string) =>
    new Date(value.replace(' ', 'T')).toLocaleString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });

/** The member's tickets by event, each ticket a link to open, save or forward to its guest. */
function MyTickets({ events }: { events: MyEvent[] }) {
    if (events.length === 0) return null;

    return (
        <AccountCard className="space-y-5">
            <div className="flex items-center gap-2">
                <Ticket className="text-maroon-700 size-5" />
                <h2 className="text-lg font-semibold">My tickets</h2>
            </div>
            {events.map((e) => (
                <section key={e.id} className={cn('space-y-2', !e.upcoming && 'opacity-70')}>
                    <div>
                        <p className="font-semibold">{e.name}</p>
                        <p className="text-muted-foreground text-sm">
                            {whenLabel(e.starts_at)}
                            {e.venue && ` · ${e.venue}`}
                            {!e.upcoming && ' · past'}
                        </p>
                    </div>
                    <ul className="divide-y rounded-lg border">
                        {e.tickets.map((t) => (
                            <li key={t.number} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                                <span>
                                    <span className="font-mono font-semibold">{t.number}</span> · {t.type}
                                    {t.of > 1 && ` ${t.place} of ${t.of}`} · {t.holder}
                                    {t.status === 'admitted' && <span className="text-muted-foreground"> · used</span>}
                                    {t.status === 'cancelled' && <span className="text-red-700"> · cancelled</span>}
                                </span>
                                {e.upcoming && t.status === 'valid' && (
                                    <a href={t.url} className="text-maroon-700 font-semibold hover:underline">
                                        Open ticket
                                    </a>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
            <p className="text-muted-foreground text-xs">Forward each guest their own ticket link. Anyone with a link can use that ticket.</p>
        </AccountCard>
    );
}

interface MyCommitteePlace {
    event: { id: string; name: string; starts_at: string; venue: string | null };
    responsibility: string | null;
    is_coordinator: boolean;
    coordinator: string | null;
    open: number;
    tasks: TaskRow[];
}

/**
 * Work given to the member on event committees, phone first: big buttons,
 * Done in one tap, and Undo for a few seconds after.
 */
function MyEventTasks({ places, today }: { places: MyCommitteePlace[]; today: string }) {
    const [undo, setUndo] = useState<TaskRow | null>(null);

    useEffect(() => {
        if (!undo) return;
        const timer = setTimeout(() => setUndo(null), 5000);
        return () => clearTimeout(timer);
    }, [undo]);

    if (places.length === 0) return null;

    const move = (task: TaskRow, status: TaskRow['status'], after?: () => void) =>
        router.put(route('my-membership.tasks.status', task.id), { status }, { preserveScroll: true, onSuccess: after });

    return (
        <AccountCard className="space-y-5">
            <div className="flex items-center gap-2">
                <ClipboardList className="text-maroon-700 size-5" />
                <h2 className="text-lg font-semibold">My event tasks</h2>
            </div>
            {places.map((p) => (
                <section key={p.event.id} className="space-y-3">
                    <div>
                        <p className="font-semibold">{p.event.name}</p>
                        <p className="text-muted-foreground text-sm">
                            {[
                                whenLabel(p.event.starts_at),
                                p.is_coordinator ? 'You coordinate it' : p.responsibility,
                                !p.is_coordinator && p.coordinator && `coordinator ${p.coordinator}`,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    </div>
                    {p.tasks.length === 0 ? (
                        <p className="text-muted-foreground text-sm">No tasks for you yet.</p>
                    ) : (
                        <ul className="space-y-2">
                            {p.tasks.map((t) => {
                                const done = t.status === 'done';
                                return (
                                    <li key={t.id} className="space-y-3 rounded-xl border p-4">
                                        <div className="space-y-1">
                                            <p className={cn('font-semibold', done && 'text-muted-foreground line-through')}>{t.title}</p>
                                            <p
                                                className={cn(
                                                    'text-sm font-medium',
                                                    done ? 'text-green-800' : t.overdue ? 'text-red-700' : 'text-muted-foreground',
                                                )}
                                            >
                                                {dueLabel(t, today)}
                                                {t.status === 'doing' && (
                                                    <span className="ml-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">
                                                        In progress
                                                    </span>
                                                )}
                                            </p>
                                            {t.details && !done && <p className="text-muted-foreground text-sm">{t.details}</p>}
                                        </div>
                                        {!done && (
                                            <div className="flex gap-2">
                                                {t.status === 'to_do' && (
                                                    <Button variant="outline" className="min-h-11 flex-1" onClick={() => move(t, 'doing')}>
                                                        Start
                                                    </Button>
                                                )}
                                                <Button className="min-h-11 flex-1" onClick={() => move(t, 'done', () => setUndo(t))}>
                                                    Done
                                                </Button>
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>
            ))}
            {undo && (
                <div
                    role="status"
                    className="fixed inset-x-4 bottom-5 z-50 mx-auto flex max-w-md items-center gap-3 rounded-xl bg-neutral-900 px-4 py-3 text-sm text-white shadow-lg"
                >
                    <span className="flex-1">Marked done</span>
                    <button
                        type="button"
                        className="bg-gold-500 min-h-9 rounded-md px-3 font-bold text-neutral-900"
                        onClick={() => {
                            move(undo, undo.status);
                            setUndo(null);
                        }}
                    >
                        Undo
                    </button>
                </div>
            )}
        </AccountCard>
    );
}

export default function MyMembership({
    membership,
    giving,
    plans,
    events,
    event_tasks,
    today,
}: {
    membership: Membership | null;
    giving: Giving | null;
    plans: MembershipPlan[];
    events: MyEvent[];
    event_tasks: MyCommitteePlace[];
    today: string;
}) {
    const subtitle = !membership
        ? 'Join the association, or link your existing membership.'
        : membership.status === 'applied'
          ? `Request sent on ${formatDate(membership.since)}`
          : membership.fromRegister
            ? "Member of the Past Pupils' Association, carried over from the association register"
            : `Member of the Past Pupils' Association since ${formatDate(membership.since)}`;

    return (
        <AccountLayout title="My membership" subtitle={subtitle}>
            <div className="space-y-6">
                <FlashMessage />
                <MyEventTasks places={event_tasks} today={today} />
                {giving && <GivingCard giving={giving} />}
                <MyTickets events={events} />
                {membership ? <Details m={membership} /> : <Join plans={plans} />}
            </div>
        </AccountLayout>
    );
}
