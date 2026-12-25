import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { lkr } from '@/lib/money';
import { type BooksChoices } from '@/types/accounts';

const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm';

/**
 * "Into which account?" on a money form elsewhere in the platform. Shown only
 * once the books are open. Left on the suggestion, the server picks it from
 * how the money was paid: cash to the person recording it, a transfer or cheque to the bank.
 */
export function MoneyAccountPicker({
    books,
    method,
    value,
    onChange,
    error,
    id = 'money_account_id',
    label = 'Into which account',
    suggestion,
}: {
    books: BooksChoices | null | undefined;
    method: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    id?: string;
    label?: string;
    /** Overrides the suggestion's name, e.g. "Payment provider" for a refund. */
    suggestion?: string;
}) {
    if (!books) return null;
    const suggested = books.money_accounts.find((a) => a.id === (books.defaults[method] ?? books.defaults.cash));

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <select id={id} className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
                <option value="">Suggested: {suggestion ?? suggested?.name ?? 'the usual account'}</option>
                {books.money_accounts.map((a) => (
                    <option key={a.id} value={a.id}>
                        {a.name}
                    </option>
                ))}
                {(books.advances ?? []).length > 0 && (
                    <optgroup label="Paid earlier as an advance">
                        {books.advances!.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}: {lkr(a.held_cents, true)} left
                            </option>
                        ))}
                    </optgroup>
                )}
            </select>
            <InputError message={error} />
        </div>
    );
}

/** "Whose money is it?" for a contribution: its event's fund by default, the general fund, or a fund for a set purpose. */
export function FundPicker({
    books,
    value,
    onChange,
    error,
    defaultLabel,
}: {
    books: BooksChoices | null | undefined;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    defaultLabel: string;
}) {
    if (!books) return null;

    return (
        <div className="grid gap-2">
            <Label htmlFor="fund_id">Whose money it is</Label>
            <select id="fund_id" className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
                <option value="">{defaultLabel}</option>
                {books.funds.map((f) => (
                    <option key={f.id} value={f.id}>
                        {f.name}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </div>
    );
}
