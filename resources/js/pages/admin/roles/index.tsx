import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import FormErrorSummary from '@/components/domain/form-error-summary';
import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type Account, type BreadcrumbItem, type Office } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Info, LoaderCircle, Plus, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Roles', href: '/admin/roles' }];

interface Props {
    roles: Office[];
    accounts: Account[];
    search: string;
}

function AddPersonDialog({ office, accounts, search, onClose }: { office: Office | null; accounts: Account[]; search: string; onClose: () => void }) {
    const [query, setQuery] = useState(search);
    const [adding, setAdding] = useState<number | null>(null);
    const first = useRef(true);

    useEffect(() => {
        if (office) setQuery('');
    }, [office]);

    // Looks people up as they type, a moment after they stop, reloading only the matches.
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        const timer = window.setTimeout(() => {
            router.get(route('admin.roles.index'), query.trim() ? { search: query.trim() } : {}, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['accounts', 'search'],
            });
        }, 300);
        return () => window.clearTimeout(timer);
    }, [query]);

    const holderIds = new Set(office?.holders.map((h) => h.id) ?? []);
    const add = (account: Account) => {
        if (!office) return;
        setAdding(account.id);
        router.post(
            route('admin.roles.assign', office.name),
            { user_id: account.id },
            { preserveScroll: true, onSuccess: onClose, onFinish: () => setAdding(null) },
        );
    };

    return (
        <Dialog open={office !== null} onOpenChange={(open) => !open && adding === null && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add a {office?.label.toLowerCase()}</DialogTitle>
                    <DialogDescription>Search by name or email. The person must already have an account on the website.</DialogDescription>
                </DialogHeader>
                <div className="grid gap-2">
                    <Label htmlFor="role-search">Name or email</Label>
                    <Input id="role-search" type="search" autoFocus value={query} onChange={(e) => setQuery(e.target.value)} autoComplete="off" />
                </div>
                <ul className="max-h-80 divide-y overflow-y-auto rounded-md border">
                    {query.trim().length < 2 && <li className="text-muted-foreground px-3 py-4 text-sm">Type at least two letters.</li>}
                    {query.trim().length >= 2 && accounts.length === 0 && (
                        <li className="text-muted-foreground px-3 py-4 text-sm">No account matches “{query.trim()}”.</li>
                    )}
                    {query.trim().length >= 2 &&
                        accounts.map((account) => (
                            <li key={account.id} className="flex items-center justify-between gap-3 px-3 py-2">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium">{account.name}</p>
                                    <p className="text-muted-foreground truncate text-sm">{account.email}</p>
                                </div>
                                {holderIds.has(account.id) ? (
                                    <span className="text-muted-foreground text-sm">Already holds it</span>
                                ) : (
                                    <Button size="sm" onClick={() => add(account)} disabled={adding !== null}>
                                        {adding === account.id && <LoaderCircle className="size-4 animate-spin" />}
                                        Add
                                    </Button>
                                )}
                            </li>
                        ))}
                </ul>
            </DialogContent>
        </Dialog>
    );
}

export default function Roles({ roles, accounts, search }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [addingTo, setAddingTo] = useState<Office | null>(null);
    const [toRemove, setToRemove] = useState<{ office: Office; person: Account } | null>(null);
    const [removing, setRemoving] = useState(false);

    const remove = () => {
        if (!toRemove) return;
        setRemoving(true);
        router.delete(route('admin.roles.remove', [toRemove.office.name, toRemove.person.id]), {
            preserveScroll: true,
            onSuccess: () => setToRemove(null),
            onFinish: () => setRemoving(false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Roles" />
            <div className="max-w-4xl space-y-6 p-4">
                <HeadingSmall
                    title="Roles"
                    description="Who holds each office. A person can hold more than one role, and taking one away leaves the others."
                />
                <FlashMessage />
                <FormErrorSummary errors={errors} action="saved" />

                <div className="grid gap-4 md:grid-cols-2">
                    {roles.map((office) => (
                        <section
                            key={office.name}
                            className="admin-panel flex flex-col gap-3 rounded-xl border p-5"
                            aria-labelledby={`role-${office.name}`}
                        >
                            <div className="flex items-baseline justify-between gap-2">
                                <h2 id={`role-${office.name}`} className="text-lg font-semibold">
                                    {office.label}
                                </h2>
                                <span className="text-muted-foreground text-sm">
                                    {office.holders.length} {office.holders.length === 1 ? 'person' : 'people'}
                                </span>
                            </div>

                            {office.holders.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Nobody holds this role.</p>
                            ) : (
                                <ul className="divide-y">
                                    {office.holders.map((person) => (
                                        <li key={person.id} className="flex items-center justify-between gap-3 py-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">{person.name}</p>
                                                <p className="text-muted-foreground truncate text-sm">{person.email}</p>
                                            </div>
                                            {!office.appointedElsewhere && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Remove ${person.name} from ${office.label}`}
                                                    onClick={() => setToRemove({ office, person })}
                                                >
                                                    <X className="size-4" />
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}

                            <div className="mt-auto pt-1">
                                {office.appointedElsewhere ? (
                                    <p className="text-muted-foreground flex gap-2 text-sm">
                                        <Info className="mt-0.5 size-4 shrink-0" /> {office.appointedElsewhere}
                                    </p>
                                ) : (
                                    <Button variant="outline" size="sm" onClick={() => setAddingTo(office)}>
                                        <Plus className="size-4" /> Add person
                                    </Button>
                                )}
                            </div>
                        </section>
                    ))}
                </div>
            </div>

            <AddPersonDialog office={addingTo} accounts={accounts} search={search} onClose={() => setAddingTo(null)} />

            <ConfirmDialog
                open={toRemove !== null}
                onOpenChange={(open) => !open && setToRemove(null)}
                title={`Remove ${toRemove?.person.name ?? ''}?`}
                description={`${toRemove?.person.name ?? ''} will no longer be ${toRemove?.office.label.toLowerCase() ?? ''}. Their other roles stay.`}
                confirmLabel="Remove"
                tone="danger"
                processing={removing}
                onConfirm={remove}
            />
        </AppLayout>
    );
}
