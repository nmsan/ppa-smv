import { CalendarDays, ChevronDown, Clock } from 'lucide-react';
import * as React from 'react';

import { Calendar, MonthGrid } from '@/components/ui/calendar';
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { formatDisplayDate, formatDisplayMonth, inRange, parseTypedDate, parseTypedTime, todayIso } from '@/lib/dates';
import { cn } from '@/lib/utils';

/*
 * Date, month and time fields drawn in the portal's theme instead of the browser's own
 * pickers, which look different in every browser and ignore dark mode. Values stay the
 * strings the native inputs gave (YYYY-MM-DD, YYYY-MM, HH:mm, YYYY-MM-DDTHH:mm), so forms
 * and the server see no difference. The date and time fields still take typing, because
 * the treasurer enters dates faster than they click them.
 */

const shell =
    'border-input bg-background ring-offset-background focus-within:ring-ring flex h-10 w-full items-center rounded-md border text-base focus-within:ring-2 focus-within:ring-offset-2 md:text-sm';

const fieldInput = 'placeholder:text-muted-foreground h-full w-full min-w-0 flex-1 bg-transparent pl-3 outline-hidden disabled:cursor-not-allowed';

const iconButton =
    'text-muted-foreground hover:text-foreground hover:bg-accent focus-visible:ring-ring mr-1 inline-flex size-8 shrink-0 items-center justify-center rounded-md transition-colors focus-visible:ring-2 focus-visible:outline-hidden disabled:pointer-events-none';

const footerButton =
    'text-primary hover:bg-accent focus-visible:ring-ring rounded-md px-2 py-1 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-hidden disabled:pointer-events-none disabled:opacity-40';

type FieldProps = {
    id?: string;
    name?: string;
    disabled?: boolean;
    placeholder?: string;
    className?: string;
    'aria-label'?: string;
    'aria-invalid'?: boolean;
};

/**
 * Shared behaviour of a typed field with a popover: what is typed stays as a draft until
 * the field loses focus or Enter is pressed, then it is read; a draft that can't be read
 * stays in the field, marked, rather than being thrown away.
 */
function useDraft(value: string, display: (v: string) => string, parse: (text: string) => string | null, accept: (v: string) => boolean, onChange: (v: string) => void) {
    const [draft, setDraft] = React.useState<string | null>(null);
    const parsed = draft === null ? null : parse(draft);
    const usable = parsed !== null && accept(parsed) ? parsed : null;
    const invalid = draft !== null && draft.trim() !== '' && usable === null;

    // A value set from outside (a reset form, the picker) replaces whatever was being typed.
    React.useEffect(() => setDraft(null), [value]);

    const commit = (): boolean => {
        if (draft === null) return false;
        if (draft.trim() === '') {
            setDraft(null);
            if (value !== '') onChange('');
            return true;
        }
        if (usable === null) return false;
        setDraft(null);
        if (usable !== value) onChange(usable);
        return true;
    };

    return { text: draft ?? display(value), setDraft, usable, invalid, commit, editing: draft !== null };
}

type DatePickerProps = FieldProps & {
    /** YYYY-MM-DD, or an empty string for no date. */
    value: string;
    onChange: (iso: string) => void;
    min?: string;
    max?: string;
    /** Shows a Clear button under the calendar. Off for dates a form always needs. */
    clearable?: boolean;
};

export function DatePicker({ id, name, value, onChange, min, max, disabled, placeholder = 'dd/mm/yyyy', clearable = true, className, ...rest }: DatePickerProps) {
    const [open, setOpen] = React.useState(false);
    const [focusCalendar, setFocusCalendar] = React.useState(false);
    const anchor = React.useRef<HTMLDivElement>(null);
    const input = React.useRef<HTMLInputElement>(null);
    const draft = useDraft(value, formatDisplayDate, parseTypedDate, (iso) => inRange(iso, min, max), onChange);
    const today = todayIso();

    const pick = (iso: string) => {
        onChange(iso);
        draft.setDraft(null);
        setOpen(false);
        input.current?.focus();
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <div ref={anchor} className={cn(shell, (draft.invalid || rest['aria-invalid']) && 'border-destructive', disabled && 'opacity-50', className)}>
                    <input
                        ref={input}
                        id={id}
                        name={name}
                        type="text"
                        inputMode="text"
                        autoComplete="off"
                        aria-label={rest['aria-label']}
                        aria-invalid={draft.invalid || rest['aria-invalid'] || undefined}
                        title={draft.invalid ? 'Type a date such as 12/01/2027 or 12 Jan 2027' : undefined}
                        placeholder={placeholder}
                        disabled={disabled}
                        value={draft.text}
                        className={fieldInput}
                        onClick={() => {
                            setFocusCalendar(false);
                            setOpen(true);
                        }}
                        onChange={(e) => draft.setDraft(e.target.value)}
                        onBlur={() => draft.commit()}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && draft.editing) {
                                // Read the typed date before the form submits with the old one.
                                e.preventDefault();
                                if (draft.commit()) setOpen(false);
                            } else if (e.key === 'ArrowDown' && (e.altKey || open)) {
                                e.preventDefault();
                                setFocusCalendar(true);
                                if (open) anchor.current?.ownerDocument.querySelector<HTMLButtonElement>('[data-day][tabindex="0"]')?.focus();
                                else setOpen(true);
                            } else if (e.key === 'Escape' && open) {
                                e.preventDefault();
                                setOpen(false);
                            }
                        }}
                    />
                    <PopoverTrigger asChild>
                        <button type="button" className={iconButton} disabled={disabled} aria-label="Choose a date" onClick={() => setFocusCalendar(true)}>
                            <CalendarDays className="size-4" />
                        </button>
                    </PopoverTrigger>
                </div>
            </PopoverAnchor>
            <PopoverContent
                className="w-auto p-3"
                onOpenAutoFocus={(e) => e.preventDefault()}
                onCloseAutoFocus={(e) => e.preventDefault()}
                onEscapeKeyDown={() => input.current?.focus()}
                onInteractOutside={(e) => {
                    if (anchor.current?.contains(e.target as Node)) e.preventDefault();
                }}
            >
                <Calendar value={draft.usable ?? value} onSelect={pick} min={min} max={max} autoFocus={focusCalendar} />
                <div className="mt-2 flex items-center justify-between border-t pt-2">
                    <button type="button" className={footerButton} disabled={!inRange(today, min, max)} onClick={() => pick(today)}>
                        Today
                    </button>
                    {clearable && value !== '' && (
                        <button type="button" className={cn(footerButton, 'text-muted-foreground')} onClick={() => pick('')}>
                            Clear
                        </button>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}

type MonthPickerProps = Omit<FieldProps, 'placeholder'> & {
    /** YYYY-MM */
    value: string;
    onChange: (ym: string) => void;
    min?: string;
    max?: string;
};

export function MonthPicker({ id, value, onChange, min, max, disabled, className, ...rest }: MonthPickerProps) {
    const [open, setOpen] = React.useState(false);
    const [year, setYear] = React.useState(() => Number((value || todayIso()).slice(0, 4)));
    const content = React.useRef<HTMLDivElement>(null);

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                if (next) setYear(Number((value || todayIso()).slice(0, 4)));
                setOpen(next);
            }}
        >
            <PopoverTrigger asChild>
                <button
                    id={id}
                    type="button"
                    disabled={disabled}
                    aria-label={rest['aria-label'] ? `${rest['aria-label']}: ${formatDisplayMonth(value)}` : undefined}
                    className={cn(
                        'border-input bg-background ring-offset-background focus-visible:ring-ring hover:bg-accent/60 inline-flex h-10 items-center justify-between gap-2 rounded-md border px-3 text-sm whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
                        className,
                    )}
                >
                    <CalendarDays className="text-muted-foreground size-4" />
                    <span className="font-medium">{formatDisplayMonth(value) || 'Choose a month'}</span>
                    <ChevronDown className="text-muted-foreground size-4" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                ref={content}
                className="w-64"
                onOpenAutoFocus={(e) => {
                    e.preventDefault();
                    requestAnimationFrame(() =>
                        (content.current?.querySelector<HTMLButtonElement>('[aria-pressed="true"]') ?? content.current?.querySelector<HTMLButtonElement>('button:not(:disabled)'))?.focus(),
                    );
                }}
            >
                <MonthGrid
                    year={year}
                    selected={value}
                    current={todayIso().slice(0, 7)}
                    min={min}
                    max={max}
                    onYear={setYear}
                    onPick={(ym) => {
                        setOpen(false);
                        if (ym !== value) onChange(ym);
                    }}
                />
            </PopoverContent>
        </Popover>
    );
}

type TimePickerProps = FieldProps & {
    /** HH:mm (24-hour), or an empty string. */
    value: string;
    onChange: (time: string) => void;
    /** Minutes between the choices in the list; any minute can still be typed. */
    step?: number;
};

const HOURS = Array.from({ length: 24 }, (_, h) => String(h).padStart(2, '0'));
const MINUTES_5 = Array.from({ length: 12 }, (_, i) => String(i * 5).padStart(2, '0'));

export function TimePicker({ id, name, value, onChange, step = 5, disabled, placeholder = 'hh:mm', className, ...rest }: TimePickerProps) {
    const [open, setOpen] = React.useState(false);
    const anchor = React.useRef<HTMLDivElement>(null);
    const input = React.useRef<HTMLInputElement>(null);
    const draft = useDraft(value, (v) => v, parseTypedTime, () => true, onChange);
    const shown = draft.usable ?? value;
    const [hour, minute] = shown ? shown.split(':') : ['', ''];
    const minutes = Array.from({ length: Math.ceil(60 / step) }, (_, i) => String(i * step).padStart(2, '0'));

    const nudge = (by: number) => {
        const base = shown || '09:00';
        const [h, m] = base.split(':').map(Number);
        const total = (((h * 60 + m + by) % 1440) + 1440) % 1440;
        onChange(`${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`);
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <div ref={anchor} className={cn(shell, (draft.invalid || rest['aria-invalid']) && 'border-destructive', disabled && 'opacity-50', className)}>
                    <input
                        ref={input}
                        id={id}
                        name={name}
                        type="text"
                        autoComplete="off"
                        aria-label={rest['aria-label']}
                        aria-invalid={draft.invalid || rest['aria-invalid'] || undefined}
                        title={draft.invalid ? 'Type a time such as 18:30 or 6.30pm' : undefined}
                        placeholder={placeholder}
                        disabled={disabled}
                        value={draft.text}
                        className={cn(fieldInput, 'tabular-nums')}
                        onClick={() => setOpen(true)}
                        onChange={(e) => draft.setDraft(e.target.value)}
                        onBlur={() => draft.commit()}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && draft.editing) {
                                e.preventDefault();
                                if (draft.commit()) setOpen(false);
                            } else if ((e.key === 'ArrowUp' || e.key === 'ArrowDown') && !e.altKey && !draft.editing) {
                                e.preventDefault();
                                nudge(e.key === 'ArrowUp' ? step : -step);
                            } else if (e.key === 'ArrowDown' && e.altKey) {
                                e.preventDefault();
                                setOpen(true);
                            } else if (e.key === 'Escape' && open) {
                                e.preventDefault();
                                setOpen(false);
                            }
                        }}
                    />
                    <PopoverTrigger asChild>
                        <button type="button" className={iconButton} disabled={disabled} aria-label="Choose a time">
                            <Clock className="size-4" />
                        </button>
                    </PopoverTrigger>
                </div>
            </PopoverAnchor>
            <PopoverContent
                className="w-auto p-2"
                onOpenAutoFocus={(e) => e.preventDefault()}
                onCloseAutoFocus={(e) => e.preventDefault()}
                onEscapeKeyDown={() => input.current?.focus()}
                onInteractOutside={(e) => {
                    if (anchor.current?.contains(e.target as Node)) e.preventDefault();
                }}
            >
                <div className="flex gap-1">
                    <TimeColumn label="Hour" items={HOURS} selected={hour} onPick={(h) => onChange(`${h}:${minute || '00'}`)} />
                    <div className="bg-border w-px" />
                    <TimeColumn
                        label="Minute"
                        items={minutes}
                        selected={minute}
                        onPick={(m) => {
                            onChange(`${hour || '09'}:${m}`);
                            setOpen(false);
                            input.current?.focus();
                        }}
                    />
                </div>
            </PopoverContent>
        </Popover>
    );
}

function TimeColumn({
    label,
    items,
    selected,
    onPick,
    listClassName,
}: {
    label: string;
    items: string[];
    selected: string;
    onPick: (v: string) => void;
    listClassName?: string;
}) {
    const list = React.useRef<HTMLDivElement>(null);

    // Open with the chosen hour and minute in the middle of their lists.
    React.useLayoutEffect(() => {
        const el = list.current?.querySelector<HTMLElement>('[aria-pressed="true"]');
        if (list.current && el) list.current.scrollTop = el.offsetTop - list.current.clientHeight / 2 + el.clientHeight / 2;
    }, [selected]);

    return (
        <div className="flex w-14 flex-col">
            <div className="text-muted-foreground pb-1 text-center text-xs font-medium">{label}</div>
            <div ref={list} role="group" aria-label={label} className={cn('relative flex max-h-56 flex-col gap-0.5 overflow-y-auto overscroll-contain pr-0.5 [scrollbar-width:thin]', listClassName)}>
                {items.map((item) => (
                    <button
                        key={item}
                        type="button"
                        aria-pressed={item === selected}
                        onClick={() => onPick(item)}
                        className={cn(
                            'focus-visible:ring-ring shrink-0 rounded-md py-1.5 text-sm tabular-nums transition-colors focus-visible:ring-2 focus-visible:outline-hidden',
                            item === selected ? 'bg-primary text-primary-foreground font-semibold' : 'hover:bg-accent hover:text-accent-foreground',
                        )}
                    >
                        {item}
                    </button>
                ))}
            </div>
        </div>
    );
}

type DateTimePickerProps = Omit<FieldProps, 'placeholder'> & {
    /** YYYY-MM-DDTHH:mm, as a datetime-local input gives, or an empty string. */
    value: string;
    onChange: (value: string) => void;
    min?: string;
    max?: string;
};

/** One field for a date and a time: the calendar and the hour and minute lists open together. */
export function DateTimePicker({ id, value, onChange, min, max, disabled, className }: DateTimePickerProps) {
    const [open, setOpen] = React.useState(false);
    const [focusCalendar, setFocusCalendar] = React.useState(false);
    const anchor = React.useRef<HTMLDivElement>(null);
    const dateInput = React.useRef<HTMLInputElement>(null);
    const date = value.slice(0, 10);
    const time = value.slice(11, 16);
    // A time chosen before the date waits here until there is a date to go with it.
    const [pendingTime, setPendingTime] = React.useState('');
    const minDate = min?.slice(0, 10);
    const maxDate = max?.slice(0, 10);

    const setDate = (d: string) => onChange(d === '' ? '' : `${d}T${time || pendingTime || '00:00'}`);
    const setTime = (t: string) => {
        if (date) onChange(`${date}T${t || '00:00'}`);
        else setPendingTime(t);
    };

    const dateDraft = useDraft(date, formatDisplayDate, parseTypedDate, (iso) => inRange(iso, minDate, maxDate), setDate);
    const timeDraft = useDraft(time || pendingTime, (v) => v, parseTypedTime, () => true, setTime);
    const shownTime = timeDraft.usable ?? (time || pendingTime);
    const [hour, minute] = shownTime ? shownTime.split(':') : ['', ''];
    const invalid = dateDraft.invalid || timeDraft.invalid;
    const today = todayIso();

    const keys = (draft: ReturnType<typeof useDraft>) => (e: React.KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Enter' && draft.editing) {
            e.preventDefault();
            if (draft.commit()) setOpen(false);
        } else if (e.key === 'ArrowDown' && e.altKey) {
            e.preventDefault();
            setFocusCalendar(true);
            setOpen(true);
        } else if (e.key === 'Escape' && open) {
            e.preventDefault();
            setOpen(false);
        }
    };

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverAnchor asChild>
                <div ref={anchor} className={cn(shell, invalid && 'border-destructive', disabled && 'opacity-50', className)}>
                    <input
                        ref={dateInput}
                        id={id}
                        type="text"
                        autoComplete="off"
                        aria-label="Date"
                        aria-invalid={dateDraft.invalid || undefined}
                        title={dateDraft.invalid ? 'Type a date such as 12/01/2027 or 12 Jan 2027' : undefined}
                        placeholder="dd/mm/yyyy"
                        disabled={disabled}
                        value={dateDraft.text}
                        className={fieldInput}
                        onClick={() => {
                            setFocusCalendar(false);
                            setOpen(true);
                        }}
                        onChange={(e) => dateDraft.setDraft(e.target.value)}
                        onBlur={() => dateDraft.commit()}
                        onKeyDown={keys(dateDraft)}
                    />
                    <span aria-hidden className="bg-border h-5 w-px shrink-0" />
                    <input
                        id={id ? `${id}-time` : undefined}
                        type="text"
                        autoComplete="off"
                        aria-label="Time"
                        aria-invalid={timeDraft.invalid || undefined}
                        title={timeDraft.invalid ? 'Type a time such as 18:30 or 6.30pm' : undefined}
                        placeholder="hh:mm"
                        disabled={disabled}
                        value={timeDraft.text}
                        className={cn(fieldInput, 'w-[4.25rem] flex-none pl-2.5 tabular-nums')}
                        onClick={() => {
                            setFocusCalendar(false);
                            setOpen(true);
                        }}
                        onChange={(e) => timeDraft.setDraft(e.target.value)}
                        onBlur={() => timeDraft.commit()}
                        onKeyDown={keys(timeDraft)}
                    />
                    <PopoverTrigger asChild>
                        <button type="button" className={iconButton} disabled={disabled} aria-label="Choose a date and time" onClick={() => setFocusCalendar(true)}>
                            <CalendarDays className="size-4" />
                        </button>
                    </PopoverTrigger>
                </div>
            </PopoverAnchor>
            <PopoverContent
                className="w-auto p-3"
                onOpenAutoFocus={(e) => e.preventDefault()}
                onCloseAutoFocus={(e) => e.preventDefault()}
                onEscapeKeyDown={() => dateInput.current?.focus()}
                onInteractOutside={(e) => {
                    if (anchor.current?.contains(e.target as Node)) e.preventDefault();
                }}
            >
                <div className="flex flex-col gap-3 sm:flex-row">
                    <Calendar value={dateDraft.usable ?? date} onSelect={setDate} min={minDate} max={maxDate} autoFocus={focusCalendar} />
                    <div className="bg-border hidden w-px sm:block" />
                    <div className="flex justify-center gap-1">
                        <TimeColumn label="Hour" items={HOURS} selected={hour} listClassName="sm:max-h-64" onPick={(h) => setTime(`${h}:${minute || '00'}`)} />
                        <TimeColumn label="Minute" items={MINUTES_5} selected={minute} listClassName="sm:max-h-64" onPick={(m) => setTime(`${hour || '09'}:${m}`)} />
                    </div>
                </div>
                <div className="mt-2 flex items-center justify-between border-t pt-2">
                    <button type="button" className={footerButton} disabled={!inRange(today, minDate, maxDate)} onClick={() => setDate(today)}>
                        Today
                    </button>
                    <div className="flex gap-1">
                        {value !== '' && (
                            <button type="button" className={cn(footerButton, 'text-muted-foreground')} onClick={() => setDate('')}>
                                Clear
                            </button>
                        )}
                        <button
                            type="button"
                            className={footerButton}
                            onClick={() => {
                                setOpen(false);
                                dateInput.current?.focus();
                            }}
                        >
                            Done
                        </button>
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    );
}
