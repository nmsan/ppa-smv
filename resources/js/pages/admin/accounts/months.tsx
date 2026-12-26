import { CheckList, Notice, PageHeader, panel, Status } from '@/components/admin/page-parts';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Month = {
    month: string;
    label: string;
    status: 'open' | 'current' | 'closed' | 'signed_off';
    closed_by: string | null;
    closed_by_me: boolean;
    signed_off_by: string | null;
    reopened_by: string | null;
    reopen_reason: string | null;
    checks: { label: string; done: boolean }[];
    held_by_others: { name: string; balance_cents: number }[];
};

interface Props {
    can: { keep: boolean; sign_off: boolean };
    opens_on: string | null;
    next_to_close: string | null;
    last_closed: string | null;
    months: Month[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Months', href: '/admin/accounts/months' },
];

const statusLabel: Record<Month['status'], string> = {
    current: 'This month',
    open: 'Open',
    closed: 'Closed, waiting for sign-off',
    signed_off: 'Closed and signed off',
};
const statusTone = { current: 'neutral', open: 'neutral', closed: 'waiting', signed_off: 'done' } as const;

function Reopen({ month, onClose }: { month: Month; onClose: () => void }) {
    const form = useForm({ reason: '' });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Reopen ${month.label}`}
            description="Entries can then be dated in it again. It must be reconciled and closed again, and signed off."
            confirmLabel="Reopen"
            tone="danger"
            processing={form.processing}
            onConfirm={() => form.post(route('admin.accounts.months.reopen', month.month), { preserveScroll: true, onSuccess: onClose })}
        >
            <div className="grid gap-2">
                <Label htmlFor="reason">Why</Label>
                <Input
                    id="reason"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    placeholder="e.g. a bank charge was missed"
                />
                <InputError message={form.errors.reason} />
            </div>
        </ConfirmDialog>
    );
}

/** The months of the books: closed in order once reconciled and counted, signed off by the finance reviewer. */
export default function Months({ can, opens_on, next_to_close, last_closed, months }: Props) {
    const [reopening, setReopening] = useState<Month | null>(null);
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const act = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Months" />
            <div className="space-y-6 p-4">
                <PageHeader
                    title="Months"
                    description="Close each month once its bank is reconciled and the treasurer's cash counted. Nothing can then be dated in it; the finance reviewer signs it off."
                />
                <FlashMessage />
                {errors.form && <Notice>{errors.form}</Notice>}
                {opens_on === null && <Notice tone="info">The books have not been opened yet.</Notice>}

                <div className="space-y-3">
                    {months.map((m) => (
                        <div
                            key={m.month}
                            className={cn(panel, 'space-y-3 p-4', m.month === next_to_close && 'border-amber-300/80 dark:border-amber-500/40')}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-semibold">{m.label}</h2>
                                        <Status tone={statusTone[m.status]}>{statusLabel[m.status]}</Status>
                                        {m.month === next_to_close && <Status tone="waiting">Next to close</Status>}
                                    </div>
                                    <p className="text-muted-foreground text-xs empty:hidden">
                                        {[
                                            m.closed_by && `Closed by ${m.closed_by}`,
                                            m.signed_off_by && `signed off by ${m.signed_off_by}`,
                                            m.status !== 'closed' &&
                                                m.status !== 'signed_off' &&
                                                m.reopened_by &&
                                                `reopened by ${m.reopened_by}: ${m.reopen_reason}`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                            .replace(/^./, (c) => c.toUpperCase())}
                                    </p>
                                </div>
                                <div className="flex gap-2">
                                    {can.keep && m.month === next_to_close && (
                                        <Button
                                            size="sm"
                                            disabled={busy || m.checks.some((c) => !c.done)}
                                            onClick={() => act(route('admin.accounts.months.close', m.month))}
                                        >
                                            Close {m.label}
                                        </Button>
                                    )}
                                    {can.sign_off && m.status === 'closed' && !m.closed_by_me && (
                                        <Button
                                            size="sm"
                                            disabled={busy || m.checks.some((c) => !c.done)}
                                            onClick={() => act(route('admin.accounts.months.sign-off', m.month))}
                                        >
                                            Sign off
                                        </Button>
                                    )}
                                    {can.sign_off && m.month === last_closed && (
                                        <Button size="sm" variant="outline" disabled={busy} onClick={() => setReopening(m)}>
                                            Reopen
                                        </Button>
                                    )}
                                </div>
                            </div>
                            {m.checks.length > 0 && <CheckList checks={m.checks} />}
                            {m.held_by_others.length > 0 && (
                                <p className="text-muted-foreground text-xs">
                                    Cash held by others at the month end:{' '}
                                    {m.held_by_others.map((h) => `${h.name} ${lkr(h.balance_cents, true)}`).join(', ')}.
                                </p>
                            )}
                        </div>
                    ))}
                </div>
                {reopening && <Reopen month={reopening} onClose={() => setReopening(null)} />}
            </div>
        </AppLayout>
    );
}
