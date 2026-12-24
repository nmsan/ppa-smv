import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { lkr } from '@/lib/money';
import { type AccountOption, type EventOption, type FundOption, groupLabel, typedCents } from '@/types/accounts';
import { Plus, X } from 'lucide-react';

export const selectClass = 'border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm';

/** One line of a split receipt or payment. `fund` is '' (general fund), a fund id, or "event:<id>". */
export type LineInput = {
    account_id: string;
    fund: string;
    amount: string;
    memo: string;
};

export const blankLine = (): LineInput => ({ account_id: '', fund: '', amount: '', memo: '' });

/** What the server takes for a line: an event's fund is named by the event, so a new event's fund is made on first use. */
export function toServerLine(line: LineInput) {
    const { fund, ...rest } = line;
    return {
        ...rest,
        fund_id: fund && !fund.startsWith('event:') ? fund : null,
        event_id: fund.startsWith('event:') ? fund.slice(6) : null,
    };
}

export function FundSelect({
    id,
    value,
    onChange,
    funds,
    events,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    funds: FundOption[];
    events: EventOption[];
}) {
    return (
        <select id={id} aria-label="Fund" className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">General fund</option>
            {funds.filter((f) => f.kind === 'restricted').length > 0 && (
                <optgroup label="Restricted funds">
                    {funds
                        .filter((f) => f.kind === 'restricted')
                        .map((f) => (
                            <option key={f.id} value={f.id}>
                                {f.name}
                            </option>
                        ))}
                </optgroup>
            )}
            {events.length > 0 && (
                <optgroup label="Events">
                    {events.map((e) => (
                        <option key={e.id} value={`event:${e.id}`}>
                            {e.name} ({e.date})
                        </option>
                    ))}
                </optgroup>
            )}
        </select>
    );
}

export function AccountSelect({
    id,
    value,
    onChange,
    accounts,
    placeholder = 'Choose…',
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    accounts: AccountOption[];
    placeholder?: string;
}) {
    const groups = [...new Set(accounts.map((a) => a.group))];
    return (
        <select id={id} className={selectClass} value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">{placeholder}</option>
            {groups.map((g) => (
                <optgroup key={g} label={groupLabel[g] ?? g}>
                    {accounts
                        .filter((a) => a.group === g)
                        .map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                </optgroup>
            ))}
        </select>
    );
}

/**
 * The lines of a receipt or payment. One line is the usual case; split it when
 * one cheque or deposit covers more than one thing (a donation and a loan, or
 * the band and the lights), so each part goes to its own account and fund.
 */
export default function LineEditor({
    lines,
    onChange,
    accounts,
    funds,
    events,
    errors,
}: {
    lines: LineInput[];
    onChange: (lines: LineInput[]) => void;
    accounts: AccountOption[];
    funds: FundOption[];
    events: EventOption[];
    errors: Partial<Record<string, string>>;
}) {
    const set = (i: number, patch: Partial<LineInput>) => onChange(lines.map((l, j) => (j === i ? { ...l, ...patch } : l)));
    const total = lines.reduce((sum, l) => sum + typedCents(l.amount), 0);

    return (
        <div className="space-y-3">
            {lines.map((line, i) => {
                const account = accounts.find((a) => a.id === line.account_id);
                return (
                    <div key={i} className="grid gap-2 rounded-md border p-3 sm:grid-cols-[1fr_1fr_8rem_auto]">
                        <div className="grid gap-1">
                            <AccountSelect
                                id={`lines.${i}.account_id`}
                                value={line.account_id}
                                onChange={(v) => set(i, { account_id: v })}
                                accounts={accounts}
                                placeholder="What for…"
                            />
                            <InputError message={errors[`lines.${i}.account_id`]} />
                        </div>
                        <div className="grid gap-1">
                            {account?.needs_fund !== false ? (
                                <FundSelect
                                    id={`lines.${i}.fund`}
                                    value={line.fund}
                                    onChange={(v) => set(i, { fund: v })}
                                    funds={funds}
                                    events={events}
                                />
                            ) : (
                                <p className="text-muted-foreground self-center text-xs">Not part of any fund</p>
                            )}
                            <InputError message={errors[`lines.${i}.fund_id`] ?? errors[`lines.${i}.event_id`]} />
                        </div>
                        <div className="grid gap-1">
                            <Input
                                id={`lines.${i}.amount`}
                                aria-label="Amount (LKR)"
                                inputMode="decimal"
                                placeholder="Amount"
                                value={line.amount}
                                onChange={(e) => set(i, { amount: e.target.value.replace(/[^\d.,]/g, '') })}
                            />
                            <InputError message={errors[`lines.${i}.amount`]} />
                        </div>
                        <div className="flex items-start">
                            {lines.length > 1 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove line"
                                    onClick={() => onChange(lines.filter((_, j) => j !== i))}
                                >
                                    <X className="size-4" />
                                </Button>
                            )}
                        </div>
                        {lines.length > 1 && (
                            <Input
                                className="sm:col-span-3"
                                aria-label="Note for this line"
                                placeholder="Note for this line (optional)"
                                value={line.memo}
                                onChange={(e) => set(i, { memo: e.target.value })}
                            />
                        )}
                    </div>
                );
            })}
            <div className="flex items-center justify-between">
                <Button type="button" variant="outline" size="sm" onClick={() => onChange([...lines, blankLine()])} disabled={lines.length >= 20}>
                    <Plus className="size-4" />
                    Split
                </Button>
                <span className="text-sm">
                    Total <strong className="tabular-nums">{lkr(total, total % 100 !== 0)}</strong>
                </span>
            </div>
            <InputError message={errors.lines} />
        </div>
    );
}
