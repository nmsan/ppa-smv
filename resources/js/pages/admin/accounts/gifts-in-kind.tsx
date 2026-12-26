import { ChoiceSelect, Field, FileInput, FormDialog, PurposeSelect, type Choice } from '@/components/accounts/forms';
import { Empty, MoneyTile, PageHeader, panel, Tiles } from '@/components/accounts/page';
import StatTile from '@/components/dashboard/stat-tile';
import FlashMessage from '@/components/domain/flash-message';
import { focusFirstError } from '@/components/domain/form-error-summary';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { lkr } from '@/lib/money';
import { type BreadcrumbItem } from '@/types';
import { formatDate } from '@/types/accounts';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEventHandler } from 'react';

type Gift = {
    id: string;
    number: string;
    entered_on: string;
    giver: string | null;
    description: string;
    replaced: string;
    for: string | null;
    value_cents: number;
    has_evidence: boolean;
    reversed: boolean;
};

interface Props {
    can: { keep: boolean };
    gifts: Gift[];
    total_cents: number;
    expense_accounts: Choice[];
    funds: (Choice & { kind: string })[];
    events: (Choice & { date: string })[];
    supporters: Choice[];
    today: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/admin/accounts' },
    { title: 'Gifts in kind', href: '/admin/accounts/gifts-in-kind' },
];

function AddGift({ props, onClose }: { props: Props; onClose: () => void }) {
    const [purpose, setPurpose] = useState('');
    const form = useForm<{
        received_on: string;
        giver: string;
        supporter_id: string;
        description: string;
        account_id: string;
        fund_id: string;
        event_id: string;
        value: string;
        valued_how: string;
        evidence: File | null;
    }>({
        received_on: props.today,
        giver: '',
        supporter_id: '',
        description: '',
        account_id: '',
        fund_id: '',
        event_id: '',
        value: '',
        valued_how: '',
        evidence: null,
    });
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('admin.accounts.gifts-in-kind.store'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: onClose,
            onError: focusFirstError,
        });
    };

    return (
        <FormDialog
            title="Record a gift in kind"
            description="Something given instead of money, in place of what the association would have bought. It is entered as both a sponsorship in kind and the cost it replaced."
            onClose={onClose}
            onSubmit={submit}
            processing={form.processing}
            errors={form.errors}
            submitLabel="Record the gift"
        >
            <div className="grid gap-4 sm:grid-cols-2">
                {props.supporters.length > 0 && (
                    <Field id="supporter_id" label="Given by, if a supporter" error={form.errors.supporter_id}>
                        <ChoiceSelect
                            id="supporter_id"
                            value={form.data.supporter_id}
                            onChange={(v) => form.setData('supporter_id', v)}
                            choices={props.supporters}
                            empty="Not a supporter"
                        />
                    </Field>
                )}
                <Field id="giver" label={props.supporters.length > 0 ? 'Or their name' : 'Given by'} error={form.errors.giver}>
                    <Input id="giver" value={form.data.giver} onChange={(e) => form.setData('giver', e.target.value)} />
                </Field>
                <Field id="description" label="What was given" error={form.errors.description}>
                    <Input
                        id="description"
                        placeholder="e.g. 12 trophies"
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </Field>
                <Field id="received_on" label="Date" error={form.errors.received_on}>
                    <Input
                        id="received_on"
                        type="date"
                        max={props.today}
                        value={form.data.received_on}
                        onChange={(e) => form.setData('received_on', e.target.value)}
                    />
                </Field>
                <Field id="account_id" label="What it replaced" error={form.errors.account_id ?? (form.errors as Record<string, string>).lines}>
                    <ChoiceSelect
                        id="account_id"
                        value={form.data.account_id}
                        onChange={(v) => form.setData('account_id', v)}
                        choices={props.expense_accounts}
                    />
                </Field>
                <Field id="value" label="Value agreed (LKR)" error={form.errors.value}>
                    <Input id="value" inputMode="decimal" value={form.data.value} onChange={(e) => form.setData('value', e.target.value)} />
                </Field>
            </div>
            <PurposeSelect
                value={purpose}
                funds={props.funds}
                events={props.events}
                error={form.errors.fund_id ?? form.errors.event_id}
                onChange={(fundId, eventId, value) => {
                    setPurpose(value);
                    form.setData((d) => ({ ...d, fund_id: fundId, event_id: eventId }));
                }}
            />
            <Field id="valued_how" label="How the value was agreed (optional)" error={form.errors.valued_how}>
                <Input
                    id="valued_how"
                    placeholder="e.g. the shop's price list"
                    value={form.data.valued_how}
                    onChange={(e) => form.setData('valued_how', e.target.value)}
                />
            </Field>
            <FileInput id="evidence" label="Photo or letter (optional)" onChange={(f) => form.setData('evidence', f)} error={form.errors.evidence} />
        </FormDialog>
    );
}

/** Gifts given instead of money: shown apart, never in receipts and payments. */
export default function GiftsInKind(props: Props) {
    const { can, gifts, total_cents } = props;
    const [adding, setAdding] = useState(false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Gifts in kind" />
            <div className="space-y-6 p-4">
                <PageHeader
                    title="Gifts in kind"
                    description="Trophies, a generator, a discount on the dinner packs. Each is income and the matching cost, so no surplus changes and no money moves."
                >
                    {can.keep && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" /> Record a gift
                        </Button>
                    )}
                </PageHeader>
                <FlashMessage />
                <Tiles count={2}>
                    <MoneyTile label="Value in all" cents={total_cents} detail="As agreed with each giver" />
                    <StatTile
                        label="Gifts"
                        value={<span className="text-lg sm:text-2xl">{gifts.filter((g) => !g.reversed).length}</span>}
                        detail="Not counting any reversed"
                    />
                </Tiles>
                {gifts.length === 0 ? (
                    <Empty>No gifts in kind yet.</Empty>
                ) : (
                    <div className={`${panel} overflow-x-auto`}>
                        <table className="w-full text-sm">
                            <tbody>
                                {gifts.map((g) => (
                                    <tr key={g.id} className="border-t align-top first:border-t-0">
                                        <td className="px-3 py-2">
                                            {g.description}
                                            <span className="text-muted-foreground block text-xs">
                                                {formatDate(g.entered_on)} · from {g.giver} · in place of {g.replaced}
                                                {g.for && ` · ${g.for}`}
                                                {g.reversed && ' · reversed'}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{lkr(g.value_cents, true)}</td>
                                        <td className="px-3 py-2 text-right text-xs">
                                            <Link href={route('admin.accounts.entries.show', g.id)} className="underline">
                                                {g.number}
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {adding && <AddGift props={props} onClose={() => setAdding(false)} />}
            </div>
        </AppLayout>
    );
}
