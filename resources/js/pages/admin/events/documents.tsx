import EventWorkspace from '@/components/admin/events/event-workspace';
import ConfirmDialog from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { type EventCan, type EventDetails, formatWhen } from '@/types/events';
import { router, useForm } from '@inertiajs/react';
import { Download, FileImage, FileSpreadsheet, FileText, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';

interface Document {
    id: string;
    title: string;
    kind: string;
    kind_label: string;
    file_name: string;
    mime_type: string;
    size_bytes: number;
    uploaded_by: string | null;
    uploaded_at: string;
    can_delete: boolean;
}

interface Props {
    event: EventDetails;
    can: EventCan;
    documents: Document[];
    kinds: { value: string; label: string }[];
}

function size(bytes: number) {
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function FileIcon({ mime }: { mime: string }) {
    const Icon = mime.startsWith('image/') ? FileImage : /sheet|excel|csv/.test(mime) ? FileSpreadsheet : FileText;
    return <Icon className="text-muted-foreground size-5 shrink-0" aria-hidden />;
}

function UploadForm({ eventId, kinds }: { eventId: string; kinds: Props['kinds'] }) {
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ file: File | null; kind: string; title: string }>({ file: null, kind: '', title: '' });

    return (
        <form
            className="grid gap-3 sm:grid-cols-[1fr_1fr]"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('admin.events.documents.store', eventId), {
                    forceFormData: true,
                    preserveScroll: true,
                    onSuccess: () => {
                        form.reset();
                        if (input.current) input.current.value = '';
                    },
                });
            }}
        >
            <div className="grid gap-1 sm:col-span-2">
                <Label htmlFor="document-file">File</Label>
                <Input
                    id="document-file"
                    ref={input}
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt"
                    onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                />
                <p className="text-muted-foreground text-xs">PDF, photo, Word, Excel or PowerPoint, up to 20 MB.</p>
                <InputError message={form.errors.file} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor="document-kind">What it is</Label>
                <select
                    id="document-kind"
                    className="border-input h-10 rounded-md border bg-transparent px-2 text-sm"
                    value={form.data.kind}
                    onChange={(e) => form.setData('kind', e.target.value)}
                >
                    <option value="">Choose…</option>
                    {kinds.map((k) => (
                        <option key={k.value} value={k.value}>
                            {k.label}
                        </option>
                    ))}
                </select>
                <InputError message={form.errors.kind} />
            </div>
            <div className="grid gap-1">
                <Label htmlFor="document-title">
                    Name <span className="text-muted-foreground font-normal">(optional)</span>
                </Label>
                <Input
                    id="document-title"
                    value={form.data.title}
                    placeholder={form.data.file ? form.data.file.name.replace(/\.[^.]+$/, '') : 'Hotel agreement'}
                    onChange={(e) => form.setData('title', e.target.value)}
                />
                <InputError message={form.errors.title} />
            </div>
            <div className="sm:col-span-2">
                <Button type="submit" disabled={form.processing || !form.data.file}>
                    <Upload className="size-4" /> {form.processing ? 'Uploading…' : 'Add document'}
                </Button>
            </div>
        </form>
    );
}

export default function EventDocuments({ event, can, documents, kinds }: Props) {
    const [kind, setKind] = useState<string>('all');
    const [removing, setRemoving] = useState<Document | null>(null);
    const present = kinds.filter((k) => documents.some((d) => d.kind === k.value));
    const shown = kind === 'all' ? documents : documents.filter((d) => d.kind === kind);

    return (
        <EventWorkspace event={event} can={can} tab="documents">
            <div className="flex flex-wrap items-start gap-6">
                <section className="min-w-0 flex-[3_1_28rem] space-y-3">
                    {present.length > 1 && (
                        <div className="flex flex-wrap gap-1" role="group" aria-label="Show">
                            {[{ value: 'all', label: 'All' }, ...present].map((k) => (
                                <Button
                                    key={k.value}
                                    size="sm"
                                    variant={kind === k.value ? 'secondary' : 'ghost'}
                                    aria-pressed={kind === k.value}
                                    onClick={() => setKind(k.value)}
                                >
                                    {k.label}
                                </Button>
                            ))}
                        </div>
                    )}
                    {shown.length === 0 ? (
                        <p className="admin-panel text-muted-foreground rounded-xl border px-5 py-6 text-sm">
                            No documents yet. Keep the hotel agreement, quotations, the poster and the minutes here, so the whole committee finds them
                            in one place.
                        </p>
                    ) : (
                        <ul className="admin-panel divide-y rounded-xl border">
                            {shown.map((d) => (
                                <li key={d.id} className="flex items-center gap-3 px-5 py-3">
                                    <FileIcon mime={d.mime_type} />
                                    <a
                                        href={route('admin.events.documents.download', { event: event.id, document: d.id })}
                                        className="min-w-0 flex-1"
                                    >
                                        <span className="block truncate font-medium hover:underline">{d.title}</span>
                                        <span className="text-muted-foreground block text-xs">
                                            {[d.kind_label, size(d.size_bytes), d.uploaded_by, formatWhen(d.uploaded_at)].filter(Boolean).join(' · ')}
                                        </span>
                                    </a>
                                    <Button variant="ghost" size="icon" asChild>
                                        <a
                                            href={route('admin.events.documents.download', { event: event.id, document: d.id })}
                                            aria-label={`Download ${d.title}`}
                                        >
                                            <Download className="size-4" />
                                        </a>
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className={cn(!d.can_delete && 'invisible')}
                                        aria-label={`Remove ${d.title}`}
                                        onClick={() => setRemoving(d)}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="admin-panel min-w-0 flex-[2_1_20rem] space-y-3 rounded-xl border p-5">
                    <h2 className="font-bold">Add a document</h2>
                    <p className="text-muted-foreground text-sm">Only the treasurer and this event's admins can open them.</p>
                    <UploadForm eventId={event.id} kinds={kinds} />
                </section>
            </div>

            <ConfirmDialog
                open={removing !== null}
                onOpenChange={(open) => !open && setRemoving(null)}
                title={`Remove ${removing?.title}?`}
                description="The file is deleted. Upload it again if you need it back."
                confirmLabel="Remove"
                cancelLabel="Keep it"
                tone="danger"
                onConfirm={() =>
                    removing &&
                    router.delete(route('admin.events.documents.destroy', { event: event.id, document: removing.id }), {
                        preserveScroll: true,
                        onFinish: () => setRemoving(null),
                    })
                }
            />
        </EventWorkspace>
    );
}
