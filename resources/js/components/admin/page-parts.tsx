import HeadingSmall from '@/components/heading-small';
import { lkr } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { CheckCircle2, Circle, CircleAlert, Info, type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

/** The card every admin table and form sits in. */
export const panel = 'admin-panel rounded-xl border';

/** Title and description on the left, the page's own actions on the right (below it on a phone). */
export function PageHeader({ title, description, children }: { title: string; description?: string; children?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4">
            <HeadingSmall title={title} description={description} />
            {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
        </div>
    );
}

const valueTones = {
    default: '',
    good: 'text-emerald-700 dark:text-emerald-400',
    bad: 'text-red-700 dark:text-red-400',
};

/**
 * A headline figure. Sized so seven-figure rupee amounts still fit two across on a phone.
 * `fill` (0 to 1) draws a progress bar under the figure; `href` makes the whole tile a link.
 */
export function Tile({
    label,
    value,
    detail,
    fill,
    href,
    tone = 'default',
    valueTone = 'default',
}: {
    label: string;
    value: ReactNode;
    detail?: ReactNode;
    fill?: number;
    href?: string;
    tone?: 'default' | 'attention';
    valueTone?: keyof typeof valueTones;
}) {
    const body = (
        <>
            <p className="text-muted-foreground text-sm">{label}</p>
            <p className={cn('mt-1 text-lg font-semibold whitespace-nowrap tabular-nums sm:text-2xl', valueTones[valueTone])}>{value}</p>
            {fill !== undefined && (
                <div className="bg-muted mt-2 h-1.5 overflow-hidden rounded-full" aria-hidden>
                    <div className="bg-primary h-full rounded-full" style={{ width: `${Math.min(100, Math.max(0, Math.round(fill * 100)))}%` }} />
                </div>
            )}
            {detail && <div className="text-muted-foreground mt-1 text-xs">{detail}</div>}
        </>
    );
    const className = cn(panel, 'block min-w-0 p-5', tone === 'attention' && 'border-amber-500/50 bg-amber-50 dark:bg-amber-950/30');

    return href ? (
        <Link href={href} className={cn(className, 'hover:border-primary/40 transition-colors')}>
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}

/** A headline amount. Whole rupees; the exact figure is in the table below it. */
export function MoneyTile({ label, cents, detail, tone }: { label: string; cents: number; detail?: ReactNode; tone?: 'default' | 'attention' }) {
    return <Tile label={label} value={lkr(cents)} detail={detail} tone={tone} />;
}

/** Two to four headline tiles: two across on a phone, all in one row on a wide screen. */
export function Tiles({ children, count = 4 }: { children: ReactNode; count?: 2 | 3 | 4 }) {
    return <div className={cn('grid grid-cols-2 gap-4', count === 3 && 'lg:grid-cols-3', count === 4 && 'xl:grid-cols-4')}>{children}</div>;
}

const noticeTones = {
    attention: {
        box: 'border-amber-300/80 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-950/30',
        icon: 'text-amber-600 dark:text-amber-400',
        Icon: CircleAlert,
    },
    info: { box: 'bg-muted/40', icon: 'text-muted-foreground', Icon: Info },
    danger: {
        box: 'border-red-300/80 bg-red-50 text-red-950 dark:border-red-500/40 dark:bg-red-950/30 dark:text-red-100',
        icon: 'text-red-600 dark:text-red-400',
        Icon: CircleAlert,
    },
    done: {
        box: 'border-emerald-300/80 bg-emerald-50 dark:border-emerald-500/40 dark:bg-emerald-950/30',
        icon: 'text-emerald-600 dark:text-emerald-400',
        Icon: CheckCircle2,
    },
};

/** Something the reader should know or do on this page, with what to do about it on the right. */
export function Notice({
    tone = 'attention',
    icon,
    actions,
    children,
    className,
}: {
    tone?: keyof typeof noticeTones;
    icon?: LucideIcon;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    const t = noticeTones[tone];
    const Icon = icon ?? t.Icon;

    return (
        <div className={cn('flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border px-4 py-3 text-sm', t.box, className)}>
            <Icon className={cn('size-4 shrink-0', t.icon)} aria-hidden />
            <div className="min-w-0 flex-1 basis-60">{children}</div>
            {actions && <div className="flex shrink-0 flex-wrap gap-2">{actions}</div>}
        </div>
    );
}

/** The steps before a month or a year can be closed, with how many are done. */
export function CheckList({ checks }: { checks: { label: string; done: boolean }[] }) {
    const done = checks.filter((c) => c.done).length;

    return (
        <div className="space-y-2">
            <p className="text-muted-foreground text-xs">
                {done === checks.length ? 'Every check is done' : `${done} of ${checks.length} checks done`}
            </p>
            <ul className="space-y-1.5 text-sm">
                {checks.map((c) => (
                    <li key={c.label} className="flex items-start gap-2">
                        {c.done ? (
                            <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-label="Done" />
                        ) : (
                            <Circle className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-label="Not yet" />
                        )}
                        <span className={c.done ? 'text-muted-foreground' : undefined}>{c.label}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

const statusTones = {
    done: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
    waiting: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    neutral: 'bg-muted text-muted-foreground',
    stopped: 'bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200',
};

/** A short state beside a row or a title: signed off, waiting, closed, reversed. */
export function Status({ tone, children }: { tone: keyof typeof statusTones; children: ReactNode }) {
    return (
        <span className={cn('inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap', statusTones[tone])}>
            {children}
        </span>
    );
}

/** What a list says when it has nothing in it yet. */
export function Empty({ children }: { children: ReactNode }) {
    return <p className="text-muted-foreground rounded-xl border border-dashed px-4 py-8 text-center text-sm">{children}</p>;
}
