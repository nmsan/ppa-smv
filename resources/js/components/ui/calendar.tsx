import { ChevronLeft, ChevronRight } from 'lucide-react';
import * as React from 'react';

import { addDays, addMonths, daysInMonth, fromIso, inRange, MONTHS, todayIso, toIso, weekday } from '@/lib/dates';
import { cn } from '@/lib/utils';

const WEEKDAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];

const navButton =
    'text-muted-foreground hover:bg-accent hover:text-accent-foreground focus-visible:ring-ring inline-flex size-8 items-center justify-center rounded-md transition-colors focus-visible:ring-2 focus-visible:outline-hidden disabled:pointer-events-none disabled:opacity-30';

const captionButton =
    'hover:bg-accent hover:text-accent-foreground focus-visible:ring-ring rounded-md px-2 py-1 text-sm font-semibold transition-colors focus-visible:ring-2 focus-visible:outline-hidden';

const cell =
    'focus-visible:ring-ring relative inline-flex items-center justify-center rounded-md text-sm transition-colors focus-visible:ring-2 focus-visible:outline-hidden disabled:pointer-events-none';

type View = 'days' | 'months' | 'years';

export type CalendarProps = {
    /** The chosen date as YYYY-MM-DD, or an empty string. */
    value: string;
    onSelect: (iso: string) => void;
    min?: string;
    max?: string;
    /** The month to open on when nothing is chosen yet, as YYYY-MM-DD. */
    defaultMonth?: string;
    /** Puts keyboard focus on the chosen (or today's) day when the calendar appears. */
    autoFocus?: boolean;
    className?: string;
};

/** A month grid in the portal's colours: maroon (gold on dark) for the chosen day, a gold dot for today. */
export function Calendar({ value, onSelect, min, max, defaultMonth, autoFocus, className }: CalendarProps) {
    const today = todayIso();
    const start = fromIso(value) ? value : fromIso(defaultMonth) ? defaultMonth! : clamp(today, min, max);
    const [focused, setFocused] = React.useState(start);
    const [view, setView] = React.useState<View>('days');
    const grid = React.useRef<HTMLDivElement>(null);
    const moveFocus = React.useRef(!!autoFocus);

    // Typing a date in the field moves the calendar with it.
    React.useEffect(() => {
        if (fromIso(value)) setFocused(value);
    }, [value]);

    React.useEffect(() => {
        if (!moveFocus.current || view !== 'days') return;
        const focusDay = () => grid.current?.querySelector<HTMLButtonElement>(`[data-day="${focused}"]`)?.focus();
        if (grid.current?.contains(document.activeElement)) return void focusDay();
        // On opening, wait a frame so a dialog around the field has handed focus over to the
        // popover first; focusing at once is undone by the dialog's focus trap.
        const frame = requestAnimationFrame(focusDay);
        return () => cancelAnimationFrame(frame);
    }, [focused, view]);

    const { y, m } = fromIso(focused)!;
    const first = toIso({ y, m, d: 1 });
    const lead = weekday(first);
    const days = Array.from({ length: Math.ceil((lead + daysInMonth(y, m)) / 7) * 7 }, (_, i) => addDays(first, i - lead));

    const canGoBack = !min || toIso({ y, m, d: 1 }) > min;
    const canGoOn = !max || toIso({ y, m, d: daysInMonth(y, m) }) < max;

    const go = (next: string) => setFocused(clamp(next, min, max));

    const onKeyDown = (e: React.KeyboardEvent) => {
        const moves: Record<string, () => string> = {
            ArrowLeft: () => addDays(focused, -1),
            ArrowRight: () => addDays(focused, 1),
            ArrowUp: () => addDays(focused, -7),
            ArrowDown: () => addDays(focused, 7),
            PageUp: () => addMonths(focused, e.shiftKey ? -12 : -1),
            PageDown: () => addMonths(focused, e.shiftKey ? 12 : 1),
            Home: () => addDays(focused, -weekday(focused)),
            End: () => addDays(focused, 6 - weekday(focused)),
        };
        if (moves[e.key]) {
            e.preventDefault();
            moveFocus.current = true;
            go(moves[e.key]());
        }
    };

    return (
        <div className={cn('w-[17.5rem] select-none', className)}>
            {view === 'days' && (
                <>
                    <div className="mb-2 flex items-center justify-between">
                        <button type="button" className={navButton} aria-label="Previous month" disabled={!canGoBack} onClick={() => go(addMonths(focused, -1))}>
                            <ChevronLeft className="size-4" />
                        </button>
                        <button type="button" className={captionButton} aria-label="Choose month and year" onClick={() => setView('months')}>
                            {MONTHS[m - 1]} {y}
                        </button>
                        <button type="button" className={navButton} aria-label="Next month" disabled={!canGoOn} onClick={() => go(addMonths(focused, 1))}>
                            <ChevronRight className="size-4" />
                        </button>
                    </div>
                    <div role="grid" aria-label={`${MONTHS[m - 1]} ${y}`} ref={grid} onKeyDown={onKeyDown}>
                        <div role="row" className="mb-1 grid grid-cols-7">
                            {WEEKDAYS.map((day) => (
                                <div key={day} role="columnheader" className="text-muted-foreground py-1 text-center text-xs font-medium">
                                    {day}
                                </div>
                            ))}
                        </div>
                        {Array.from({ length: days.length / 7 }, (_, row) => (
                            <div key={row} role="row" className="grid grid-cols-7 gap-y-0.5">
                                {days.slice(row * 7, row * 7 + 7).map((iso) => {
                                    const d = fromIso(iso)!;
                                    const outside = d.m !== m;
                                    const selected = iso === value;
                                    const isToday = iso === today;
                                    const disabled = !inRange(iso, min, max);
                                    return (
                                        <div key={iso} role="gridcell" aria-selected={selected} className="flex justify-center">
                                            <button
                                                type="button"
                                                data-day={iso}
                                                tabIndex={iso === focused ? 0 : -1}
                                                disabled={disabled}
                                                aria-current={isToday ? 'date' : undefined}
                                                aria-label={`${d.d} ${MONTHS[d.m - 1]} ${d.y}`}
                                                onClick={() => onSelect(iso)}
                                                onFocus={() => {
                                                    if (iso !== focused) setFocused(iso);
                                                }}
                                                className={cn(
                                                    cell,
                                                    'size-9',
                                                    selected
                                                        ? 'bg-primary text-primary-foreground hover:bg-primary font-semibold'
                                                        : 'hover:bg-accent hover:text-accent-foreground',
                                                    !selected && outside && 'text-muted-foreground/60',
                                                    !selected && isToday && 'text-primary font-semibold',
                                                    disabled && 'text-muted-foreground/40 line-through',
                                                )}
                                            >
                                                {d.d}
                                                {isToday && (
                                                    <span
                                                        aria-hidden
                                                        className={cn(
                                                            'absolute bottom-1 left-1/2 size-1 -translate-x-1/2 rounded-full',
                                                            selected ? 'bg-primary-foreground' : 'bg-gold-500',
                                                        )}
                                                    />
                                                )}
                                            </button>
                                        </div>
                                    );
                                })}
                            </div>
                        ))}
                    </div>
                </>
            )}

            {view === 'months' && (
                <MonthGrid
                    year={y}
                    selected={fromIso(value) ? value.slice(0, 7) : ''}
                    current={today.slice(0, 7)}
                    min={min?.slice(0, 7)}
                    max={max?.slice(0, 7)}
                    onYearClick={() => setView('years')}
                    onYear={(year) => go(toIso({ y: year, m, d: Math.min(fromIso(focused)!.d, daysInMonth(year, m)) }))}
                    onPick={(ym) => {
                        const [py, pm] = ym.split('-').map(Number);
                        go(toIso({ y: py, m: pm, d: Math.min(fromIso(focused)!.d, daysInMonth(py, pm)) }));
                        setView('days');
                    }}
                />
            )}

            {view === 'years' && (
                <YearGrid
                    year={y}
                    selected={fromIso(value)?.y}
                    current={Number(today.slice(0, 4))}
                    min={min ? Number(min.slice(0, 4)) : undefined}
                    max={max ? Number(max.slice(0, 4)) : undefined}
                    onPick={(year) => {
                        go(toIso({ y: year, m, d: Math.min(fromIso(focused)!.d, daysInMonth(year, m)) }));
                        setView('months');
                    }}
                />
            )}
        </div>
    );
}

function clamp(iso: string, min?: string, max?: string): string {
    if (min && iso < min) return min;
    if (max && iso > max) return max;
    return iso;
}

type MonthGridProps = {
    year: number;
    /** YYYY-MM */
    selected: string;
    current: string;
    min?: string;
    max?: string;
    onPick: (ym: string) => void;
    onYear: (year: number) => void;
    onYearClick?: () => void;
};

/** Twelve months of one year, with arrows to step the year. Also the whole of the month picker. */
export function MonthGrid({ year, selected, current, min, max, onPick, onYear, onYearClick }: MonthGridProps) {
    return (
        <div>
            <div className="mb-2 flex items-center justify-between">
                <button type="button" className={navButton} aria-label="Previous year" disabled={!!min && year <= Number(min.slice(0, 4))} onClick={() => onYear(year - 1)}>
                    <ChevronLeft className="size-4" />
                </button>
                {onYearClick ? (
                    <button type="button" className={captionButton} aria-label="Choose year" onClick={onYearClick}>
                        {year}
                    </button>
                ) : (
                    <span className="px-2 py-1 text-sm font-semibold">{year}</span>
                )}
                <button type="button" className={navButton} aria-label="Next year" disabled={!!max && year >= Number(max.slice(0, 4))} onClick={() => onYear(year + 1)}>
                    <ChevronRight className="size-4" />
                </button>
            </div>
            <div className="grid grid-cols-3 gap-1">
                {MONTHS.map((name, i) => {
                    const ym = `${year}-${String(i + 1).padStart(2, '0')}`;
                    const isSelected = ym === selected;
                    return (
                        <button
                            key={ym}
                            type="button"
                            disabled={(!!min && ym < min) || (!!max && ym > max)}
                            aria-pressed={isSelected}
                            aria-label={`${name} ${year}`}
                            onClick={() => onPick(ym)}
                            className={cn(
                                cell,
                                'h-10',
                                isSelected ? 'bg-primary text-primary-foreground font-semibold' : 'hover:bg-accent hover:text-accent-foreground',
                                !isSelected && ym === current && 'text-primary ring-gold-500 font-semibold ring-1 ring-inset',
                                'disabled:text-muted-foreground/40',
                            )}
                        >
                            {name.slice(0, 3)}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

function YearGrid({ year, selected, current, min, max, onPick }: { year: number; selected?: number; current: number; min?: number; max?: number; onPick: (y: number) => void }) {
    const [from, setFrom] = React.useState(year - (year % 12));
    const years = Array.from({ length: 12 }, (_, i) => from + i);
    return (
        <div>
            <div className="mb-2 flex items-center justify-between">
                <button type="button" className={navButton} aria-label="Earlier years" disabled={min !== undefined && from <= min} onClick={() => setFrom(from - 12)}>
                    <ChevronLeft className="size-4" />
                </button>
                <span className="px-2 py-1 text-sm font-semibold">
                    {from}–{from + 11}
                </span>
                <button type="button" className={navButton} aria-label="Later years" disabled={max !== undefined && from + 11 >= max} onClick={() => setFrom(from + 12)}>
                    <ChevronRight className="size-4" />
                </button>
            </div>
            <div className="grid grid-cols-3 gap-1">
                {years.map((y) => (
                    <button
                        key={y}
                        type="button"
                        disabled={(min !== undefined && y < min) || (max !== undefined && y > max)}
                        aria-pressed={y === selected}
                        onClick={() => onPick(y)}
                        className={cn(
                            cell,
                            'h-10',
                            y === selected ? 'bg-primary text-primary-foreground font-semibold' : 'hover:bg-accent hover:text-accent-foreground',
                            y !== selected && y === current && 'text-primary ring-gold-500 font-semibold ring-1 ring-inset',
                            y === year && y !== selected && 'bg-muted',
                            'disabled:text-muted-foreground/40',
                        )}
                    >
                        {y}
                    </button>
                ))}
            </div>
        </div>
    );
}
