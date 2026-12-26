import { Notice, PageHeader, panel, Status } from '@/components/admin/page-parts';
import SectionLabel from '@/components/admin/section-label';
import ConfirmDialog from '@/components/confirm-dialog';
import FlashMessage from '@/components/domain/flash-message';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';

type Approval = {
    id: string;
    entered_on: string;
    counterparty: string;
    description: string;
    amount_cents: number;
    paid_from: string | null;
    cheque_number: string | null;
    lines: { account: string | null; amount: string | null; memo: string | null }[];
    has_evidence: boolean;
    no_evidence_reason: string | null;
    requested_by: string | null;
    requested_by_me: boolean;
    decision: string | null;
    decided_by: string | null;
    reason: string | null;
    entry_id: string | null;
    entry_number: string | null;
};

interface Props {
    can: { keep: boolean; approve: boolean };
    limit_cents: number | null;
    waiting: Approval[];
    decided: Approval[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Payments to approve', href: '/admin/accounts/approvals' },
];

function Reject({ approval, onClose }: { approval: Approval; onClose: () => void }) {
    const form = useForm({ reason: '' });

    return (
        <ConfirmDialog
            open
            onOpenChange={(o) => !o && onClose()}
            title={`Do not approve ${lkr(approval.amount_cents, true)} to ${approval.counterparty}`}
            description="It will not be entered in the books. The treasurer sees your reason."
            confirmLabel="Do not approve"
            tone="danger"
            processing={form.processing}
            onConfirm={() => form.post(route('admin.accounts.approvals.reject', approval.id), { preserveScroll: true, onSuccess: onClose })}
        >
            <div className="grid gap-2">
                <Label htmlFor="reason">Why</Label>
                <Input id="reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                <InputError message={form.errors.reason} />
            </div>
        </ConfirmDialog>
    );
}

/** Payments above the approval limit, waiting for the finance reviewer. */
export default function Approvals({ can, limit_cents, waiting, decided }: Props) {
    const [rejecting, setRejecting] = useState<Approval | null>(null);
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const act = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Payments to approve" />
            <div className="space-y-8 p-4">
                <PageHeader
                    title="Payments to approve"
                    description={
                        limit_cents === null
                            ? 'No approval limit is set, so payments are entered at once.'
                            : `A payment above ${lkr(limit_cents)} waits here for the finance reviewer before it is entered.`
                    }
                />
                <FlashMessage />
                {errors.form && <Notice>{errors.form}</Notice>}

                <section className="space-y-3">
                    <SectionLabel>Waiting{waiting.length > 0 && ` · ${waiting.length}`}</SectionLabel>
                    {waiting.length === 0 ? (
                        <Notice tone="done">Nothing is waiting.</Notice>
                    ) : (
                        waiting.map((a) => (
                            <div key={a.id} className={`${panel} space-y-3 p-4 text-sm`}>
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="font-semibold">{a.counterparty}</p>
                                        <p className="text-muted-foreground">
                                            {formatDate(a.entered_on)} · {a.description}
                                            {a.paid_from && ` · from ${a.paid_from}`}
                                            {a.cheque_number && ` · cheque ${a.cheque_number}`} · entered by {a.requested_by ?? 'someone'}
                                        </p>
                                    </div>
                                    <p className="text-lg font-semibold whitespace-nowrap tabular-nums">{lkr(a.amount_cents, true)}</p>
                                </div>
                                <ul className="bg-muted/40 divide-y rounded-lg text-xs">
                                    {a.lines.map((l, i) => (
                                        <li key={i} className="flex justify-between gap-4 px-3 py-1.5">
                                            <span>
                                                {l.account}
                                                {l.memo && <span className="text-muted-foreground"> · {l.memo}</span>}
                                            </span>
                                            <span className="whitespace-nowrap tabular-nums">Rs. {l.amount}</span>
                                        </li>
                                    ))}
                                </ul>
                                {!a.has_evidence && a.no_evidence_reason && (
                                    <p className="text-xs">
                                        <span className="text-muted-foreground">No bill:</span> {a.no_evidence_reason}
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    {a.has_evidence && (
                                        <Button size="sm" variant="ghost" asChild>
                                            <a href={route('admin.accounts.approvals.evidence', a.id)} target="_blank" rel="noreferrer">
                                                <FileText className="size-4" /> Bill
                                            </a>
                                        </Button>
                                    )}
                                    {can.approve && !a.requested_by_me && (
                                        <>
                                            <Button size="sm" disabled={busy} onClick={() => act(route('admin.accounts.approvals.approve', a.id))}>
                                                Approve
                                            </Button>
                                            <Button size="sm" variant="outline" disabled={busy} onClick={() => setRejecting(a)}>
                                                Do not approve
                                            </Button>
                                        </>
                                    )}
                                    {(a.requested_by_me || can.keep) && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            disabled={busy}
                                            onClick={() => act(route('admin.accounts.approvals.withdraw', a.id))}
                                        >
                                            Withdraw
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))
                    )}
                </section>

                {decided.length > 0 && (
                    <section className="space-y-3">
                        <SectionLabel>Decided lately</SectionLabel>
                        <div className={`${panel} overflow-x-auto`}>
                            <table className="w-full text-sm">
                                <tbody>
                                    {decided.map((a) => (
                                        <tr key={a.id} className="border-t first:border-t-0">
                                            <td className="px-3 py-2">
                                                {a.counterparty}
                                                <span className="text-muted-foreground block text-xs">
                                                    {formatDate(a.entered_on)} · {a.description}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{lkr(a.amount_cents, true)}</td>
                                            <td className="px-3 py-2 text-xs">
                                                {a.decision === 'approved' && (
                                                    <>
                                                        <Status tone="done">Approved</Status> by {a.decided_by}
                                                        {a.entry_id && (
                                                            <>
                                                                {' '}
                                                                as{' '}
                                                                <Link href={route('admin.accounts.entries.show', a.entry_id)} className="underline">
                                                                    {a.entry_number}
                                                                </Link>
                                                            </>
                                                        )}
                                                    </>
                                                )}
                                                {a.decision === 'rejected' && (
                                                    <>
                                                        <Status tone="stopped">Not approved</Status> by {a.decided_by}: {a.reason}
                                                    </>
                                                )}
                                                {a.decision === 'withdrawn' && (
                                                    <>
                                                        <Status tone="neutral">Withdrawn</Status> by {a.decided_by}
                                                    </>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                )}
                {rejecting && <Reject approval={rejecting} onClose={() => setRejecting(null)} />}
            </div>
        </AppLayout>
    );
}
