/**
 * Plain calendar dates as the server sends and expects them: "YYYY-MM-DD", "YYYY-MM"
 * and "HH:mm". Kept as strings so no time zone can shift a date by a day.
 */

export const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

export type Ymd = { y: number; m: number; d: number };

const pad = (n: number) => String(n).padStart(2, '0');

export function daysInMonth(y: number, m: number): number {
    return new Date(y, m, 0).getDate();
}

export function toIso({ y, m, d }: Ymd): string {
    return `${String(y).padStart(4, '0')}-${pad(m)}-${pad(d)}`;
}

export function fromIso(iso: string | null | undefined): Ymd | null {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? '');
    if (!match) return null;
    const [y, m, d] = [Number(match[1]), Number(match[2]), Number(match[3])];
    return m >= 1 && m <= 12 && d >= 1 && d <= daysInMonth(y, m) ? { y, m, d } : null;
}

export function todayIso(): string {
    const now = new Date();
    return toIso({ y: now.getFullYear(), m: now.getMonth() + 1, d: now.getDate() });
}

/** Moves a date by days, or by months keeping the day where it can (31 Jan + 1 month is 28/29 Feb). */
export function addDays(iso: string, days: number): string {
    const p = fromIso(iso)!;
    const date = new Date(p.y, p.m - 1, p.d + days);
    return toIso({ y: date.getFullYear(), m: date.getMonth() + 1, d: date.getDate() });
}

export function addMonths(iso: string, months: number): string {
    const p = fromIso(iso)!;
    const index = p.y * 12 + (p.m - 1) + months;
    const y = Math.floor(index / 12);
    const m = (index % 12) + 1;
    return toIso({ y, m, d: Math.min(p.d, daysInMonth(y, m)) });
}

/** Monday is the first day of the week here, as on Sri Lankan calendars. */
export function weekday(iso: string): number {
    const p = fromIso(iso)!;
    return (new Date(p.y, p.m - 1, p.d).getDay() + 6) % 7;
}

export function formatDisplayDate(iso: string): string {
    const p = fromIso(iso);
    return p ? `${p.d} ${MONTHS[p.m - 1].slice(0, 3)} ${p.y}` : '';
}

export function formatDisplayMonth(ym: string): string {
    const match = /^(\d{4})-(\d{2})$/.exec(ym);
    return match ? `${MONTHS[Number(match[2]) - 1]} ${match[1]}` : '';
}

function monthFromName(name: string): number | null {
    const n = name.toLowerCase();
    if (n.length < 3) return null;
    const index = MONTHS.findIndex((month) => month.toLowerCase().startsWith(n.slice(0, 3)));
    return index < 0 ? null : index + 1;
}

function fullYear(text: string): number {
    const y = Number(text);
    return text.length <= 2 ? 2000 + y : y;
}

/**
 * Reads a date typed the way people here write one: 12/1/2027, 12-01-27, 12.1, 2027-01-12,
 * 12 Jan 2027, Jan 12 2027, 12 Jan, or "today". Day comes before month. A missing year is this year.
 */
export function parseTypedDate(text: string): string | null {
    const t = text.trim().toLowerCase().replace(/,/g, ' ').replace(/\s+/g, ' ');
    if (t === '') return null;
    if (t === 'today') return todayIso();
    if (t === 'yesterday') return addDays(todayIso(), -1);
    if (t === 'tomorrow') return addDays(todayIso(), 1);

    const thisYear = new Date().getFullYear();
    const valid = (y: number, m: number, d: number) => {
        const iso = toIso({ y, m, d });
        return fromIso(iso) ? iso : null;
    };

    let match = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/.exec(t);
    if (match) return valid(Number(match[1]), Number(match[2]), Number(match[3]));

    match = /^(\d{1,2})[-/. ](\d{1,2})(?:[-/. ](\d{2}|\d{4}))?$/.exec(t);
    if (match) return valid(match[3] ? fullYear(match[3]) : thisYear, Number(match[2]), Number(match[1]));

    match = /^(\d{1,2})(?:st|nd|rd|th)? ?([a-z]+)\.?(?: (\d{2}|\d{4}))?$/.exec(t);
    if (match) {
        const m = monthFromName(match[2]);
        return m ? valid(match[3] ? fullYear(match[3]) : thisYear, m, Number(match[1])) : null;
    }

    match = /^([a-z]+)\.? (\d{1,2})(?:st|nd|rd|th)?(?: (\d{2}|\d{4}))?$/.exec(t);
    if (match) {
        const m = monthFromName(match[1]);
        return m ? valid(match[3] ? fullYear(match[3]) : thisYear, m, Number(match[2])) : null;
    }

    return null;
}

/** Reads a time such as 18:30, 1830, 18.30, 6:30pm, 6.30 p.m., 6pm or 9 (09:00). */
export function parseTypedTime(text: string): string | null {
    const t = text.trim().toLowerCase().replace(/\./g, ':').replace(/\s+/g, '');
    if (t === '') return null;
    const match = /^(\d{1,2})(?::?(\d{2}))?(?::?(am|pm|a:m:|p:m:|a|p))?$/.exec(t);
    if (!match) return null;
    let h = Number(match[1]);
    const min = match[2] ? Number(match[2]) : 0;
    const meridiem = match[3]?.[0];
    if (meridiem) {
        if (h < 1 || h > 12) return null;
        h = (h % 12) + (meridiem === 'p' ? 12 : 0);
    }
    return h <= 23 && min <= 59 ? `${pad(h)}:${pad(min)}` : null;
}

export function inRange(iso: string, min?: string, max?: string): boolean {
    return (!min || iso >= min) && (!max || iso <= max);
}
