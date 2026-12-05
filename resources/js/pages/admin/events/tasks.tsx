import EventWorkspace from '@/components/admin/events/event-workspace';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import {
    dueLabel,
    type EventCan,
    type EventDetails,
    initials,
    type TaskGroup,
    taskGroupLabel,
    type TaskPriority,
    type TaskRow,
} from '@/types/events';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Flag, MoreHorizontal, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';

interface Person {
    id: string;
    name: string;
    responsibility: string | null;
}

interface Props {
    event: EventDetails;
    can: EventCan;
    today: string;
    progress: { done: number; total: number };
    tasks: TaskRow[];
    people: Person[];
}

type Filter = { kind: 'all' } | { kind: 'overdue' } | { kind: 'high' } | { kind: 'person'; id: string } | { kind: 'nobody' };

const groups: TaskGroup[] = ['overdue', 'this_week', 'later', 'no_date', 'done'];
const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-2 text-sm';

/** Quick add: type a title and press Enter. Person and date are optional and can be set on the row afterwards. */
function QuickAdd({ eventId, people }: { eventId: string; people: Person[] }) {
    const form = useForm({ title: '', assignee_id: '', due_on: '' });

    return (
        <form
            className="admin-panel flex flex-wrap items-start gap-2 rounded-xl border p-3"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('admin.events.tasks.store', eventId), { preserveScroll: true, onSuccess: () => form.reset() });
            }}
        >
            <div className="grid min-w-60 flex-[3_1_16rem] gap-1">
                <Input
                    aria-label="New task"
                    placeholder="Add a task, then press Enter"
                    className="h-11"
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                />
                <InputError message={form.errors.title} />
            </div>
            <div className="grid min-w-40 flex-[1_1_10rem] gap-1">
                <select
                    aria-label="Give it to"
                    className={cn(selectClass, 'h-11')}
                    value={form.data.assignee_id}
                    onChange={(e) => form.setData('assignee_id', e.target.value)}
                >
                    <option value="">Nobody yet</option>
                    {people.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.name}
                        </option>
                    ))}
                </select>
                <InputError message={form.errors.assignee_id} />
            </div>
            <div className="grid min-w-36 flex-[1_1_9rem] gap-1">
                <Input
                    type="date"
                    aria-label="Due on"
                    className="h-11"
                    value={form.data.due_on}
                    onChange={(e) => form.setData('due_on', e.target.value)}
                />
                <InputError message={form.errors.due_on} />
            </div>
            <Button type="submit" className="h-11" disabled={form.processing || form.data.title.trim() === ''}>
                <Plus className="size-4" /> Add
            </Button>
        </form>
    );
}

function EditTask({ eventId, task, people, onClose }: { eventId: string; task: TaskRow; people: Person[]; onClose: () => void }) {
    const form = useForm({
        title: task.title,
        details: task.details ?? '',
        assignee_id: task.assignee?.id ?? '',
        due_on: task.due_on ?? '',
        priority: task.priority as TaskPriority,
    });
    // Someone who has left keeps their done tasks; they stay in the list so the task still shows its person.
    const options =
        task.assignee && !people.some((p) => p.id === task.assignee?.id) ? [...people, { ...task.assignee, responsibility: 'left' }] : people;

    return (
        <Dialog open onOpenChange={(o) => !o && !form.processing && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit task</DialogTitle>
                </DialogHeader>
                <form
                    id="edit-task"
                    className="grid gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(route('admin.events.tasks.update', [eventId, task.id]), { preserveScroll: true, onSuccess: onClose });
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="task-title">What needs doing</Label>
                        <Input id="task-title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="task-details">Details (optional)</Label>
                        <textarea
                            id="task-details"
                            rows={3}
                            className="border-input w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={form.data.details}
                            onChange={(e) => form.setData('details', e.target.value)}
                        />
                        <InputError message={form.errors.details} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="task-person">Person</Label>
                            <select
                                id="task-person"
                                className={selectClass}
                                value={form.data.assignee_id}
                                onChange={(e) => form.setData('assignee_id', e.target.value)}
                            >
                                <option value="">Nobody yet</option>
                                {options.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                        {p.responsibility ? ` · ${p.responsibility}` : ''}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.assignee_id} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="task-due">Due on</Label>
                            <Input id="task-due" type="date" value={form.data.due_on} onChange={(e) => form.setData('due_on', e.target.value)} />
                            <InputError message={form.errors.due_on} />
                        </div>
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-2 text-sm leading-none font-medium">Priority</legend>
                        <div className="flex flex-wrap gap-4 text-sm">
                            {(['low', 'normal', 'high'] as TaskPriority[]).map((p) => (
                                <label key={p} className="flex items-center gap-2 capitalize">
                                    <input
                                        type="radio"
                                        name="priority"
                                        checked={form.data.priority === p}
                                        onChange={() => form.setData('priority', p)}
                                    />
                                    {p}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                </form>
                <DialogFooter className="gap-2 sm:gap-0">
                    <Button variant="outline" onClick={onClose} disabled={form.processing}>
                        Cancel
                    </Button>
                    <Button type="submit" form="edit-task" disabled={form.processing}>
                        Save
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function TaskItem({
    task,
    today,
    eventId,
    people,
    canOrganise,
    onEdit,
    onDelete,
}: {
    task: TaskRow;
    today: string;
    eventId: string;
    people: Person[];
    canOrganise: boolean;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const done = task.status === 'done';
    const put = (name: string, data: Record<string, string | null>) =>
        router.put(route(name, [eventId, task.id]), data, { preserveScroll: true, preserveState: true });

    return (
        <li className="flex items-start gap-3 px-4 py-3 sm:px-5">
            <Checkbox
                className="mt-0.5 size-5"
                checked={done}
                disabled={!canOrganise}
                aria-label={done ? `Reopen ${task.title}` : `Mark ${task.title} done`}
                onCheckedChange={(c) => put('admin.events.tasks.status', { status: c ? 'done' : 'to_do' })}
            />
            <div className="min-w-0 flex-1 space-y-1">
                <button
                    type="button"
                    onClick={canOrganise ? onEdit : undefined}
                    className={cn('block text-left font-medium', done && 'text-muted-foreground line-through', canOrganise && 'hover:underline')}
                >
                    {task.title}
                </button>
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <span
                        className={cn(
                            task.overdue ? 'font-semibold text-red-700 dark:text-red-400' : 'text-muted-foreground',
                            done && 'text-green-800 dark:text-green-400',
                        )}
                    >
                        {dueLabel(task, today)}
                    </span>
                    {task.status === 'doing' && (
                        <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                            In progress
                        </span>
                    )}
                    {task.priority === 'high' && !done && (
                        <span className="inline-flex items-center gap-1 text-xs font-semibold text-red-700 dark:text-red-400">
                            <Flag className="size-3" aria-hidden /> High
                        </span>
                    )}
                </p>
            </div>
            {canOrganise && !done ? (
                <select
                    aria-label={`Person for ${task.title}`}
                    className={cn(selectClass, 'w-36 shrink-0 sm:w-44', !task.assignee && 'text-muted-foreground')}
                    value={task.assignee?.id ?? ''}
                    onChange={(e) => put('admin.events.tasks.assign', { assignee_id: e.target.value || null })}
                >
                    <option value="">Nobody yet</option>
                    {people.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.name}
                        </option>
                    ))}
                </select>
            ) : (
                task.assignee && (
                    <span className="flex shrink-0 items-center gap-2 text-sm" title={task.assignee.name}>
                        <span
                            className="bg-accent text-accent-foreground flex size-7 items-center justify-center rounded-full text-xs font-bold"
                            aria-hidden
                        >
                            {initials(task.assignee.name)}
                        </span>
                        <span className="hidden sm:inline">{task.assignee.name}</span>
                    </span>
                )
            )}
            {canOrganise && (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button variant="ghost" size="icon" aria-label={`More for ${task.title}`}>
                            <MoreHorizontal className="size-4" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem onSelect={onEdit}>Edit details</DropdownMenuItem>
                        {task.status === 'to_do' && (
                            <DropdownMenuItem onSelect={() => put('admin.events.tasks.status', { status: 'doing' })}>
                                Mark in progress
                            </DropdownMenuItem>
                        )}
                        {!done && (
                            <>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem className="text-destructive focus:text-destructive" onSelect={onDelete}>
                                    Delete…
                                </DropdownMenuItem>
                            </>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            )}
        </li>
    );
}

export default function EventTasks({ event, can, today, progress, tasks, people }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [filter, setFilter] = useState<Filter>({ kind: 'all' });
    const [editing, setEditing] = useState<TaskRow | null>(null);
    const [deleting, setDeleting] = useState<TaskRow | null>(null);

    const shown = useMemo(
        () =>
            tasks.filter((t) => {
                switch (filter.kind) {
                    case 'overdue':
                        return t.overdue;
                    case 'high':
                        return t.priority === 'high' && t.status !== 'done';
                    case 'person':
                        return t.assignee?.id === filter.id;
                    case 'nobody':
                        return t.assignee === null && t.status !== 'done';
                    default:
                        return true;
                }
            }),
        [tasks, filter],
    );
    const overdue = tasks.filter((t) => t.overdue).length;
    const chips: { label: string; filter: Filter; count?: number }[] = [
        { label: 'All', filter: { kind: 'all' } },
        { label: 'Overdue', filter: { kind: 'overdue' }, count: overdue },
        { label: 'High priority', filter: { kind: 'high' } },
        { label: 'Nobody yet', filter: { kind: 'nobody' } },
    ];
    const same = (a: Filter, b: Filter) => a.kind === b.kind && (a.kind !== 'person' || (b.kind === 'person' && a.id === b.id));

    return (
        <EventWorkspace event={event} can={can} tab="tasks" hideFormError={Boolean(errors.title || errors.assignee_id)}>
            {progress.total > 0 && (
                <div className="space-y-2">
                    <p className="text-sm">
                        <span className="font-bold">{progress.done}</span> of <span className="font-bold">{progress.total}</span> done
                        {overdue > 0 && <span className="font-semibold text-red-700 dark:text-red-400"> · {overdue} overdue</span>}
                    </p>
                    <div className="bg-muted h-2 overflow-hidden rounded-full" aria-hidden>
                        <div className="bg-primary h-2" style={{ width: `${Math.round((progress.done / progress.total) * 100)}%` }} />
                    </div>
                </div>
            )}

            {can.organise && <QuickAdd eventId={event.id} people={people} />}
            {can.organise && people.length === 0 && (
                <p className="text-muted-foreground text-sm">
                    Tasks can go to people on the committee.{' '}
                    <Link href={route('admin.events.committee', event.id)} className="text-primary font-semibold hover:underline">
                        Add the committee
                    </Link>{' '}
                    first, or add tasks now and hand them out later.
                </p>
            )}

            {tasks.length > 0 && (
                <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Show">
                    {chips.map((c) => (
                        <button
                            key={c.label}
                            type="button"
                            aria-pressed={same(filter, c.filter)}
                            onClick={() => setFilter(c.filter)}
                            className={cn(
                                'min-h-9 rounded-full border px-3 text-sm font-medium transition-colors',
                                same(filter, c.filter) ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted',
                            )}
                        >
                            {c.label}
                            {c.count ? ` · ${c.count}` : ''}
                        </button>
                    ))}
                    {people.length > 0 && (
                        <select
                            aria-label="Show one person's tasks"
                            className={cn(selectClass, 'h-9 w-auto rounded-full', filter.kind === 'person' && 'border-primary text-primary')}
                            value={filter.kind === 'person' ? filter.id : ''}
                            onChange={(e) => setFilter(e.target.value ? { kind: 'person', id: e.target.value } : { kind: 'all' })}
                        >
                            <option value="">Anyone</option>
                            {people.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                    )}
                </div>
            )}

            {tasks.length === 0 ? (
                <p className="text-muted-foreground text-sm">No tasks yet.</p>
            ) : shown.length === 0 ? (
                <p className="text-muted-foreground text-sm">Nothing here.</p>
            ) : (
                groups.map((g) => {
                    const rows = shown.filter((t) => t.group === g);
                    if (rows.length === 0) return null;
                    const list = (
                        <ul className="divide-y">
                            {rows.map((t) => (
                                <TaskItem
                                    key={t.id}
                                    task={t}
                                    today={today}
                                    eventId={event.id}
                                    people={people}
                                    canOrganise={can.organise}
                                    onEdit={() => setEditing(t)}
                                    onDelete={() => setDeleting(t)}
                                />
                            ))}
                        </ul>
                    );
                    const heading = (
                        <>
                            <span className={cn(g === 'overdue' && 'text-red-700 dark:text-red-400')}>{taskGroupLabel[g]}</span>
                            <span className="text-muted-foreground font-normal"> · {rows.length}</span>
                        </>
                    );

                    // Done work is kept out of the way, one click to see.
                    return g === 'done' ? (
                        <details key={g} className="admin-panel rounded-xl border">
                            <summary className="cursor-pointer px-5 py-4 font-bold">{heading}</summary>
                            <div className="border-t">{list}</div>
                        </details>
                    ) : (
                        <section key={g} className="admin-panel rounded-xl border">
                            <h2 className="border-b px-5 py-3 font-bold">{heading}</h2>
                            {list}
                        </section>
                    );
                })
            )}

            {editing && <EditTask eventId={event.id} task={editing} people={people} onClose={() => setEditing(null)} />}
            {deleting && (
                <ConfirmDialog
                    open
                    onOpenChange={(o) => !o && setDeleting(null)}
                    title={`Delete "${deleting.title}"?`}
                    description="Use this for a task added by mistake. Done tasks are kept as a record."
                    confirmLabel="Delete"
                    tone="danger"
                    onConfirm={() =>
                        router.delete(route('admin.events.tasks.destroy', [event.id, deleting.id]), {
                            preserveScroll: true,
                            onFinish: () => setDeleting(null),
                        })
                    }
                />
            )}
        </EventWorkspace>
    );
}
