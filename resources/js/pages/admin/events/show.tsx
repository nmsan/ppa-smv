import EventDetailsDialog from '@/components/admin/event-details-dialog';
import SectionLabel from '@/components/admin/section-label';
import ConfirmDialog from '@/components/confirm-dialog';
import StatTile from '@/components/dashboard/stat-tile';
import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary from '@/components/domain/form-error-summary';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type EventDetails, type SaleRow, type TicketTypeRow, formatWhen, paymentLabel, statusLabel, whatsAppLink } from '@/types/events';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Ban, FileText, ImagePlus, LoaderCircle, Mail, MessageCircle, Pencil, Plus, ScanLine, Ticket, Trash2, Users, X } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

interface Props {
    event: EventDetails;
    ticket_types: TicketTypeRow[];
    summary: { people_sold: number; places_left: number | null; income_cents: number; sales: number; admitted: number };
    sales: SaleRow[];
    admins: { id: number; name: string; email: string }[];
    public_url: string;
    can: { appoint_admins: boolean; void_sales: boolean };
}

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm';

/** Uploads or removes ticket artwork, for the whole event or one ticket type. Not a form, so it can sit inside one. */
function ArtworkPicker({ eventId, typeId, url, hint }: { eventId: string; typeId?: string; url: string | null; hint: string }) {
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const send = (data: Record<string, string | File>) =>
        router.post(route('admin.events.artwork', eventId), typeId ? { ...data, ticket_type_id: typeId } : data, {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });

    return (
        <div className="flex flex-wrap items-center gap-3">
            <div className="bg-maroon-800 flex h-20 w-32 shrink-0 items-center justify-center overflow-hidden rounded-md border">
                {url ? (
                    <img src={url} alt="Current ticket artwork" className="size-full object-cover" />
                ) : (
                    <span className="text-gold-300 text-xs">Plain design</span>
                )}
            </div>
            <div className="space-y-1">
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" size="sm" asChild disabled={busy}>
                        <label className="cursor-pointer">
                            {busy ? <LoaderCircle className="size-4 animate-spin" /> : <ImagePlus className="size-4" />}
                            {url ? 'Change picture' : 'Upload picture'}
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                className="sr-only"
                                onChange={(e) => e.target.files?.[0] && send({ image: e.target.files[0] })}
                            />
                        </label>
                    </Button>
                    {url && (
                        <Button type="button" variant="ghost" size="sm" disabled={busy} onClick={() => send({ remove: '1' })}>
                            <Trash2 className="size-4" /> Remove
                        </Button>
                    )}
                </div>
                <p className="text-muted-foreground text-xs">{hint}</p>
                <InputError message={errors.image} />
            </div>
        </div>
    );
}

function TicketTypeDialog({ eventId, type, onClose }: { eventId: string; type?: TicketTypeRow; onClose: () => void }) {
    const form = useForm({
        name: type?.name ?? '',
        price: type ? (type.price_cents / 100).toString() : '',
        people: (type?.people ?? 1).toString(),
        quantity: type?.quantity?.toString() ?? '',
        members_only: type?.members_only ?? false,
        on_sale: type?.on_sale ?? true,
        colour: type?.colour ?? '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: onClose };
        if (type) {
            form.put(route('admin.events.ticket-types.update', [eventId, type.id]), done);
        } else {
            form.post(route('admin.events.ticket-types.store', eventId), done);
        }
    };
    const sold = (type?.units_sold ?? 0) > 0;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{type ? `${type.name} tickets` : 'Add a ticket type'}</DialogTitle>
                        <DialogDescription>
                            The price is for one unit. A couple or a table admits several people, each with their own QR code.
                        </DialogDescription>
                    </DialogHeader>
                    <FormErrorSummary errors={form.errors} action="saved" />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="type-name">Name</Label>
                            <Input
                                id="type-name"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder="Couple"
                                autoFocus
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="price">Price (LKR)</Label>
                            <Input
                                id="price"
                                inputMode="decimal"
                                value={form.data.price}
                                onChange={(e) => form.setData('price', e.target.value)}
                                placeholder="15,000"
                            />
                            <InputError message={form.errors.price} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="people">People per ticket</Label>
                            <Input
                                id="people"
                                inputMode="numeric"
                                value={form.data.people}
                                onChange={(e) => form.setData('people', e.target.value)}
                                disabled={sold}
                                aria-describedby="people-help"
                            />
                            <p id="people-help" className="text-muted-foreground text-xs">
                                {sold ? 'Fixed: tickets of this type are sold.' : '1 for a single, 2 for a couple, 10 for a table.'}
                            </p>
                            <InputError message={form.errors.people} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="quantity">Limit</Label>
                            <Input
                                id="quantity"
                                inputMode="numeric"
                                value={form.data.quantity}
                                onChange={(e) => form.setData('quantity', e.target.value)}
                                placeholder="No limit"
                            />
                            <InputError message={form.errors.quantity} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="colour">Colour on the ticket</Label>
                            <div className="flex items-center gap-2">
                                <input
                                    id="colour"
                                    type="color"
                                    className="border-input h-9 w-12 rounded-md border bg-transparent"
                                    value={form.data.colour || '#7a1a2a'}
                                    onChange={(e) => form.setData('colour', e.target.value)}
                                />
                                {form.data.colour && (
                                    <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('colour', '')}>
                                        Default
                                    </Button>
                                )}
                            </div>
                            <InputError message={form.errors.colour} />
                        </div>
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={form.data.members_only} onChange={(e) => form.setData('members_only', e.target.checked)} />
                        Members only (the buyer's membership number is needed)
                    </label>
                    {type && (
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={form.data.on_sale} onChange={(e) => form.setData('on_sale', e.target.checked)} />
                            On sale
                        </label>
                    )}
                    {type && (
                        <div className="grid gap-2">
                            <Label>Artwork for this type only</Label>
                            <ArtworkPicker
                                eventId={eventId}
                                typeId={type.id}
                                url={type.artwork_url}
                                hint="Used instead of the event's artwork, for example a gold VIP ticket."
                            />
                        </div>
                    )}
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            {type ? 'Save' : 'Add ticket type'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SellDialog({ eventId, types, onClose }: { eventId: string; types: TicketTypeRow[]; onClose: () => void }) {
    const selling = types.filter((t) => t.on_sale);
    const [counts, setCounts] = useState<Record<string, string>>({});
    const form = useForm({
        buyer_name: '',
        buyer_phone: '',
        buyer_email: '',
        membership_number: '',
        payment_method: 'cash',
        reference: '',
        note: '',
    });
    const lines = selling.map((t) => ({ type: t, quantity: parseInt(counts[t.id] || '0', 10) || 0 })).filter((l) => l.quantity > 0);
    const total = lines.reduce((sum, l) => sum + l.type.price_cents * l.quantity, 0);
    const people = lines.reduce((sum, l) => sum + l.type.people * l.quantity, 0);
    const needsMember = lines.some((l) => l.type.members_only);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, lines: lines.map((l) => ({ ticket_type_id: l.type.id, quantity: l.quantity })) }));
        form.post(route('admin.events.sales.store', eventId), { preserveScroll: true, onSuccess: onClose });
    };
    const lineErrors = Object.entries(form.errors)
        .filter(([k]) => k.startsWith('lines'))
        .map(([, v]) => v);

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>Sell tickets</DialogTitle>
                        <DialogDescription>Record the payment you received. Each person gets their own ticket.</DialogDescription>
                    </DialogHeader>
                    <FormErrorSummary errors={form.errors} action="recorded" />

                    <div className="divide-y rounded-lg border">
                        {selling.map((t) => (
                            <div key={t.id} className="flex items-center gap-3 px-3 py-2">
                                <span className="size-3 shrink-0 rounded-full" style={{ background: t.colour ?? '#7a1a2a' }} aria-hidden />
                                <div className="min-w-0 flex-1 text-sm">
                                    <div className="font-medium">{t.name}</div>
                                    <div className="text-muted-foreground text-xs">
                                        {lkr(t.price_cents)}
                                        {t.people > 1 && ` · ${t.people} people`}
                                        {t.members_only && ' · members only'}
                                        {t.units_left !== null && ` · ${t.units_left} left`}
                                    </div>
                                </div>
                                <Input
                                    aria-label={`How many ${t.name}`}
                                    inputMode="numeric"
                                    className="w-20 text-right"
                                    placeholder="0"
                                    value={counts[t.id] ?? ''}
                                    onChange={(e) => setCounts({ ...counts, [t.id]: e.target.value })}
                                />
                            </div>
                        ))}
                    </div>
                    {lineErrors.map((m) => (
                        <InputError key={m} message={m} />
                    ))}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="buyer_name">Buyer</Label>
                            <Input id="buyer_name" value={form.data.buyer_name} onChange={(e) => form.setData('buyer_name', e.target.value)} />
                            <InputError message={form.errors.buyer_name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="buyer_phone">Phone (WhatsApp)</Label>
                            <Input
                                id="buyer_phone"
                                inputMode="tel"
                                value={form.data.buyer_phone}
                                onChange={(e) => form.setData('buyer_phone', e.target.value)}
                            />
                            <InputError message={form.errors.buyer_phone} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="buyer_email">Email</Label>
                            <Input
                                id="buyer_email"
                                type="email"
                                value={form.data.buyer_email}
                                onChange={(e) => form.setData('buyer_email', e.target.value)}
                            />
                            <InputError message={form.errors.buyer_email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="membership_number">Membership number{needsMember ? '' : ' (if a member)'}</Label>
                            <Input
                                id="membership_number"
                                placeholder="M-123"
                                value={form.data.membership_number}
                                onChange={(e) => form.setData('membership_number', e.target.value)}
                            />
                            <InputError message={form.errors.membership_number} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="payment_method">Paid by</Label>
                            <select
                                id="payment_method"
                                className={selectClass}
                                value={form.data.payment_method}
                                onChange={(e) => form.setData('payment_method', e.target.value)}
                            >
                                {Object.entries(paymentLabel)
                                    .filter(([value]) => value !== 'online')
                                    .map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                            </select>
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="reference">Reference</Label>
                            <Input
                                id="reference"
                                value={form.data.reference}
                                onChange={(e) => form.setData('reference', e.target.value)}
                                placeholder="Receipt or bank slip number"
                            />
                            <InputError message={form.errors.reference} />
                        </div>
                    </div>

                    <DialogFooter className="items-center gap-2 sm:justify-between sm:gap-0">
                        <p className="text-sm">
                            {people} {people === 1 ? 'person' : 'people'} · <span className="font-semibold tabular-nums">{lkr(total)}</span>
                        </p>
                        <div className="flex gap-2">
                            <Button type="button" variant="outline" onClick={onClose}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing || lines.length === 0}>
                                {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                                Record sale
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function VoidSale({ sale }: { sale: SaleRow }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });

    return (
        <>
            <Button variant="ghost" size="sm" onClick={() => setOpen(true)} aria-label={`Void the sale to ${sale.buyer_name}`}>
                <Ban className="size-4" /> Void
            </Button>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title={`Void the sale to ${sale.buyer_name}?`}
                description={`Its ${sale.tickets.length} ${sale.tickets.length === 1 ? 'ticket stops' : 'tickets stop'} working at the gate. The sale stays in the history.`}
                confirmLabel="Void sale"
                tone="danger"
                processing={form.processing}
                onConfirm={() => form.post(route('admin.events.sales.void', sale.id), { preserveScroll: true, onSuccess: () => setOpen(false) })}
            >
                <div className="grid gap-2">
                    <Label htmlFor={`reason-${sale.id}`}>Reason</Label>
                    <Input
                        id={`reason-${sale.id}`}
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        placeholder="Paid twice, refunded"
                    />
                    <InputError message={form.errors.reason ?? (form.errors as Record<string, string>).form} />
                </div>
            </ConfirmDialog>
        </>
    );
}

/** The guests' names on a sale's tickets, for a buyer who gives them at the desk. Blank keeps the buyer's name. */
function GuestNames({ sale }: { sale: SaleRow }) {
    const [open, setOpen] = useState(false);
    const editable = sale.tickets.filter((t) => !t.cancelled && !t.admitted);
    const form = useForm<{ names: Record<string, string> }>({
        names: Object.fromEntries(editable.map((t) => [t.id, t.holder === sale.buyer_name ? '' : t.holder])),
    });
    const errors = form.errors as Record<string, string>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({ names: Object.entries(d.names).map(([ticket_id, name]) => ({ ticket_id, name: name.trim() })) }));
        form.put(route('admin.events.sales.names', sale.id), { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    if (editable.length === 0 || sale.tickets.length < 2) {
        return null;
    }

    return (
        <>
            <Button variant="ghost" size="sm" onClick={() => setOpen(true)} aria-label={`Name the guests of ${sale.buyer_name}`}>
                <Users className="size-4" /> Names
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <form onSubmit={submit} className="space-y-4">
                        <DialogHeader>
                            <DialogTitle>Guests of {sale.buyer_name}</DialogTitle>
                            <DialogDescription>
                                Each guest's name goes on their ticket. Leave a box empty to keep {sale.buyer_name}.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-3">
                            {editable.map((t) => (
                                <div key={t.id} className="grid grid-cols-[5rem_1fr] items-center gap-3">
                                    <Label htmlFor={`guest-${t.id}`} className="font-mono">
                                        {t.number}
                                    </Label>
                                    <Input
                                        id={`guest-${t.id}`}
                                        value={form.data.names[t.id] ?? ''}
                                        onChange={(e) => form.setData('names', { ...form.data.names, [t.id]: e.target.value })}
                                        placeholder={sale.buyer_name}
                                        maxLength={150}
                                    />
                                </div>
                            ))}
                        </div>
                        <InputError message={errors.form ?? errors.names} />
                        <DialogFooter>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <LoaderCircle className="size-4 animate-spin" />} Save names
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

/** Emails a sale's tickets again, to the address it was sold with or a corrected one. */
function EmailSale({ sale }: { sale: SaleRow }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ email: sale.buyer_email ?? '' });

    return (
        <>
            <Button variant="ghost" size="sm" onClick={() => setOpen(true)} aria-label={`Email the tickets to ${sale.buyer_name}`}>
                <Mail className="size-4" /> Email
            </Button>
            <ConfirmDialog
                open={open}
                onOpenChange={setOpen}
                title={`Email the tickets to ${sale.buyer_name}`}
                description={`All ${sale.tickets.length} ${sale.tickets.length === 1 ? 'ticket' : 'tickets'} as a PDF, with a link to each. A corrected address is used for this email only.`}
                confirmLabel="Send email"
                processing={form.processing}
                onConfirm={() => form.post(route('admin.events.sales.send', sale.id), { preserveScroll: true, onSuccess: () => setOpen(false) })}
            >
                <div className="grid gap-2">
                    <Label htmlFor={`email-${sale.id}`}>Email</Label>
                    <Input
                        id={`email-${sale.id}`}
                        type="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        placeholder="buyer@example.com"
                    />
                    <InputError message={form.errors.email ?? (form.errors as Record<string, string>).form} />
                </div>
            </ConfirmDialog>
        </>
    );
}

function Admins({ eventId, admins }: { eventId: string; admins: Props['admins'] }) {
    const form = useForm({ email: '' });
    const { errors } = usePage().props as { errors: Record<string, string> };
    const save = (emails: string[], onSuccess?: () => void) =>
        router.put(route('admin.events.admins', eventId), { emails }, { preserveScroll: true, onSuccess });

    return (
        <section className="space-y-3">
            <SectionLabel>Event admins</SectionLabel>
            <p className="text-muted-foreground text-sm">They can add ticket types, sell tickets and open or close sales for this event only.</p>
            <ul className="divide-y rounded-lg border">
                {admins.length === 0 && <li className="text-muted-foreground px-4 py-3 text-sm">No event admins yet.</li>}
                {admins.map((a) => (
                    <li key={a.id} className="flex items-center justify-between gap-3 px-4 py-2 text-sm">
                        <span>
                            <span className="font-medium">{a.name}</span> <span className="text-muted-foreground">{a.email}</span>
                        </span>
                        <Button
                            variant="ghost"
                            size="sm"
                            aria-label={`Remove ${a.name}`}
                            onClick={() => save(admins.filter((x) => x.id !== a.id).map((x) => x.email))}
                        >
                            <X className="size-4" />
                        </Button>
                    </li>
                ))}
            </ul>
            <form
                className="flex flex-wrap items-start gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    save([...admins.map((a) => a.email), form.data.email], () => form.reset());
                }}
            >
                <div className="grid min-w-64 flex-1 gap-1">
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
        </section>
    );
}

export default function EventShow({ event, ticket_types, summary, sales, admins, public_url, can }: Props) {
    const [editing, setEditing] = useState(false);
    const [typeOpen, setTypeOpen] = useState<TicketTypeRow | 'new' | null>(null);
    const [selling, setSelling] = useState(false);
    const statusForm = useForm({});
    const { errors } = usePage().props as { errors: Record<string, string> };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Events', href: '/admin/events' },
                { title: event.name, href: `/admin/events/${event.id}` },
            ]}
        >
            <Head title={event.name} />
            <div className="space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-1">
                        <HeadingSmall title={event.name} description={[formatWhen(event.starts_at), event.venue].filter(Boolean).join(' · ')} />
                        <p className="text-muted-foreground text-xs">
                            {statusLabel[event.status]}
                            {event.sales_close_at && ` · sales close ${formatWhen(event.sales_close_at)}`}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => setEditing(true)}>
                            <Pencil className="size-4" /> Details
                        </Button>
                        {event.status === 'on_sale' ? (
                            <Button
                                variant="outline"
                                disabled={statusForm.processing}
                                onClick={() => statusForm.post(route('admin.events.close', event.id), { preserveScroll: true })}
                            >
                                Close sales
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                disabled={statusForm.processing}
                                onClick={() => statusForm.post(route('admin.events.open', event.id), { preserveScroll: true })}
                            >
                                Open sales
                            </Button>
                        )}
                        {event.status !== 'draft' && (
                            <Button variant="outline" asChild>
                                <a href={public_url} target="_blank" rel="noreferrer">
                                    Public ticket page
                                </a>
                            </Button>
                        )}
                        {event.status !== 'draft' && (
                            <Button variant="outline" asChild>
                                <a
                                    href={route('events.gate', event.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                    title="Share this link with the committee members at the entrance"
                                >
                                    <ScanLine className="size-4" /> Gate scanner
                                </a>
                            </Button>
                        )}
                        <Button onClick={() => setSelling(true)} disabled={event.status !== 'on_sale'}>
                            <Ticket className="size-4" /> Sell tickets
                        </Button>
                    </div>
                </div>
                <FlashMessage />
                {errors.form && !selling && typeOpen === null && (
                    <p role="alert" className="border-destructive/40 bg-destructive/5 text-destructive rounded-lg border px-4 py-3 text-sm">
                        {errors.form}
                    </p>
                )}

                <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-4">
                    <StatTile
                        label="People with tickets"
                        value={summary.people_sold}
                        detail={summary.places_left === null ? 'No capacity set' : `${summary.places_left} places left of ${event.capacity}`}
                    />
                    <StatTile
                        label="Income"
                        value={lkr(summary.income_cents)}
                        detail={`${summary.sales} ${summary.sales === 1 ? 'sale' : 'sales'}`}
                    />
                    <StatTile label="Admitted" value={summary.admitted} detail="Scanned at the gate" />
                </div>

                <section className="space-y-3">
                    <SectionLabel>Ticket design</SectionLabel>
                    <ArtworkPicker
                        eventId={event.id}
                        url={event.artwork_url}
                        hint="Shown on the left of every ticket. A landscape picture works best, about 1200 × 720. The QR code is always printed beside it, never on top."
                    />
                </section>

                <section className="space-y-3">
                    <div className="flex items-center justify-between gap-3">
                        <SectionLabel>Ticket types</SectionLabel>
                        <Button variant="outline" size="sm" onClick={() => setTypeOpen('new')}>
                            <Plus className="size-4" /> Add ticket type
                        </Button>
                    </div>
                    <div className="admin-panel overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Type</th>
                                    <th className="px-4 py-2 text-right font-medium">Price</th>
                                    <th className="px-4 py-2 text-right font-medium">Sold</th>
                                    <th className="px-4 py-2 text-right font-medium">Income</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {ticket_types.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-4 py-4">
                                            Add a ticket type, such as Member, Couple or Table of 10, before opening sales.
                                        </td>
                                    </tr>
                                )}
                                {ticket_types.map((t) => (
                                    <tr key={t.id} className={cn('border-t', !t.on_sale && 'text-muted-foreground')}>
                                        <td className="px-4 py-2">
                                            <div className="flex items-center gap-2">
                                                <span
                                                    className="size-3 shrink-0 rounded-full"
                                                    style={{ background: t.colour ?? '#7a1a2a' }}
                                                    aria-hidden
                                                />
                                                <span className="font-medium">{t.name}</span>
                                            </div>
                                            <div className="text-muted-foreground text-xs">
                                                {t.people > 1 ? `${t.people} people` : '1 person'}
                                                {t.members_only && ' · members only'}
                                                {!t.on_sale && ' · not on sale'}
                                            </div>
                                        </td>
                                        <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(t.price_cents)}</td>
                                        <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">
                                            {t.units_sold}
                                            {t.quantity !== null && <span className="text-muted-foreground"> / {t.quantity}</span>}
                                        </td>
                                        <td className="px-4 py-2 text-right whitespace-nowrap tabular-nums">{lkr(t.income_cents)}</td>
                                        <td className="px-2 py-1 text-right">
                                            <Button variant="ghost" size="sm" onClick={() => setTypeOpen(t)} aria-label={`Change ${t.name}`}>
                                                <Pencil className="size-4" />
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="space-y-3">
                    <SectionLabel>Sales, newest first</SectionLabel>
                    <div className="admin-panel overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Buyer</th>
                                    <th className="px-4 py-2 font-medium">Tickets</th>
                                    <th className="px-4 py-2 font-medium">Paid</th>
                                    <th className="px-4 py-2 text-right font-medium">Total</th>
                                    <th className="px-4 py-2">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {sales.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-4 py-4">
                                            No tickets sold yet.
                                        </td>
                                    </tr>
                                )}
                                {sales.map((s) => (
                                    <tr key={s.id} className={cn('border-t align-top', s.voided && 'text-muted-foreground')}>
                                        <td className="px-4 py-2">
                                            <div className={cn('font-medium', s.voided && 'line-through')}>{s.buyer_name}</div>
                                            <div className="text-muted-foreground text-xs">
                                                {[s.member_number, s.buyer_phone, s.buyer_email].filter(Boolean).join(' · ')}
                                            </div>
                                            {s.voided && <div className="text-xs">Voided: {s.void_reason}</div>}
                                        </td>
                                        <td className="px-4 py-2">
                                            <div className="flex flex-wrap gap-1">
                                                {s.tickets.map((t) => (
                                                    <a
                                                        key={t.id}
                                                        href={t.url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className={cn(
                                                            'bg-muted hover:bg-muted/70 rounded-full px-2 py-0.5 font-mono text-xs',
                                                            t.cancelled && 'line-through',
                                                        )}
                                                        title={`Open ticket: ${t.type}${t.of > 1 ? ` · ${t.place} of ${t.of}` : ''} · ${t.holder}`}
                                                    >
                                                        {t.number}
                                                    </a>
                                                ))}
                                            </div>
                                        </td>
                                        <td className="px-4 py-2 text-xs whitespace-nowrap">
                                            {paymentLabel[s.payment_method]}
                                            {s.reference && <div className="text-muted-foreground">{s.reference}</div>}
                                            <div className="text-muted-foreground">
                                                {formatWhen(s.sold_at)}
                                                {` · ${s.sold_by ?? 'bought online'}`}
                                            </div>
                                            {s.tickets_sent_at && (
                                                <div className="text-muted-foreground">Emailed {formatWhen(s.tickets_sent_at)}</div>
                                            )}
                                        </td>
                                        <td
                                            className={cn(
                                                'px-4 py-2 text-right font-semibold whitespace-nowrap tabular-nums',
                                                s.voided && 'line-through',
                                            )}
                                        >
                                            {lkr(s.total_cents)}
                                        </td>
                                        <td className="px-2 py-1 text-right whitespace-nowrap">
                                            {!s.voided && (
                                                <>
                                                    <Button variant="ghost" size="sm" asChild>
                                                        <a
                                                            href={whatsAppLink(s, event.name)}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            aria-label={`Send the tickets to ${s.buyer_name} on WhatsApp`}
                                                        >
                                                            <MessageCircle className="size-4" /> WhatsApp
                                                        </a>
                                                    </Button>
                                                    <Button variant="ghost" size="sm" asChild>
                                                        <a
                                                            href={route('admin.events.sales.tickets', s.id)}
                                                            aria-label={`Download the tickets of ${s.buyer_name} as a PDF`}
                                                        >
                                                            <FileText className="size-4" /> PDF
                                                        </a>
                                                    </Button>
                                                    <GuestNames sale={s} />
                                                    <EmailSale sale={s} />
                                                    {can.void_sales && <VoidSale sale={s} />}
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {can.appoint_admins && <Admins eventId={event.id} admins={admins} />}
            </div>

            {editing && <EventDetailsDialog open={editing} onOpenChange={setEditing} event={event} />}
            {typeOpen && <TicketTypeDialog eventId={event.id} type={typeOpen === 'new' ? undefined : typeOpen} onClose={() => setTypeOpen(null)} />}
            {selling && <SellDialog eventId={event.id} types={ticket_types} onClose={() => setSelling(false)} />}
        </AppLayout>
    );
}
