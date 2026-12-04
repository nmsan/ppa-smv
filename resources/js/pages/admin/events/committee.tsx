import EventWorkspace from '@/components/admin/events/event-workspace';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { type CommitteeCandidate, type CommitteeRow, type EventCan, type EventDetails, initials } from '@/types/events';
import { router, useForm, usePage } from '@inertiajs/react';
import { Crown, MoreHorizontal, Search, UserPlus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface Props {
    event: EventDetails;
    can: EventCan;
    committee: CommitteeRow[];
    search: string;
    candidates: CommitteeCandidate[];
}

/** What people usually look after; anything else can be typed. */
const suggestions = ['Food & drinks', 'Sound', 'Decor', 'Tickets', 'Sponsors', 'Transport'];

function Avatar({ name, coordinator = false }: { name: string; coordinator?: boolean }) {
    return (
        <span
            className={cn(
                'flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                coordinator ? 'bg-primary text-primary-foreground' : 'bg-accent text-accent-foreground',
            )}
            aria-hidden
        >
            {initials(name)}
        </span>
    );
}

function ResponsibilityChips({ value, onPick }: { value: string; onPick: (v: string) => void }) {
    return (
        <div className="flex flex-wrap gap-2">
            {suggestions.map((s) => (
                <button
                    key={s}
                    type="button"
                    onClick={() => onPick(s)}
                    aria-pressed={value === s}
                    className={cn(
                        'min-h-9 rounded-full border px-3 text-sm font-medium transition-colors',
                        value === s ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted',
                    )}
                >
                    {s}
                </button>
            ))}
        </div>
    );
}

/**
 * Add member: one search box (name, M-number or phone) with results as you
 * type, then what they look after. Two clicks, no long form.
 */
function AddMember({
    eventId,
    search,
    candidates,
    onDone,
}: {
    eventId: string;
    search: string;
    candidates: CommitteeCandidate[];
    onDone: () => void;
}) {
    const [query, setQuery] = useState(search);
    const [picked, setPicked] = useState<CommitteeCandidate | null>(null);
    const form = useForm({ member_id: '', responsibility: '', is_coordinator: false as boolean });
    const first = useRef(true);

    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.get(route('admin.events.committee', eventId), query.trim() ? { search: query } : {}, {
                only: ['candidates', 'search'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 250);
        return () => clearTimeout(timer);
    }, [query, eventId]);

    const pick = (c: CommitteeCandidate) => {
        setPicked(c);
        form.setData('member_id', c.id);
    };

    return (
        <section aria-labelledby="add-member" className="admin-panel space-y-4 rounded-xl border p-5">
            <div className="flex items-center justify-between gap-2">
                <h2 id="add-member" className="font-bold">
                    Add to the committee
                </h2>
                <Button variant="ghost" size="icon" aria-label="Close" onClick={onDone}>
                    <X className="size-4" />
                </Button>
            </div>

            {!picked ? (
                <div className="space-y-2">
                    <Label htmlFor="member-search">Find a member</Label>
                    <div className="relative">
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden />
                        <Input
                            id="member-search"
                            autoFocus
                            className="h-11 pl-9"
                            placeholder="Name, M-number or phone"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            autoComplete="off"
                        />
                    </div>
                    {query.trim().length >= 2 && (
                        <ul className="divide-y rounded-lg border" aria-live="polite">
                            {candidates.length === 0 && <li className="text-muted-foreground px-3 py-3 text-sm">No current member matches.</li>}
                            {candidates.map((c) => (
                                <li key={c.id}>
                                    <button
                                        type="button"
                                        onClick={() => pick(c)}
                                        className="hover:bg-muted/60 flex w-full items-center gap-3 px-3 py-2.5 text-left"
                                    >
                                        <Avatar name={c.name} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block font-medium">{c.name}</span>
                                            <span className="text-muted-foreground block text-xs">
                                                {[c.membership_number, c.batch && `${c.batch} batch`, !c.has_login && 'no login']
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <InputError message={form.errors.member_id} />
                </div>
            ) : (
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('admin.events.committee.store', eventId), { preserveScroll: true, onSuccess: onDone });
                    }}
                >
                    <div className="flex items-center gap-3">
                        <Avatar name={picked.name} />
                        <span className="min-w-0 flex-1">
                            <span className="block font-semibold">{picked.name}</span>
                            <span className="text-muted-foreground block text-xs">
                                {[picked.membership_number, picked.batch && `${picked.batch} batch`].filter(Boolean).join(' · ')}
                            </span>
                        </span>
                        <Button type="button" variant="ghost" size="sm" onClick={() => setPicked(null)}>
                            Change
                        </Button>
                    </div>
                    {!picked.has_login && (
                        <p className="bg-muted/50 rounded-lg px-3 py-2 text-sm">
                            {picked.name} has no login yet. You can still give them tasks; they will get them by email.
                        </p>
                    )}
                    <div className="space-y-2">
                        <Label htmlFor="responsibility">What they look after</Label>
                        <ResponsibilityChips value={form.data.responsibility} onPick={(v) => form.setData('responsibility', v)} />
                        <Input
                            id="responsibility"
                            placeholder="Or type it"
                            value={form.data.responsibility}
                            onChange={(e) => form.setData('responsibility', e.target.value)}
                        />
                        <InputError message={form.errors.responsibility} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.is_coordinator}
                            onChange={(e) => form.setData('is_coordinator', e.target.checked)}
                        />
                        Coordinator of this event
                    </label>
                    <InputError message={form.errors.member_id} />
                    <Button type="submit" disabled={form.processing} className="min-h-11">
                        <UserPlus className="size-4" /> Add {picked.name.split(' ')[0]}
                    </Button>
                </form>
            )}
        </section>
    );
}

function EditResponsibility({ eventId, row, onClose }: { eventId: string; row: CommitteeRow; onClose: () => void }) {
    const form = useForm({ responsibility: row.responsibility ?? '', is_coordinator: row.is_coordinator });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`What ${row.name.split(' ')[0]} looks after`}
            confirmLabel="Save"
            processing={form.processing}
            onConfirm={() => form.put(route('admin.events.committee.update', [eventId, row.id]), { preserveScroll: true, onSuccess: onClose })}
        >
            <div className="space-y-3">
                <ResponsibilityChips value={form.data.responsibility} onPick={(v) => form.setData('responsibility', v)} />
                <Input
                    aria-label="Responsibility"
                    value={form.data.responsibility}
                    onChange={(e) => form.setData('responsibility', e.target.value)}
                />
                <InputError message={form.errors.responsibility} />
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="size-4"
                        checked={form.data.is_coordinator}
                        onChange={(e) => form.setData('is_coordinator', e.target.checked)}
                    />
                    Coordinator of this event
                </label>
            </div>
        </ConfirmDialog>
    );
}

/** Removing asks who takes over their open tasks, or leaves them for nobody. */
function RemoveMember({ eventId, row, others, onClose }: { eventId: string; row: CommitteeRow; others: CommitteeRow[]; onClose: () => void }) {
    const form = useForm({ reassign_to: '' });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Remove ${row.name} from the committee?`}
            description="Tasks they finished stay with their name."
            confirmLabel="Remove"
            tone="danger"
            processing={form.processing}
            onConfirm={() => form.delete(route('admin.events.committee.destroy', [eventId, row.id]), { preserveScroll: true, onSuccess: onClose })}
        >
            {row.open_tasks > 0 && (
                <div className="grid gap-2">
                    <Label htmlFor="reassign">
                        Who takes over their {row.open_tasks} open {row.open_tasks === 1 ? 'task' : 'tasks'}?
                    </Label>
                    <select
                        id="reassign"
                        className="border-input h-11 w-full rounded-md border bg-transparent px-3 text-sm"
                        value={form.data.reassign_to}
                        onChange={(e) => form.setData('reassign_to', e.target.value)}
                    >
                        <option value="">Nobody yet (leave unassigned)</option>
                        {others.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.name}
                                {o.responsibility ? ` · ${o.responsibility}` : ''}
                            </option>
                        ))}
                    </select>
                    <InputError message={(form.errors as Record<string, string>).assignee_id} />
                </div>
            )}
        </ConfirmDialog>
    );
}

function Person({
    row,
    eventId,
    canOrganise,
    onEdit,
    onRemove,
}: {
    row: CommitteeRow;
    eventId: string;
    canOrganise: boolean;
    onEdit: () => void;
    onRemove: () => void;
}) {
    return (
        <li className="flex items-center gap-3 px-5 py-3">
            <Avatar name={row.name} coordinator={row.is_coordinator} />
            <span className="min-w-0 flex-1">
                <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="font-semibold">{row.name}</span>
                    {row.is_admin && <span className="bg-muted rounded px-1.5 py-0.5 text-xs font-semibold">admin</span>}
                    {!row.has_login && (
                        <span
                            className="rounded border border-dashed px-1.5 py-0.5 text-xs"
                            title="They have no login, so they won't see their tasks online. Tasks still reach them by email."
                        >
                            no login
                        </span>
                    )}
                </span>
                <span className="text-muted-foreground block text-sm">
                    {[row.responsibility ?? 'No responsibility yet', row.membership_number, row.batch && `${row.batch} batch`]
                        .filter(Boolean)
                        .join(' · ')}
                </span>
            </span>
            <a
                href={route('admin.events.tasks', eventId)}
                className={cn('hidden text-sm whitespace-nowrap sm:block', row.open_tasks > 0 ? 'font-semibold' : 'text-muted-foreground')}
            >
                {row.open_tasks === 0 ? 'No open tasks' : `${row.open_tasks} open ${row.open_tasks === 1 ? 'task' : 'tasks'}`}
            </a>
            {canOrganise && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" aria-label={`More for ${row.name}`}>
                            <MoreHorizontal className="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem onSelect={onEdit}>Change responsibility</DropdownMenuItem>
                        {row.phone && (
                            <DropdownMenuItem asChild>
                                <a href={`tel:${row.phone}`}>Call {row.phone}</a>
                            </DropdownMenuItem>
                        )}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={onRemove}>
                            Remove from committee…
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </li>
    );
}

export default function EventCommittee({ event, can, committee, search, candidates }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [adding, setAdding] = useState(search !== '' || Boolean(errors.member_id));
    const [editing, setEditing] = useState<CommitteeRow | null>(null);
    const [removing, setRemoving] = useState<CommitteeRow | null>(null);
    const coordinator = committee.find((r) => r.is_coordinator);
    const rest = committee.filter((r) => !r.is_coordinator);

    return (
        <EventWorkspace
            event={event}
            can={can}
            tab="committee"
            hideFormError={Boolean(errors.member_id)}
            action={
                can.organise &&
                !adding && (
                    <Button onClick={() => setAdding(true)}>
                        <UserPlus className="size-4" /> Add member
                    </Button>
                )
            }
        >
            <div className="flex flex-wrap items-start gap-6">
                <div className="min-w-0 flex-[3_1_28rem] space-y-6">
                    <section className="admin-panel rounded-xl border">
                        <h2 className="flex items-center gap-2 px-5 pt-5 pb-2 font-bold">
                            <Crown className="text-gold-500 size-4" aria-hidden /> Coordinator
                        </h2>
                        {coordinator ? (
                            <ul>
                                <Person
                                    row={coordinator}
                                    eventId={event.id}
                                    canOrganise={can.organise}
                                    onEdit={() => setEditing(coordinator)}
                                    onRemove={() => setRemoving(coordinator)}
                                />
                            </ul>
                        ) : (
                            <p className="text-muted-foreground px-5 pb-5 text-sm">
                                Nobody yet. Choose one when you add someone, or from a member's ⋯ menu.
                            </p>
                        )}
                    </section>

                    <section className="admin-panel rounded-xl border">
                        <h2 className="px-5 pt-5 pb-2 font-bold">
                            Committee <span className="text-muted-foreground font-normal">· {committee.length}</span>
                        </h2>
                        {rest.length === 0 ? (
                            <p className="text-muted-foreground px-5 pb-5 text-sm">
                                {committee.length === 0
                                    ? 'Add the members organising this event, then hand out tasks to them. Being on the committee does not give access to this admin portal.'
                                    : 'Nobody else yet.'}
                            </p>
                        ) : (
                            <ul className="divide-y border-t">
                                {rest.map((r) => (
                                    <Person
                                        key={r.id}
                                        row={r}
                                        eventId={event.id}
                                        canOrganise={can.organise}
                                        onEdit={() => setEditing(r)}
                                        onRemove={() => setRemoving(r)}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                </div>

                {adding && can.organise && (
                    <div className="min-w-0 flex-[2_1_20rem]">
                        <AddMember eventId={event.id} search={search} candidates={candidates} onDone={() => setAdding(false)} />
                    </div>
                )}
            </div>

            {editing && <EditResponsibility eventId={event.id} row={editing} onClose={() => setEditing(null)} />}
            {removing && (
                <RemoveMember
                    eventId={event.id}
                    row={removing}
                    others={committee.filter((r) => r.id !== removing.id)}
                    onClose={() => setRemoving(null)}
                />
            )}
        </EventWorkspace>
    );
}
