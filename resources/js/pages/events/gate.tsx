import { formatWhen } from '@/types/events';
import { Head, Link, router } from '@inertiajs/react';
import jsQR from 'jsqr';
import { Camera, CameraOff, CheckCircle2, LoaderCircle, Search, XCircle } from 'lucide-react';
import { type FormEventHandler, useCallback, useEffect, useRef, useState } from 'react';

interface GateTicket {
    id: string;
    number: string;
    type: string;
    place: number;
    of: number;
    holder: string;
    status: 'valid' | 'admitted' | 'cancelled';
    admitted_at: string | null;
    admitted_by?: string | null;
}

interface Props {
    event: { id: string; name: string; venue: string | null; starts_at: string };
    gate: { open: boolean; opens_at: string; closes_at: string };
    counts: { expected: number; admitted: number };
    recent: GateTicket[];
    search: string;
    matches: GateTicket[];
}

type Result = { ok: boolean; text: string } | null;

/**
 * A code is sent once while it stays in view. It counts as gone, and is sent
 * again if shown again, only after this long without the camera seeing it.
 */
const GONE_AFTER_MS = 1500;

function typeLabel(t: GateTicket) {
    return t.of > 1 ? `${t.type} · ${t.place} of ${t.of}` : t.type;
}

/**
 * Reads QR codes from the phone's back camera. The camera starts only when
 * asked, because phones allow it only after a tap, and it stops when the page closes.
 */
function Scanner({ onCode, paused }: { onCode: (text: string) => void; paused: boolean }) {
    const video = useRef<HTMLVideoElement>(null);
    const canvas = useRef<HTMLCanvasElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const last = useRef<{ text: string; seenAt: number }>({ text: '', seenAt: 0 });
    const pausedRef = useRef(paused);
    const [on, setOn] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    pausedRef.current = paused;

    const stop = useCallback(() => {
        stream.current?.getTracks().forEach((t) => t.stop());
        stream.current = null;
        setOn(false);
    }, []);

    useEffect(() => stop, [stop]);

    useEffect(() => {
        if (!on) return;
        let frame = 0;
        let lastRead = 0;

        const tick = (now: number) => {
            frame = requestAnimationFrame(tick);
            const v = video.current;
            const c = canvas.current;
            if (!v || !c || pausedRef.current || v.readyState < 2 || now - lastRead < 150) return;
            lastRead = now;

            const width = Math.min(v.videoWidth, 640);
            const height = Math.round((v.videoHeight / v.videoWidth) * width);
            c.width = width;
            c.height = height;
            const ctx = c.getContext('2d', { willReadFrequently: true });
            if (!ctx) return;
            ctx.drawImage(v, 0, 0, width, height);
            const found = jsQR(ctx.getImageData(0, 0, width, height).data, width, height, { inversionAttempts: 'dontInvert' });
            if (!found?.data) return;

            // A ticket held under the camera must not be sent again and turn its green answer red.
            const stillInView = found.data === last.current.text && Date.now() - last.current.seenAt < GONE_AFTER_MS;
            last.current = { text: found.data, seenAt: Date.now() };
            if (stillInView) return;
            onCode(found.data);
        };
        frame = requestAnimationFrame(tick);

        return () => cancelAnimationFrame(frame);
    }, [on, onCode]);

    const start = async () => {
        setProblem(null);
        try {
            stream.current = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            if (video.current) {
                video.current.srcObject = stream.current;
                await video.current.play();
            }
            setOn(true);
        } catch {
            setProblem('The camera could not be opened. Allow camera access for this site, or find tickets by number or name below.');
            stop();
        }
    };

    return (
        <div className="space-y-2">
            <div className="relative aspect-square w-full overflow-hidden rounded-xl bg-black">
                <video ref={video} playsInline muted className={on ? 'size-full object-cover' : 'hidden'} />
                <canvas ref={canvas} className="hidden" />
                {on ? (
                    <div className="pointer-events-none absolute inset-[15%] rounded-xl border-4 border-white/70" />
                ) : (
                    <button
                        type="button"
                        onClick={start}
                        className="flex size-full flex-col items-center justify-center gap-3 text-lg font-semibold text-white"
                    >
                        <Camera className="size-12" /> Start scanning
                    </button>
                )}
            </div>
            {on && (
                <button type="button" onClick={stop} className="flex items-center gap-2 text-sm text-stone-300">
                    <CameraOff className="size-4" /> Stop camera
                </button>
            )}
            {problem && <p className="text-sm text-amber-300">{problem}</p>}
        </div>
    );
}

export default function Gate({ event, gate, counts, recent, search, matches }: Props) {
    const [result, setResult] = useState<Result>(null);
    const [busy, setBusy] = useState(false);
    const [query, setQuery] = useState(search);

    const admit = useCallback(
        (data: { code: string } | { ticket_id: string }) => {
            setBusy(true);
            router.post(route('events.gate.admit', event.id), data, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const text = (page.props.flash as { success?: string } | undefined)?.success ?? 'Admitted.';
                    setResult({ ok: true, text });
                    navigator.vibrate?.(120);
                },
                onError: (errors) => {
                    const e = errors as Record<string, string>;
                    setResult({ ok: false, text: e.form ?? e.code ?? e.ticket_id ?? 'Not admitted.' });
                    navigator.vibrate?.([80, 60, 80, 60, 80]);
                },
                onFinish: () => setBusy(false),
            });
        },
        [event.id],
    );

    const onCode = useCallback((text: string) => admit({ code: text }), [admit]);

    const find: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(route('events.gate', event.id), query.trim() === '' ? {} : { q: query.trim() }, { preserveState: true, preserveScroll: true });
    };

    return (
        <div className="min-h-screen bg-stone-950 px-4 py-5 text-stone-100">
            <Head title={`Gate · ${event.name}`}>
                <meta name="robots" content="noindex" />
            </Head>
            <div className="mx-auto max-w-md space-y-5">
                <header className="flex items-start justify-between gap-3">
                    <div>
                        <h1 className="font-serif text-xl font-bold">{event.name}</h1>
                        <p className="text-sm text-stone-400">
                            {formatWhen(event.starts_at)}
                            {event.venue && ` · ${event.venue}`}
                        </p>
                    </div>
                    <div className="text-right" aria-label={`${counts.admitted} of ${counts.expected} people in`}>
                        <p className="text-2xl font-bold tabular-nums">
                            {counts.admitted}
                            <span className="text-base text-stone-400"> / {counts.expected}</span>
                        </p>
                        <p className="text-xs text-stone-400">in</p>
                    </div>
                </header>

                {!gate.open && (
                    <div role="status" className="rounded-lg border border-amber-500/40 bg-amber-950 px-4 py-3 text-sm text-amber-100">
                        The gate is open from {formatWhen(gate.opens_at)} until {formatWhen(gate.closes_at)}. Tickets cannot be admitted now.
                    </div>
                )}

                <div
                    role="status"
                    aria-live="assertive"
                    className={
                        result === null
                            ? 'rounded-xl border border-stone-700 px-4 py-4 text-center text-stone-400'
                            : result.ok
                              ? 'rounded-xl bg-green-600 px-4 py-5 text-center text-lg font-bold text-white'
                              : 'rounded-xl bg-red-700 px-4 py-5 text-center text-lg font-bold text-white'
                    }
                >
                    {busy ? (
                        <LoaderCircle className="mx-auto size-6 animate-spin" />
                    ) : result === null ? (
                        'Scan a ticket’s QR code.'
                    ) : (
                        <span className="flex items-center justify-center gap-2">
                            {result.ok ? <CheckCircle2 className="size-6 shrink-0" /> : <XCircle className="size-6 shrink-0" />}
                            {result.text}
                        </span>
                    )}
                </div>

                <Scanner onCode={onCode} paused={busy || !gate.open} />

                <section className="space-y-2">
                    <h2 className="text-sm font-semibold text-stone-300">No phone? Find the ticket</h2>
                    <form onSubmit={find} className="flex gap-2">
                        <label htmlFor="gate-search" className="sr-only">
                            Ticket number, name or phone
                        </label>
                        <input
                            id="gate-search"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="T-0042, name or phone"
                            className="h-11 flex-1 rounded-md border border-stone-700 bg-stone-900 px-3 text-base"
                        />
                        <button type="submit" className="flex h-11 items-center gap-1 rounded-md bg-stone-100 px-4 font-semibold text-stone-900">
                            <Search className="size-4" /> Find
                        </button>
                    </form>
                    {search !== '' && matches.length === 0 && <p className="text-sm text-stone-400">No tickets match “{search}”.</p>}
                    <ul className="divide-y divide-stone-800">
                        {matches.map((t) => (
                            <li key={t.id} className="flex items-center justify-between gap-3 py-2">
                                <div className="min-w-0">
                                    <p className="font-mono font-bold">{t.number}</p>
                                    <p className="truncate text-sm">{t.holder}</p>
                                    <p className="text-xs text-stone-400">
                                        {typeLabel(t)}
                                        {t.status === 'admitted' && ` · in at ${formatWhen(t.admitted_at)}`}
                                        {t.status === 'cancelled' && ' · cancelled'}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    disabled={t.status !== 'valid' || busy || !gate.open}
                                    onClick={() => admit({ ticket_id: t.id })}
                                    className="h-10 shrink-0 rounded-md bg-green-600 px-4 font-semibold text-white disabled:bg-stone-700 disabled:text-stone-400"
                                >
                                    Admit
                                </button>
                            </li>
                        ))}
                    </ul>
                </section>

                {recent.length > 0 && (
                    <section className="space-y-2">
                        <h2 className="text-sm font-semibold text-stone-300">Last in</h2>
                        <ul className="divide-y divide-stone-800 text-sm">
                            {recent.map((t) => (
                                <li key={t.id} className="flex justify-between gap-3 py-1.5">
                                    <span className="min-w-0 truncate">
                                        <span className="font-mono font-semibold">{t.number}</span> {t.holder}
                                    </span>
                                    <span className="shrink-0 text-stone-400">
                                        {t.admitted_at?.slice(11)} · {t.admitted_by}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <p className="text-center text-xs text-stone-500">
                    <Link href="/" className="underline">
                        Leave the gate
                    </Link>
                </p>
            </div>
        </div>
    );
}
