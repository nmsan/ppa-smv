import InputError from '@/components/input-error';
import { lkr } from '@/lib/money';
import { formatWhen } from '@/types/events';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle, Lock } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface ShopType {
    id: string;
    name: string;
    price_cents: number;
    people: number;
    members_only: boolean;
    colour: string | null;
    available: number | null;
}

interface Props {
    event: {
        id: string;
        name: string;
        venue: string | null;
        starts_at: string;
        description: string | null;
        artwork_url: string | null;
        selling: boolean;
        sales_close_at: string | null;
    };
    ticket_types: ShopType[];
    /** A signed-in buyer's own details, to save typing; null for visitors. */
    buyer: { name: string; email: string | null; phone: string | null; membership_number: string | null } | null;
    online: boolean;
    hold_minutes: number;
}

const field = 'w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm';

export default function BuyTickets({ event, ticket_types, buyer, online, hold_minutes }: Props) {
    const [counts, setCounts] = useState<Record<string, number>>({});
    const form = useForm({
        buyer_name: buyer?.name ?? '',
        buyer_email: buyer?.email ?? '',
        buyer_phone: buyer?.phone ?? '',
        membership_number: buyer?.membership_number ?? '',
    });
    const chosen = ticket_types.map((t) => ({ type: t, quantity: counts[t.id] ?? 0 })).filter((l) => l.quantity > 0);
    const total = chosen.reduce((sum, l) => sum + l.type.price_cents * l.quantity, 0);
    const needsMember = chosen.some((l) => l.type.members_only);
    const errors = form.errors as Record<string, string>;
    const canBuy = event.selling && online;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, lines: chosen.map((l) => ({ ticket_type_id: l.type.id, quantity: l.quantity })) }));
        form.post(`/events/${event.id}/orders`, { preserveScroll: true });
    };
    const set = (t: ShopType, n: number) => setCounts({ ...counts, [t.id]: Math.max(0, Math.min(n, t.available ?? 20, 20)) });

    return (
        <div className="min-h-screen bg-stone-100 px-4 py-8 text-stone-900">
            <Head title={`Tickets · ${event.name}`} />
            <div className="mx-auto max-w-2xl space-y-6">
                <p className="text-maroon-800 text-center text-sm font-semibold">Past Pupils' Association · Senanayake Central College, Madampe</p>
                <header className="overflow-hidden rounded-2xl border border-stone-300 bg-white">
                    {event.artwork_url && <img src={event.artwork_url} alt="" className="h-48 w-full object-cover" />}
                    <div className="space-y-1 p-6">
                        <h1 className="font-serif text-3xl font-bold">{event.name}</h1>
                        <p className="text-stone-600">
                            {formatWhen(event.starts_at)}
                            {event.venue && ` · ${event.venue}`}
                        </p>
                        {event.description && <p className="pt-2 text-sm whitespace-pre-line text-stone-700">{event.description}</p>}
                    </div>
                </header>

                {!event.selling && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                        Ticket sales for this event have closed.
                    </p>
                )}
                {event.selling && !online && (
                    <p className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                        Online payment is not available yet. Please contact the committee or your batch representative to buy tickets.
                    </p>
                )}

                <form onSubmit={submit} className="space-y-6" noValidate>
                    {errors.form && (
                        <p role="alert" className="rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-900">
                            {errors.form}
                        </p>
                    )}
                    <section className="divide-y rounded-2xl border border-stone-300 bg-white">
                        {ticket_types.map((t) => {
                            const soldOut = t.available === 0;
                            return (
                                <div key={t.id} className="flex items-center gap-4 p-4">
                                    <span className="size-3 shrink-0 rounded-full" style={{ background: t.colour ?? '#7a1a2a' }} aria-hidden />
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold">{t.name}</p>
                                        <p className="text-sm text-stone-600">
                                            {lkr(t.price_cents)}
                                            {t.people > 1 && ` · admits ${t.people}`}
                                            {t.members_only && ' · members only'}
                                            {soldOut ? ' · sold out' : t.available !== null && t.available <= 10 ? ` · ${t.available} left` : ''}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            className="size-9 rounded-md border border-stone-300 disabled:opacity-40"
                                            onClick={() => set(t, (counts[t.id] ?? 0) - 1)}
                                            disabled={!canBuy || !(counts[t.id] ?? 0)}
                                            aria-label={`One fewer ${t.name}`}
                                        >
                                            −
                                        </button>
                                        <span className="w-6 text-center tabular-nums" aria-live="polite">
                                            {counts[t.id] ?? 0}
                                        </span>
                                        <button
                                            type="button"
                                            className="size-9 rounded-md border border-stone-300 disabled:opacity-40"
                                            onClick={() => set(t, (counts[t.id] ?? 0) + 1)}
                                            disabled={!canBuy || soldOut}
                                            aria-label={`One more ${t.name}`}
                                        >
                                            +
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                    </section>

                    {canBuy && (
                        <section className="space-y-4 rounded-2xl border border-stone-300 bg-white p-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="grid gap-1 text-sm sm:col-span-2">
                                    Your name
                                    <input
                                        className={field}
                                        value={form.data.buyer_name}
                                        onChange={(e) => form.setData('buyer_name', e.target.value)}
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.buyer_name} />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    Email (your tickets are sent here)
                                    <input
                                        type="email"
                                        className={field}
                                        value={form.data.buyer_email}
                                        onChange={(e) => form.setData('buyer_email', e.target.value)}
                                        autoComplete="email"
                                    />
                                    <InputError message={errors.buyer_email} />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    Phone (optional)
                                    <input
                                        type="tel"
                                        className={field}
                                        value={form.data.buyer_phone}
                                        onChange={(e) => form.setData('buyer_phone', e.target.value)}
                                        autoComplete="tel"
                                    />
                                    <InputError message={errors.buyer_phone} />
                                </label>
                                {(needsMember || form.data.membership_number) && (
                                    <label className="grid gap-1 text-sm">
                                        Membership number
                                        <input
                                            className={field}
                                            placeholder="M-123"
                                            value={form.data.membership_number}
                                            onChange={(e) => form.setData('membership_number', e.target.value)}
                                        />
                                        <InputError message={errors.membership_number} />
                                    </label>
                                )}
                            </div>
                            {Object.entries(errors)
                                .filter(([k]) => k.startsWith('lines'))
                                .map(([k, m]) => (
                                    <InputError key={k} message={m} />
                                ))}
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                <p className="text-lg">
                                    Total <span className="font-semibold tabular-nums">{lkr(total)}</span>
                                </p>
                                <button
                                    type="submit"
                                    disabled={form.processing || chosen.length === 0}
                                    className="bg-maroon-800 inline-flex items-center gap-2 rounded-md px-5 py-2.5 font-semibold text-white disabled:opacity-50"
                                >
                                    {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Lock className="size-4" />}
                                    Pay {lkr(total)}
                                </button>
                            </div>
                            <p className="text-xs text-stone-500">Your places are kept for {hold_minutes} minutes while you pay.</p>
                        </section>
                    )}
                </form>
            </div>
        </div>
    );
}
