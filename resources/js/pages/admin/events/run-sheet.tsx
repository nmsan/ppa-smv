import EventWorkspace from '@/components/admin/events/event-workspace';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type EventCan, type EventDetails } from '@/types/events';
import { router, useForm } from '@inertiajs/react';
import { FileDown, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Item {
    id: string;
    starts_at: string;
    ends_at: string | null;
    title: string;
    notes: string | null;
    lead: { id: string; name: string; current: boolean } | null;
}

interface Props {
    event: EventDetails;
    can: EventCan;
    items: Item[];
    committee: { id: string; name: string; responsibility: string | null }[];
}

const blank = { starts_at: '', ends_at: '', title: '', notes: '', lead_id: '' };

/** Add or change one line. The same form serves both, so the run sheet reads the same way it is written. */
function LineForm({ eventId, committee, item, onDone }: { eventId: string; committee: Props['committee']; item?: Item; onDone?: () => void }) {
    const form = useForm(
        item
            ? {
                  starts_at: item.starts_at,
                  ends_at: item.ends_at ?? '',
                  title: item.title,
                  notes: item.notes ?? '',
                  lead_id: item.lead?.current ? item.lead.id : '',
              }
            : blank,
    );
    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                if (item) onDone?.();
                else form.reset();
            },
        };
        if (item) form.put(route('admin.events.run-sheet.update', { event: eventId, item: item.id }), options);
        else form.post(route('admin.events.run-sheet.store', eventId), options);
    };

    return (
        <form
            className="grid gap-3 sm:grid-cols-[auto_auto_1fr]"
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <div className="grid gap-1">
                <Label htmlFor={`start-${item?.id ?? 'new'}`}>From</Label>
                <Input
                    id={`start-${item?.id ?? 'new'}`}
                    type="time"
                    className="w-32"
                    value={form.data.starts_at}
                    onChange={(e) => form.setData('starts_at', e.target.value)}
                />
                <InputError message={form.errors.starts_at} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`end-${item?.id ?? 'new'}`}>
                    To <span className="text-muted-foreground font-normal">(optional)</span>
                </Label>
                <Input
                    id={`end-${item?.id ?? 'new'}`}
                    type="time"
                    className="w-32"
                    value={form.data.ends_at}
                    onChange={(e) => form.setData('ends_at', e.target.value)}
                />
                <InputError message={form.errors.ends_at} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`title-${item?.id ?? 'new'}`}>What happens</Label>
                <Input
                    id={`title-${item?.id ?? 'new'}`}
                    value={form.data.title}
                    placeholder="Welcome speech by the President"
                    onChange={(e) => form.setData('title', e.target.value)}
                />
                <InputError message={form.errors.title} />
            </div>
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor={`lead-${item?.id ?? 'new'}`}>Who looks after it</Label>
                <select
                    id={`lead-${item?.id ?? 'new'}`}
                    className="border-input h-10 rounded-md border bg-transparent px-2 text-sm"
                    value={form.data.lead_id}
                    onChange={(e) => form.setData('lead_id', e.target.value)}
                >
                    <option value="">Nobody in particular</option>
                    {committee.map((c) => (
                        <option key={c.id} value={c.id}>
                            {c.name}
                            {c.responsibility ? ` · ${c.responsibility}` : ''}
                        </option>
                    ))}
                </select>
                <InputError message={form.errors.lead_id} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor={`notes-${item?.id ?? 'new'}`}>
                    Notes <span className="text-muted-foreground font-normal">(optional)</span>
                </Label>
                <Input
                    id={`notes-${item?.id ?? 'new'}`}
                    value={form.data.notes}
                    placeholder="Microphone at the stage, 5 minutes"
                    onChange={(e) => form.setData('notes', e.target.value)}
                />
                <InputError message={form.errors.notes} />
            </div>
            <div className="flex gap-2 sm:col-span-3">
                <Button type="submit" disabled={form.processing}>
                    {item ? (
                        'Save'
                    ) : (
                        <>
                            <Plus className="size-4" /> Add to the run sheet
                        </>
                    )}
                </Button>
                {item && (
                    <Button type="button" variant="ghost" onClick={onDone}>
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}

export default function RunSheet({ event, can, items, committee }: Props) {
    const [editing, setEditing] = useState<string | null>(null);
    const [removing, setRemoving] = useState<Item | null>(null);
    const editable = can.organise;

    return (
        <EventWorkspace
            event={event}
            can={can}
            tab="run-sheet"
            action={
                items.length > 0 && (
                    <Button variant="outline" asChild>
                        <a href={route('admin.events.run-sheet.pdf', event.id)}>
                            <FileDown className="size-4" /> Print (PDF)
                        </a>
                    </Button>
                )
            }
        >
            <p className="text-muted-foreground max-w-3xl text-sm">
                The timetable for the day: what happens when, and who on the committee looks after it. Print it for the helpers; the printout lists
                the committee's phone numbers.
            </p>

            <section className="admin-panel rounded-xl border">
                {items.length === 0 ? (
                    <p className="text-muted-foreground px-5 py-6 text-sm">
                        Nothing on the run sheet yet.{editable && ' Start with when the hall opens, then add each part of the evening.'}
                    </p>
                ) : (
                    <ol className="divide-y">
                        {items.map((item) =>
                            editing === item.id ? (
                                <li key={item.id} className="bg-muted/30 px-5 py-4">
                                    <LineForm eventId={event.id} committee={committee} item={item} onDone={() => setEditing(null)} />
                                </li>
                            ) : (
                                <li key={item.id} className="group flex gap-4 px-5 py-3">
                                    <span className="w-28 shrink-0 font-bold tabular-nums">
                                        {item.starts_at}
                                        {item.ends_at && <span className="text-muted-foreground font-normal">–{item.ends_at}</span>}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium">{item.title}</span>
                                        {item.notes && <span className="text-muted-foreground block text-sm">{item.notes}</span>}
                                    </span>
                                    <span className="text-muted-foreground hidden w-44 shrink-0 text-sm sm:block">
                                        {item.lead ? (
                                            <>
                                                {item.lead.name}
                                                {!item.lead.current && ' (left the committee)'}
                                            </>
                                        ) : (
                                            '–'
                                        )}
                                    </span>
                                    {editable && (
                                        <span className="flex shrink-0 gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Change ${item.title}`}
                                                onClick={() => setEditing(item.id)}
                                            >
                                                <Pencil className="size-4" />
                                            </Button>
                                            <Button variant="ghost" size="icon" aria-label={`Remove ${item.title}`} onClick={() => setRemoving(item)}>
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </span>
                                    )}
                                </li>
                            ),
                        )}
                    </ol>
                )}
            </section>

            {editable && (
                <section className="admin-panel space-y-3 rounded-xl border p-5">
                    <h2 className="font-bold">Add a line</h2>
                    {committee.length === 0 && (
                        <p className="text-muted-foreground text-sm">Add people on the Committee tab to say who looks after each part.</p>
                    )}
                    <LineForm eventId={event.id} committee={committee} />
                </section>
            )}

            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title={`Remove ${removing?.starts_at} ${removing?.title}?`}
                confirmLabel="Remove"
                cancelLabel="Keep it"
                tone="danger"
                onConfirm={() =>
                    removing &&
                    router.delete(route('admin.events.run-sheet.destroy', { event: event.id, item: removing.id }), {
                        preserveScroll: true,
                        onFinish: () => setRemoving(null),
                    })
                }
            />
        </EventWorkspace>
    );
}
