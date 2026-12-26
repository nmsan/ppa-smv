import { ChoiceSelect, Field, FileInput, FormDialog, type Choice } from '@/components/accounts/forms';
import { selectClass } from '@/components/accounts/line-editor';
import { Empty, MoneyTile, Notice, PageHeader, panel, Tiles } from '@/components/accounts/page';
import StatTile from '@/components/dashboard/stat-tile';
import FlashMessage from '@/components/domain/flash-message';
import { focusFirstError } from '@/components/domain/form-error-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Item = {
    id: string;
    name: string;
    description: string | null;
    serial_number: string | null;
    acquired_on: string | null;
    cost_cents: number | null;
    on_books: boolean;
    book_cents: number | null;
    holder: string | null;
    location: string | null;
    disposed_on: string | null;
    disposal_note: string | null;
};

interface Props {
    can: { keep: boolean };
    opens_on: string | null;
    items: Item[];
    on_books_cents: number;
    opening_unclaimed_cents: number;
    limit_cents: number | null;
    disposal_kinds: { value: string; label: string }[];
    money_accounts: Choice[];
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Equipment', href: '/admin/accounts/equipment' },
];

function AddItem({ props, onClose }: { props: Props; onClose: () => void }) {
    const form = useForm<{
        name: string;
        how: string;
        description: string;
        serial_number: string;
        acquired_on: string;
        cost: string;
        holder: string;
        location: string;
        money_account_id: string;
        bought_from: string;
        cheque_number: string;
        evidence: File | null;
        no_evidence_reason: string;
    }>({
        name: '',
        how: props.opens_on ? 'bought' : 'not_on_books',
        description: '',
        serial_number: '',
        acquired_on: props.today,
        cost: '',
        holder: '',
        location: '',
        money_account_id: props.money_accounts[0]?.id ?? '',
        bought_from: '',
        cheque_number: '',
        evidence: null,
        no_evidence_reason: '',
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.equipment.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: onClose,
            onError: focusFirstError,
        });
    };
    const bought = form.data.how === 'bought';

    return (
        <FormDialog
            title="Add to the register"
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Add"
        >
            <Field
                id="how"
                label="How the association has it"
                error={form.errors.how}
                hint={props.limit_cents !== null ? `Only things costing ${lkr(props.limit_cents)} or more go on the balance sheet.` : undefined}
            >
                <select id="how" className={selectClass} value={form.data.how} onChange={(e) => form.setData('how', e.target.value)}>
                    {props.opens_on && <option value="bought">Bought now: pay for it and keep it on the balance sheet</option>}
                    {props.opening_unclaimed_cents > 0 && (
                        <option value="in_opening">Owned when the books were opened (in the opening balance)</option>
                    )}
                    <option value="not_on_books">Not on the balance sheet: cheap, given, or spent when bought</option>
                </select>
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="name" label="What it is" error={form.errors.name}>
                    <Input
                        id="name"
                        placeholder="e.g. Epson projector"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field id="serial_number" label="Serial number (optional)" error={form.errors.serial_number}>
                    <Input id="serial_number" value={form.data.serial_number} onChange={(e) => form.setData('serial_number', e.target.value)} />
                </Field>
                <Field id="acquired_on" label={bought ? 'Date bought' : 'Date it came (optional)'} error={form.errors.acquired_on}>
                    <Input
                        id="acquired_on"
                        type="date"
                        max={props.today}
                        value={form.data.acquired_on}
                        onChange={(e) => form.setData('acquired_on', e.target.value)}
                    />
                </Field>
                <Field
                    id="cost"
                    label={form.data.how === 'not_on_books' ? 'Cost or value (optional, LKR)' : 'Cost (LKR)'}
                    error={form.errors.cost ?? (form.errors as Record<string, string>).in_opening}
                >
                    <Input id="cost" inputMode="decimal" value={form.data.cost} onChange={(e) => form.setData('cost', e.target.value)} />
                </Field>
                <Field id="holder" label="Who has it (optional)" error={form.errors.holder}>
                    <Input id="holder" value={form.data.holder} onChange={(e) => form.setData('holder', e.target.value)} />
                </Field>
                <Field id="location" label="Where it is kept (optional)" error={form.errors.location}>
                    <Input id="location" value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
                </Field>
            </div>
            {bought && (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="bought_from" label="Bought from" error={form.errors.bought_from}>
                            <Input id="bought_from" value={form.data.bought_from} onChange={(e) => form.setData('bought_from', e.target.value)} />
                        </Field>
                        <Field id="money_account_id" label="Paid from" error={form.errors.money_account_id}>
                            <ChoiceSelect
                                id="money_account_id"
                                value={form.data.money_account_id}
                                onChange={(v) => form.setData('money_account_id', v)}
                                choices={props.money_accounts}
                            />
                        </Field>
                        <Field id="cheque_number" label="Cheque number (optional)" error={form.errors.cheque_number}>
                            <Input
                                id="cheque_number"
                                value={form.data.cheque_number}
                                onChange={(e) => form.setData('cheque_number', e.target.value)}
                            />
                        </Field>
                    </div>
                    <FileInput id="evidence" label="Bill" onChange={(f) => form.setData('evidence', f)} error={form.errors.evidence} />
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

function HandOver({ item, onClose }: { item: Item; onClose: () => void }) {
    const form = useForm({ holder: '', location: item.location ?? '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.equipment.hand-over', item.id), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title={`Who has the ${item.name} now`}
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Save"
        >
            <Field id="holder" label="Now with" error={form.errors.holder}>
                <Input id="holder" value={form.data.holder} onChange={(e) => form.setData('holder', e.target.value)} />
            </Field>
            <Field id="location" label="Kept at (optional)" error={form.errors.location}>
                <Input id="location" value={form.data.location} onChange={(e) => form.setData('location', e.target.value)} />
            </Field>
        </FormDialog>
    );
}

function Dispose({ item, props, onClose }: { item: Item; props: Props; onClose: () => void }) {
    const form = useForm({ disposed_on: props.today, how: 'sold', proceeds: '', money_account_id: props.money_accounts[0]?.id ?? '', note: '' });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.equipment.dispose', item.id), { preserveScroll: true, onSuccess: onClose, onError: focusFirstError });
    };

    return (
        <FormDialog
            title={`The ${item.name} is gone`}
            description={
                item.on_books
                    ? `It comes off the balance sheet at ${lkr(item.book_cents ?? 0, true)}; any difference from what it fetched is a loss or a gain.`
                    : undefined
            }
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Take it off the register"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                <Field id="how" label="What happened" error={form.errors.how}>
                    <select id="how" className={selectClass} value={form.data.how} onChange={(e) => form.setData('how', e.target.value)}>
                        {props.disposal_kinds.map((k) => (
                            <option key={k.value} value={k.value}>
                                {k.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id="disposed_on" label="Date" error={form.errors.disposed_on}>
                    <Input
                        id="disposed_on"
                        type="date"
                        max={props.today}
                        value={form.data.disposed_on}
                        onChange={(e) => form.setData('disposed_on', e.target.value)}
                    />
                </Field>
                {form.data.how === 'sold' && (
                    <>
                        <Field id="proceeds" label="Sold for (LKR)" error={form.errors.proceeds}>
                            <Input
                                id="proceeds"
                                inputMode="decimal"
                                value={form.data.proceeds}
                                onChange={(e) => form.setData('proceeds', e.target.value)}
                            />
                        </Field>
                        <Field id="money_account_id" label="Received into" error={form.errors.money_account_id}>
                            <ChoiceSelect
                                id="money_account_id"
                                value={form.data.money_account_id}
                                onChange={(v) => form.setData('money_account_id', v)}
                                choices={props.money_accounts}
                            />
                        </Field>
                    </>
                )}
            </div>
            <Field id="note" label="Note (optional)" error={form.errors.note}>
                <Input id="note" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
            </Field>
        </FormDialog>
    );
}

/** The equipment register: what the association owns, who has it, and what is on the balance sheet. */
export default function Equipment(props: Props) {
    const { can, items, on_books_cents, opening_unclaimed_cents } = props;
    const [adding, setAdding] = useState(false);
    const [handing, setHanding] = useState<Item | null>(null);
    const [disposing, setDisposing] = useState<Item | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Equipment" />
            <div className="space-y-6 p-4">
                <PageHeader title="Equipment" description="What the association owns and who has it.">
                    {can.keep && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" /> Add to the register
                        </Button>
                    )}
                </PageHeader>
                <FlashMessage />
                <Tiles count={2}>
                    <MoneyTile label="On the balance sheet" cents={on_books_cents} detail="At cost" />
                    <StatTile
                        label="Items owned"
                        value={<span className="text-lg sm:text-2xl">{items.filter((i) => !i.disposed_on).length}</span>}
                        detail="Not counting anything gone"
                    />
                </Tiles>
                {opening_unclaimed_cents > 0 && (
                    <Notice>
                        <span className="font-medium whitespace-nowrap">{lkr(opening_unclaimed_cents, true)}</span> of equipment in the opening
                        balance is not yet on the register. Add each thing owned then.
                    </Notice>
                )}
                {items.length === 0 ? (
                    <Empty>Nothing on the register yet.</Empty>
                ) : (
                    <div className={`${panel} overflow-x-auto`}>
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Item</th>
                                    <th className="px-3 py-2 font-medium">With</th>
                                    <th className="px-3 py-2 text-right font-medium">On the balance sheet</th>
                                    <th className="px-3 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((i) => (
                                    <tr key={i.id} className={i.disposed_on ? 'text-muted-foreground border-t align-top' : 'border-t align-top'}>
                                        <td className="px-3 py-2">
                                            {i.name}
                                            <span className="text-muted-foreground block text-xs">
                                                {[
                                                    i.serial_number && `No. ${i.serial_number}`,
                                                    i.acquired_on && formatDate(i.acquired_on),
                                                    i.cost_cents !== null && lkr(i.cost_cents, true),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                                {i.disposed_on && ` · ${i.disposal_note} on ${formatDate(i.disposed_on)}`}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2">
                                            {i.holder ?? '—'}
                                            {i.location && <span className="text-muted-foreground block text-xs">{i.location}</span>}
                                        </td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                            {i.on_books ? lkr(i.book_cents ?? 0, true) : 'No'}
                                        </td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                            {can.keep && !i.disposed_on && (
                                                <div className="flex justify-end gap-2">
                                                    <Button size="sm" variant="outline" onClick={() => setHanding(i)}>
                                                        Hand over
                                                    </Button>
                                                    <Button size="sm" variant="ghost" onClick={() => setDisposing(i)}>
                                                        Gone
                                                    </Button>
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {adding && <AddItem props={props} onClose={() => setAdding(false)} />}
                {handing && <HandOver item={handing} onClose={() => setHanding(null)} />}
                {disposing && <Dispose item={disposing} props={props} onClose={() => setDisposing(null)} />}
            </div>
        </AppLayout>
    );
}
