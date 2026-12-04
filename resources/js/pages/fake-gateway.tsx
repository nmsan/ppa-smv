import { lkr } from '@/lib/money';
import { Head, router } from '@inertiajs/react';
import { FlaskConical } from 'lucide-react';
import { useState } from 'react';

interface Props {
    payment: { reference: string; amount_cents: number; description: string; payer_name: string };
}

/** The fake payment gateway's page: development and tests only. No money moves. */
export default function FakeGateway({ payment }: Props) {
    const [busy, setBusy] = useState(false);
    const choose = (outcome: 'paid' | 'declined' | 'cancelled') =>
        router.post(`/fake-gateway/${payment.reference}`, { outcome }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <div className="min-h-screen bg-slate-100 px-4 py-10 text-slate-900">
            <Head title="Test payment" />
            <div className="mx-auto max-w-md space-y-4">
                <div role="note" className="flex gap-3 rounded-lg border-2 border-dashed border-amber-500 bg-amber-50 p-4 text-sm text-amber-900">
                    <FlaskConical className="size-5 shrink-0" />
                    <p>
                        <strong>Test payment gateway.</strong> No card is needed and no money moves. Choose what the bank should answer.
                    </p>
                </div>
                <div className="space-y-4 rounded-xl border border-slate-300 bg-white p-6">
                    <div>
                        <p className="text-sm text-slate-500">{payment.description}</p>
                        <p className="text-3xl font-semibold tabular-nums">{lkr(payment.amount_cents, true)}</p>
                        <p className="text-sm text-slate-500">
                            Paid by {payment.payer_name} · ref {payment.reference}
                        </p>
                    </div>
                    <div className="grid gap-2">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => choose('paid')}
                            className="rounded-md bg-green-700 px-4 py-2.5 font-semibold text-white disabled:opacity-50"
                        >
                            Pay {lkr(payment.amount_cents)}
                        </button>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => choose('declined')}
                            className="rounded-md border border-red-300 px-4 py-2.5 font-semibold text-red-800 disabled:opacity-50"
                        >
                            Decline (card refused)
                        </button>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => choose('cancelled')}
                            className="rounded-md border border-slate-300 px-4 py-2.5 font-semibold disabled:opacity-50"
                        >
                            Cancel and go back
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
