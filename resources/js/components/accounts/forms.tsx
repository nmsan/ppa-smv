import { selectClass } from '@/components/accounts/line-editor';
import FormErrorSummary, { focusFirstError } from '@/components/domain/form-error-summary';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEventHandler, type ReactNode } from 'react';

export type Choice = { id: string; name: string };

/** A form in a dialog, with the error summary and Cancel / submit buttons. */
export function FormDialog({
    title,
    description,
    onClose,
    onSubmit,
    processing,
    errors,
    submitLabel,
    children,
}: {
    title: string;
    description?: ReactNode;
    onClose: () => void;
    onSubmit: FormEventHandler;
    processing: boolean;
    errors: Partial<Record<string, string>>;
    submitLabel: string;
    children: ReactNode;
}) {
    return (
        <Dialog open onOpenChange={(o) => !o && !processing && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <form onSubmit={onSubmit} className="space-y-4" noValidate>
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        {description && <DialogDescription>{description}</DialogDescription>}
                    </DialogHeader>
                    <FormErrorSummary errors={errors} action="recorded" />
                    {children}
                    <DialogFooter className="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" onClick={onClose} disabled={processing}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function Field({ id, label, error, hint, children }: { id: string; label: string; error?: string; hint?: string; children: ReactNode }) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export function ChoiceSelect({
    id,
    value,
    onChange,
    choices,
    empty = 'Choose…',
}: {
    id: string;
    value: string;
    onChange: (v: string) => void;
    choices: Choice[];
    empty?: string;
}) {
    return (
        <select id={id} className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">{empty}</option>
            {choices.map((c) => (
                <option key={c.id} value={c.id}>
                    {c.name}
                </option>
            ))}
        </select>
    );
}

/** What it is for: an event, a fund for a set purpose, or (left empty) the general fund. Sends event_id or fund_id. */
export function PurposeSelect({
    value,
    onChange,
    funds,
    events,
    error,
}: {
    value: string;
    onChange: (fundId: string, eventId: string, value: string) => void;
    funds: (Choice & { kind: string })[];
    events: (Choice & { date?: string })[];
    error?: string;
}) {
    return (
        <Field id="purpose" label="What it is for" error={error}>
            <select
                id="purpose"
                className={selectClass}
                value={value}
                onChange={(e) => {
                    const [kind, id] = e.target.value.split(':');
                    onChange(kind === 'fund' ? id : '', kind === 'event' ? id : '', e.target.value);
                }}
            >
                <option value="">General fund</option>
                {events.length > 0 && (
                    <optgroup label="Events">
                        {events.map((ev) => (
                            <option key={ev.id} value={`event:${ev.id}`}>
                                {ev.name}
                            </option>
                        ))}
                    </optgroup>
                )}
                {funds.filter((f) => f.kind === 'restricted').length > 0 && (
                    <optgroup label="Funds for a set purpose">
                        {funds
                            .filter((f) => f.kind === 'restricted')
                            .map((f) => (
                                <option key={f.id} value={`fund:${f.id}`}>
                                    {f.name}
                                </option>
                            ))}
                    </optgroup>
                )}
            </select>
        </Field>
    );
}

export function FileInput({
    id,
    label,
    onChange,
    error,
    hint,
}: {
    id: string;
    label: string;
    onChange: (f: File | null) => void;
    error?: string;
    hint?: string;
}) {
    return (
        <Field id={id} label={label} error={error} hint={hint}>
            <Input id={id} type="file" accept="image/*,application/pdf" onChange={(e) => onChange(e.target.files?.[0] ?? null)} />
        </Field>
    );
}

/**
 * Money paid or received on a loan or an advance: date, account, amount, and
 * for money paid out, the bill or a reason there is none.
 */
export function MovementDialog({
    title,
    description,
    url,
    moneyAccounts,
    today,
    suggested,
    paidOut,
    submitLabel,
    onClose,
}: {
    title: string;
    description?: ReactNode;
    url: string;
    moneyAccounts: Choice[];
    today: string;
    suggested?: string;
    paidOut: boolean;
    submitLabel: string;
    onClose: () => void;
}) {
    const form = useForm<{
        entered_on: string;
        money_account_id: string;
        amount: string;
        cheque_number: string;
        reference: string;
        evidence: File | null;
        no_evidence_reason: string;
    }>({
        entered_on: today,
        money_account_id: moneyAccounts[0]?.id ?? '',
        amount: suggested ?? '',
        cheque_number: '',
        reference: '',
        evidence: null,
        no_evidence_reason: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, forceFormData: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title={title}
            description={description}
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel={submitLabel}
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="entered_on" label="Date" error={form.errors.entered_on}>
                    <Input
                        id="entered_on"
                        type="date"
                        max={today}
                        value={form.data.entered_on}
                        onChange={(e) => form.setData('entered_on', e.target.value)}
                    />
                </Field>
                <Field id="amount" label="Amount (LKR)" error={form.errors.amount}>
                    <Input id="amount" inputMode="decimal" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                </Field>
                <Field id="money_account_id" label={paidOut ? 'Paid from' : 'Received into'} error={form.errors.money_account_id}>
                    <ChoiceSelect
                        id="money_account_id"
                        value={form.data.money_account_id}
                        onChange={(v) => form.setData('money_account_id', v)}
                        choices={moneyAccounts}
                    />
                </Field>
                <Field
                    id={paidOut ? 'cheque_number' : 'reference'}
                    label={paidOut ? 'Cheque number (optional)' : 'Reference (optional)'}
                    error={paidOut ? form.errors.cheque_number : form.errors.reference}
                >
                    <Input
                        id={paidOut ? 'cheque_number' : 'reference'}
                        value={paidOut ? form.data.cheque_number : form.data.reference}
                        onChange={(e) => form.setData(paidOut ? 'cheque_number' : 'reference', e.target.value)}
                    />
                </Field>
            </div>
            {paidOut && (
                <>
                    <FileInput
                        id="evidence"
                        label="Receipt or acknowledgement"
                        onChange={(f) => form.setData('evidence', f)}
                        error={form.errors.evidence}
                    />
                    <Field id="no_evidence_reason" label="Or why there is none" error={form.errors.no_evidence_reason}>
                        <Input
                            id="no_evidence_reason"
                            value={form.data.no_evidence_reason}
                            onChange={(e) => form.setData('no_evidence_reason', e.target.value)}
                        />
                    </Field>
                </>
            )}
        </FormDialog>
    );
}
