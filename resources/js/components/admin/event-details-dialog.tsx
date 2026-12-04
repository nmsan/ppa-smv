import FormErrorSummary from '@/components/domain/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type EventCategory, type EventDetails, type EventVisibility, categoryLabel } from '@/types/events';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler } from 'react';

/** "2027-03-15 19:00" → "2027-03-15T19:00" for a datetime-local field. */
const local = (value: string | null | undefined) => (value ? value.replace(' ', 'T') : '');

/** Creates an event (no `event`) or changes its details. */
export default function EventDetailsDialog({
    open,
    onOpenChange,
    event,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    event?: EventDetails;
}) {
    const form = useForm({
        name: event?.name ?? '',
        venue: event?.venue ?? '',
        starts_at: local(event?.starts_at),
        sales_close_at: local(event?.sales_close_at),
        capacity: event?.capacity?.toString() ?? '',
        description: event?.description ?? '',
        category: (event?.category ?? 'other') as EventCategory,
        visibility: (event?.visibility ?? 'public') as EventVisibility,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const done = { preserveScroll: true, onSuccess: () => onOpenChange(false) };
        if (event) {
            form.put(route('admin.events.update', event.id), done);
        } else {
            form.post(route('admin.events.store'));
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{event ? 'Event details' : 'New event'}</DialogTitle>
                        <DialogDescription>
                            {event ? 'Changes show on new tickets straight away.' : 'It starts as a draft. Add ticket types, then open sales.'}
                        </DialogDescription>
                    </DialogHeader>
                    <FormErrorSummary errors={form.errors} action="saved" />
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Dinner dance 2027"
                            autoFocus
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="starts_at">Starts</Label>
                            <Input
                                id="starts_at"
                                type="datetime-local"
                                value={form.data.starts_at}
                                onChange={(e) => form.setData('starts_at', e.target.value)}
                            />
                            <InputError message={form.errors.starts_at} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="venue">Venue</Label>
                            <Input
                                id="venue"
                                value={form.data.venue}
                                onChange={(e) => form.setData('venue', e.target.value)}
                                placeholder="Waters Edge, Battaramulla"
                            />
                            <InputError message={form.errors.venue} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="capacity">Capacity (people)</Label>
                            <Input
                                id="capacity"
                                inputMode="numeric"
                                value={form.data.capacity}
                                onChange={(e) => form.setData('capacity', e.target.value)}
                                placeholder="No limit"
                            />
                            <InputError message={form.errors.capacity} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="sales_close_at">Sales close</Label>
                            <Input
                                id="sales_close_at"
                                type="datetime-local"
                                value={form.data.sales_close_at}
                                onChange={(e) => form.setData('sales_close_at', e.target.value)}
                            />
                            <InputError message={form.errors.sales_close_at} />
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="category">Kind of event</Label>
                            <select
                                id="category"
                                className="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm"
                                value={form.data.category}
                                onChange={(e) => form.setData('category', e.target.value as EventCategory)}
                            >
                                {(Object.keys(categoryLabel) as EventCategory[]).map((c) => (
                                    <option key={c} value={c}>
                                        {categoryLabel[c]}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.category} />
                        </div>
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm leading-none font-medium">Who it is for</legend>
                            <div className="flex flex-wrap gap-4 text-sm">
                                {(
                                    [
                                        ['public', 'Everyone'],
                                        ['members', 'Members only'],
                                    ] as const
                                ).map(([value, label]) => (
                                    <label key={value} className="flex min-h-9 items-center gap-2">
                                        <input
                                            type="radio"
                                            name="visibility"
                                            value={value}
                                            checked={form.data.visibility === value}
                                            onChange={() => form.setData('visibility', value)}
                                        />
                                        {label}
                                    </label>
                                ))}
                            </div>
                            <InputError message={form.errors.visibility} />
                        </fieldset>
                    </div>
                    <p className="text-muted-foreground -mt-2 text-xs">
                        A members-only event is left off the public website, and only signed-in members can buy online.
                    </p>
                    <div className="grid gap-2">
                        <Label htmlFor="description">Description</Label>
                        <textarea
                            id="description"
                            rows={3}
                            className="border-input w-full rounded-md border bg-transparent px-3 py-2 text-sm"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                            placeholder="Shown on the ticket page: dress code, parking, what is included."
                        />
                        <InputError message={form.errors.description} />
                    </div>
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            {event ? 'Save details' : 'Create event'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
