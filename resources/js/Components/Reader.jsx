import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import axios from 'axios';
import toast from 'react-hot-toast';
import { ArrowRight, Bookmark, BookmarkCheck, ChevronLeft, ChevronRight, Columns2, Headphones, List, LoaderCircle, Maximize, Minimize, Pause, Play, RectangleVertical, RotateCcw, ScrollText, Trash2, X, ZoomIn, ZoomOut } from 'lucide-react';
import { Sheet } from '@/Components/ui';
import Cover from '@/Components/Cover';
import { drawPage, openPdf } from '@/lib/pdf';
import usePageAudio, { SPEEDS } from '@/lib/usePageAudio';
import useReadingSync from '@/lib/useReadingSync';
import { cx } from '@/lib/util';

const MODES = [
    { id: 'page', label: 'One page', icon: RectangleVertical },
    { id: 'spread', label: 'Two pages', icon: Columns2, wide: true },
    { id: 'scroll', label: 'Scroll', icon: ScrollText },
];
const MAX_ZOOM = 5;
const clamp = (n, lo, hi) => Math.min(hi, Math.max(lo, n));

const remembered = () => {
    try { return localStorage.getItem('reader-mode') || 'page'; } catch { return 'page'; }
};

function PageCanvas({ doc, number, width, height }) {
    const canvas = useRef(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!width) return;
        setFailed(false);
        const job = drawPage(doc, number, canvas.current, width);
        job.done.catch(() => setFailed(true));
        return job.cancel;
    }, [doc, number, width]);

    return (
        <div className="relative shrink-0" style={{ width, height }}>
            <canvas ref={canvas} role="img" aria-label={`Page ${number}`} className="block h-full w-full" />
            {failed && <p className="absolute inset-0 flex items-center justify-center p-4 text-center text-white/80">Page {number} could not be drawn.</p>}
        </div>
    );
}

/** One or two pages fitted to the screen, with pinch, double-tap, swipe and edge taps. */
function PagedView({ doc, page, total, spread, zoom, setZoom, turn, onTap, box, getSize }) {
    const scroller = useRef(null);
    const inner = useRef(null);
    const touch = useRef(null);
    const lastTap = useRef(null);
    const tapTimer = useRef(null);
    const anchor = useRef(null);
    const tapRef = useRef(null);
    const [sizes, setSizes] = useState(null);

    // Cover alone, then 2-3, 4-5 … like a printed magazine.
    const first = !spread || page === 1 ? page : page - (page % 2);
    const pair = spread && first > 1 && first < total;
    const key = `${first}-${pair}`;

    useEffect(() => {
        let live = true;
        Promise.all([getSize(first), pair ? getSize(first + 1) : null]).then((s) => live && setSizes({ key, list: s.filter(Boolean) }));
        return () => { live = false; };
    }, [key, getSize]);

    let pages = [];
    if (sizes && box.w) {
        // Pages in a spread share one height; an already-landscape scan stands alone.
        const start = Number(sizes.key.split('-')[0]);
        const ratios = sizes.list.map((s) => s.w / s.h);
        const h = Math.min(box.h, box.w / ratios.reduce((a, b) => a + b, 0)) * zoom;
        pages = ratios.map((r, i) => ({ number: start + i, width: Math.floor(h * r), height: Math.floor(h) }));
    }

    useLayoutEffect(() => { if (scroller.current) { scroller.current.scrollTop = 0; } }, [first]);

    // Keep the pinched or tapped point under the finger once the new size is laid out.
    useLayoutEffect(() => {
        const a = anchor.current;
        if (!a) return;
        anchor.current = null;
        const el = scroller.current;
        const r = inner.current.getBoundingClientRect();
        const s = el.getBoundingClientRect();
        el.scrollLeft += r.left + a.fx * r.width - s.left - a.x;
        el.scrollTop += r.top + a.fy * r.height - s.top - a.y;
    }, [zoom]);

    const zoomAt = useCallback((next, clientX, clientY) => {
        const r = inner.current.getBoundingClientRect();
        const s = scroller.current.getBoundingClientRect();
        anchor.current = { fx: (clientX - r.left) / r.width, fy: (clientY - r.top) / r.height, x: clientX - s.left, y: clientY - s.top };
        setZoom(clamp(next, 1, MAX_ZOOM));
    }, [setZoom]);

    useEffect(() => {
        const el = scroller.current;
        const dist = (t) => Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY);

        const start = (e) => {
            if (e.touches.length === 2) {
                const r = inner.current.getBoundingClientRect();
                const cx0 = (e.touches[0].clientX + e.touches[1].clientX) / 2;
                const cy0 = (e.touches[0].clientY + e.touches[1].clientY) / 2;
                touch.current = { pinch: dist(e.touches), x: cx0, y: cy0, k: 1 };
                inner.current.style.transformOrigin = `${cx0 - r.left}px ${cy0 - r.top}px`;
            } else if (e.touches.length === 1 && !touch.current?.pinch) {
                touch.current = { x: e.touches[0].clientX, y: e.touches[0].clientY, t: Date.now() };
            }
        };
        const move = (e) => {
            const t = touch.current;
            if (!t?.pinch || e.touches.length !== 2) return;
            e.preventDefault();
            t.k = clamp(dist(e.touches) / t.pinch, 1 / zoom, MAX_ZOOM / zoom);
            inner.current.style.transform = `scale(${t.k})`;
        };
        const end = (e) => {
            const t = touch.current;
            if (!t) return;
            if (t.pinch) {
                if (e.touches.length < 2) {
                    inner.current.style.transform = '';
                    zoomAt(zoom * t.k, t.x, t.y);
                    touch.current = null;
                }
                return;
            }
            touch.current = null;
            if (e.type === 'touchcancel') return;
            const c = e.changedTouches[0];
            const dx = c.clientX - t.x;
            const dy = c.clientY - t.y;
            const quick = Date.now() - t.t < 600;
            if (quick && Math.hypot(dx, dy) < 12) {
                // Handled here, not in click: browsers drop the click that follows a fast swipe.
                e.preventDefault();
                tapRef.current(c.clientX, c.clientY);
                return;
            }
            if (zoom === 1 && quick && Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.4) turn(dx < 0 ? 1 : -1);
        };
        el.addEventListener('touchstart', start, { passive: true });
        el.addEventListener('touchmove', move, { passive: false });
        el.addEventListener('touchend', end);
        el.addEventListener('touchcancel', end);
        return () => {
            el.removeEventListener('touchstart', start);
            el.removeEventListener('touchmove', move);
            el.removeEventListener('touchend', end);
            el.removeEventListener('touchcancel', end);
        };
    }, [zoom, turn, zoomAt]);

    useEffect(() => () => clearTimeout(tapTimer.current), []);

    const tap = (x, y) => {
        const prev = lastTap.current;
        const now = Date.now();
        if (prev && now - prev.t < 280 && Math.hypot(prev.x - x, prev.y - y) < 40) {
            clearTimeout(tapTimer.current);
            lastTap.current = null;
            zoomAt(zoom > 1 ? 1 : 2.5, x, y);
            return;
        }
        lastTap.current = { t: now, x, y };
        const s = scroller.current.getBoundingClientRect();
        const at = (x - s.left) / s.width;
        clearTimeout(tapTimer.current);
        tapTimer.current = setTimeout(() => {
            if (zoom === 1 && at < 0.25) turn(-1);
            else if (zoom === 1 && at > 0.75) turn(1);
            else onTap();
        }, 285);
    };
    tapRef.current = tap;

    return (
        <div ref={scroller} onClick={(e) => tap(e.clientX, e.clientY)} className="absolute inset-0 flex overflow-auto overscroll-contain" style={{ touchAction: zoom > 1 ? 'pan-x pan-y' : 'none' }}>
            <div ref={inner} className="m-auto flex">
                {pages.map((p) => <PageCanvas key={p.number - pages[0].number} doc={doc} {...p} />)}
            </div>
        </div>
    );
}

/** Continuous strip. Only pages near the screen hold a canvas. */
function ScrollView({ doc, page, total, zoom, box, getSize, onPage, onTap, jump }) {
    const scroller = useRef(null);
    const [sizes, setSizes] = useState({});
    const [near, setNear] = useState([page - 1, page + 1]);
    const width = Math.floor(Math.min(box.w, 900) * zoom);
    const current = useRef(page);

    const heightOf = useCallback((n) => {
        const s = sizes[n] || sizes[1] || { w: 3, h: 4 };
        return Math.floor((width * s.h) / s.w);
    }, [sizes, width]);

    const topOf = useCallback((n) => {
        let y = 0;
        for (let i = 1; i < n; i++) y += heightOf(i) + 8;
        return y;
    }, [heightOf]);

    useEffect(() => { getSize(1).then((s) => setSizes((o) => ({ ...o, 1: s }))); }, [getSize]);

    useEffect(() => {
        for (let n = Math.max(1, near[0]); n <= Math.min(total, near[1]); n++) {
            if (!sizes[n]) getSize(n).then((s) => setSizes((o) => (o[n] ? o : { ...o, [n]: s })));
        }
    }, [near, total, getSize]);

    // Hold position when sizes or zoom change, and follow the slider.
    const place = useRef({ page, part: 0 });
    useLayoutEffect(() => {
        const { page: n, part } = place.current;
        scroller.current.scrollTop = topOf(n) + part * heightOf(n);
    }, [topOf, heightOf]);
    useEffect(() => {
        if (!jump) return;
        place.current = { page: jump.page, part: 0 };
        scroller.current.scrollTop = topOf(jump.page);
    }, [jump]);

    const onScroll = () => {
        const el = scroller.current;
        let y = 0;
        let n = 1;
        while (n < total && y + heightOf(n) + 8 <= el.scrollTop + 1) y += heightOf(n++) + 8;
        place.current = { page: n, part: clamp((el.scrollTop - y) / heightOf(n), 0, 1) };

        let mid = n;
        let edge = y + heightOf(n);
        while (mid < total && edge < el.scrollTop + el.clientHeight / 2) edge += heightOf(++mid) + 8;
        if (el.scrollTop + el.clientHeight >= el.scrollHeight - 4) mid = total;
        if (mid !== current.current) { current.current = mid; onPage(mid); }
        setNear((o) => (o[0] === n - 1 && o[1] === mid + 2 ? o : [n - 1, mid + 2]));
    };

    return (
        <div ref={scroller} onScroll={onScroll} onClick={onTap} className="absolute inset-0 overflow-auto overscroll-contain" style={{ overflowAnchor: 'none' }}>
            <div className="mx-auto" style={{ width }}>
                {Array.from({ length: total }, (_, i) => i + 1).map((n) => (
                    <div key={n} className="mb-2 bg-white/5" style={{ height: heightOf(n) }}>
                        {n >= near[0] && n <= near[1] && box.w > 0 && <PageCanvas doc={doc} number={n} width={width} height={heightOf(n)} />}
                    </div>
                ))}
            </div>
        </div>
    );
}

function VoiceBar({ voice, icon }) {
    const { status, page, speed } = voice;
    const text = { preparing: `Getting page ${page} ready…`, playing: `Reading page ${page}`, paused: `Paused on page ${page}`, failed: `Page ${page} could not be read aloud` }[status];
    const faster = SPEEDS[(SPEEDS.indexOf(speed) + 1) % SPEEDS.length];

    return (
        <div className="flex items-center gap-2 border-b border-white/15 pb-1.5">
            {status === 'preparing'
                ? <span className={icon} aria-hidden="true"><LoaderCircle size={22} className="motion-safe:animate-spin" /></span>
                : <button type="button" className={icon} onClick={voice.toggle} aria-label={{ playing: 'Pause', failed: 'Try again' }[status] || 'Play'}>{status === 'playing' ? <Pause size={24} /> : status === 'failed' ? <RotateCcw size={20} /> : <Play size={24} />}</button>}
            <p role="status" className="min-w-0 flex-1 truncate font-medium">{text}</p>
            <button type="button" className="h-11 min-w-14 rounded-lg px-3 font-semibold tabular-nums hover:bg-white/15" onClick={() => voice.setSpeed(faster)} aria-label={`Speed ${speed}, change to ${faster}`}>{speed}×</button>
        </div>
    );
}

export default function Reader({ comic, bookmarks, setBookmarks, startPage, next, signedIn, canListen, onPage, onClose }) {
    const root = useRef(null);
    const stage = useRef(null);
    const [doc, setDoc] = useState(null);
    const [problem, setProblem] = useState(null);
    const [loaded, setLoaded] = useState(0);
    const [attempt, setAttempt] = useState(0);
    const [page, setPage] = useState(startPage);
    const [mode, setMode] = useState(remembered);
    const [zoom, setZoom] = useState(1);
    const [chrome, setChrome] = useState(true);
    const [box, setBox] = useState({ w: 0, h: 0 });
    const [jump, setJump] = useState(null);
    const [marksOpen, setMarksOpen] = useState(false);
    const [atEnd, setAtEnd] = useState(false);
    const [full, setFull] = useState(false);
    const total = doc?.numPages ?? 0;
    const roomy = box.w >= 700 && box.w > box.h;
    const view = mode === 'spread' && !roomy ? 'page' : mode;

    useReadingSync({ comicId: comic.id, page, total, enabled: signedIn });
    useEffect(() => { if (total) onPage(page, total); }, [page, total]);

    useEffect(() => {
        setProblem(null); setDoc(null); setLoaded(0);
        const task = openPdf(route('comics.serve', comic.id));
        let live = true;
        task.onProgress = ({ loaded: l, total: t }) => live && t && setLoaded(Math.min(100, Math.round((l / t) * 100)));
        task.promise.then((d) => {
            if (!live) return;
            setPage((p) => clamp(p, 1, d.numPages));
            setDoc(d);
        }).catch((e) => {
            if (!live) return;
            setProblem(e?.status === 404 || e?.name === 'MissingPDFException' ? 'The PDF for this comic is missing from the server.'
                : e?.name === 'InvalidPDFException' ? 'This PDF is damaged and cannot be opened.'
                    : 'The comic could not be loaded. Check your connection and try again.');
        });
        return () => { live = false; task.destroy(); };
    }, [comic.id, attempt]);

    const sizeCache = useRef(new Map());
    const getSize = useCallback((n) => {
        if (!sizeCache.current.has(n)) {
            sizeCache.current.set(n, doc.getPage(n).then((p) => {
                const v = p.getViewport({ scale: 1 });
                return { w: v.width, h: v.height };
            }).catch(() => ({ w: 3, h: 4 })));
        }
        return sizeCache.current.get(n);
    }, [doc]);
    useEffect(() => { sizeCache.current.clear(); }, [doc]);

    useEffect(() => {
        const ro = new ResizeObserver(([e]) => setBox({ w: Math.floor(e.contentRect.width), h: Math.floor(e.contentRect.height) }));
        ro.observe(stage.current);
        return () => ro.disconnect();
    }, []);

    // The page behind must not scroll, and focus starts inside the reader.
    useEffect(() => {
        document.documentElement.style.overflow = 'hidden';
        root.current.focus();
        const onFull = () => setFull(!!document.fullscreenElement);
        document.addEventListener('fullscreenchange', onFull);
        return () => {
            document.documentElement.style.overflow = '';
            document.removeEventListener('fullscreenchange', onFull);
            if (document.fullscreenElement) document.exitFullscreen();
        };
    }, []);

    const show = useCallback((n) => {
        setAtEnd(false);
        setZoom(1);
        setPage(n);
        setJump({ page: n });
    }, []);
    const voice = usePageAudio({ comic, total, onPage: show, onEnd: () => setAtEnd(true) });

    useEffect(() => {
        if (!doc || !chrome || atEnd || voice.status === 'preparing' || voice.status === 'failed') return;
        const t = setTimeout(() => {
            if (!root.current?.querySelector('[data-chrome] :focus-visible, dialog[open]')) setChrome(false);
        }, 4500);
        return () => clearTimeout(t);
    }, [doc, chrome, page, mode, zoom, atEnd, voice.status]);

    const go = useCallback((n) => {
        const to = clamp(n, 1, total || 1);
        show(to);
        voice.seek(to);
    }, [total, show, voice.seek]);

    const turn = useCallback((dir) => {
        if (!total) return;
        const start = view === 'spread' && page > 1 ? page - (page % 2) : page;
        const to = view !== 'spread' ? page + dir : dir > 0 ? (start === 1 ? 2 : start + 2) : start - 2;
        if (atEnd && dir < 0) return setAtEnd(false);
        if (to > total) {
            setPage(total); // a two-page view can end on the page before last
            voice.stop();
            return setAtEnd(true);
        }
        setChrome(false);
        go(Math.max(1, to));
    }, [view, page, total, atEnd, go, voice.stop]);

    const pickMode = (m) => {
        setMode(m); setZoom(1); setAtEnd(false); setJump({ page });
        try { localStorage.setItem('reader-mode', m); } catch { /* private mode */ }
    };

    useEffect(() => {
        const onKey = (e) => {
            if (document.querySelector('dialog[open]') || e.ctrlKey || e.metaKey || e.altKey) return;
            if (e.key === 'Escape') return document.fullscreenElement ? undefined : onClose();
            if (e.target.tagName === 'INPUT') return;
            const keys = {
                ArrowRight: () => turn(1), ArrowLeft: () => turn(-1), PageDown: () => turn(1), PageUp: () => turn(-1),
                Home: () => go(1), End: () => go(total),
                '+': () => setZoom((z) => clamp(z + 0.5, 1, MAX_ZOOM)), '=': () => setZoom((z) => clamp(z + 0.5, 1, MAX_ZOOM)), '-': () => setZoom((z) => clamp(z - 0.5, 1, MAX_ZOOM)),
            };
            if (keys[e.key]) { e.preventDefault(); keys[e.key](); }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [turn, go, total, onClose]);

    const mark = bookmarks.find((b) => b.page_number === page);
    const removeMark = async (b) => {
        try {
            await axios.delete(route('comics.remove-bookmark', [comic.id, b.id]));
            setBookmarks((all) => all.filter((x) => x.id !== b.id));
        } catch { toast.error('Could not remove the bookmark'); }
    };
    const toggleMark = async () => {
        if (mark) return removeMark(mark);
        try {
            const { data } = await axios.post(route('comics.add-bookmark', comic.id), { page_number: page });
            setBookmarks((all) => [...all.filter((x) => x.id !== data.bookmark.id), data.bookmark].sort((a, b) => a.page_number - b.page_number));
            toast.success(`Page ${page} bookmarked`);
        } catch { toast.error('Could not save the bookmark'); }
    };

    const icon = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-white hover:bg-white/15 disabled:opacity-40';
    const bar = cx('absolute inset-x-0 z-20 bg-[#0b0f1c] text-white transition-transform duration-200');
    const canFull = typeof document !== 'undefined' && document.fullscreenEnabled;
    const hideBar = !chrome && !!doc;

    return (
        <div ref={root} data-reader tabIndex={-1} role="dialog" aria-modal="true" aria-label={`Reading ${comic.title}`} className="fixed inset-0 z-40 select-none bg-[#0b0f1c] text-white outline-none [-webkit-touch-callout:none]">
            <div ref={stage} className="absolute inset-0">
                {doc && !atEnd && view !== 'scroll' && <PagedView {...{ doc, page, total, zoom, setZoom, turn, box, getSize }} spread={view === 'spread'} onTap={() => setChrome((c) => !c)} />}
                {doc && view === 'scroll' && <ScrollView {...{ doc, page, total, zoom, box, getSize, jump }} onPage={setPage} onTap={() => setChrome((c) => !c)} />}

                {!doc && (
                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-5 px-8 text-center" role="status">
                        <div className="aspect-[3/4] w-32 overflow-hidden rounded-lg opacity-80"><Cover comic={comic} eager /></div>
                        {problem ? (
                            <>
                                <p className="max-w-sm text-lg">{problem}</p>
                                <div className="flex gap-2">
                                    <button type="button" className="btn btn-primary" onClick={() => setAttempt((a) => a + 1)}>Try again</button>
                                    <button type="button" className="btn text-white hover:bg-white/15" onClick={onClose}>Go back</button>
                                </div>
                            </>
                        ) : <p>Opening{loaded > 0 && loaded < 100 ? ` ${loaded}%` : '…'}</p>}
                    </div>
                )}

                {atEnd && (
                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-5 overflow-y-auto px-8 py-20 text-center">
                        <p className="display text-3xl">The end</p>
                        {next ? (
                            <Link href={`${route('comics.show', next.id)}#read`} className="flex flex-col items-center gap-4">
                                <span className="block aspect-[3/4] w-40 overflow-hidden rounded-lg"><Cover comic={next} /></span>
                                <span className="max-w-xs text-lg font-semibold">{next.title}</span>
                                <span className="btn btn-primary">Read the next issue<ArrowRight size={18} /></span>
                            </Link>
                        ) : <p className="text-white/80">That was the latest issue on this shelf.</p>}
                        <div className="flex gap-2">
                            <button type="button" className="btn text-white hover:bg-white/15" onClick={() => setAtEnd(false)}>Last page</button>
                            <button type="button" className="btn text-white hover:bg-white/15" onClick={onClose}>Close</button>
                        </div>
                    </div>
                )}
            </div>

            <div data-chrome inert={hideBar} className={cx(bar, 'top-0 pt-[env(safe-area-inset-top)]', hideBar && '-translate-y-full')}>
                <div className="flex h-14 items-center gap-1 px-1.5 sm:px-3">
                    <button type="button" className={icon} onClick={onClose} aria-label="Close reader"><X size={22} /></button>
                    <p className="min-w-0 flex-1 truncate px-1 font-semibold">{comic.title}</p>
                    {canListen && doc && !atEnd && <button type="button" className={icon} onClick={() => (voice.on ? voice.stop() : voice.listen(page))} aria-pressed={voice.on} aria-label={voice.on ? 'Stop listening' : 'Listen from this page'} title={voice.on ? 'Stop listening' : 'Listen'}><Headphones size={22} className={voice.on ? 'text-brand' : undefined} /></button>}
                    {signedIn && doc && <>
                        <button type="button" className={icon} onClick={toggleMark} aria-pressed={!!mark} aria-label={mark ? 'Remove bookmark from this page' : 'Bookmark this page'}>{mark ? <BookmarkCheck size={22} className="text-brand" /> : <Bookmark size={22} />}</button>
                        <button type="button" className={icon} onClick={() => setMarksOpen(true)} aria-label="All bookmarks"><List size={22} /></button>
                    </>}
                    {canFull && <button type="button" className={cx(icon, 'hidden sm:inline-flex')} onClick={() => (full ? document.exitFullscreen() : root.current.requestFullscreen().catch(() => {}))} aria-label={full ? 'Leave full screen' : 'Full screen'}>{full ? <Minimize size={20} /> : <Maximize size={20} />}</button>}
                </div>
            </div>

            {doc && (
                <div data-chrome inert={hideBar} className={cx(bar, 'bottom-0 pb-[env(safe-area-inset-bottom)]', hideBar && 'translate-y-full')}>
                    <div className="mx-auto max-w-4xl px-2 py-1.5 sm:px-4">
                        {voice.on && <VoiceBar voice={voice} icon={icon} />}
                        <div className="flex items-center gap-1">
                            <button type="button" className={icon} onClick={() => turn(-1)} disabled={page <= 1 && !atEnd} aria-label="Previous page"><ChevronLeft size={24} /></button>
                            <input type="range" min={1} max={total} value={page} onChange={(e) => go(Number(e.target.value))} aria-label="Page" aria-valuetext={`Page ${page} of ${total}`} className="h-11 min-w-0 flex-1 cursor-pointer" style={{ accentColor: 'rgb(var(--brand))' }} />
                            <button type="button" className={icon} onClick={() => turn(1)} aria-label="Next page"><ChevronRight size={24} /></button>
                        </div>
                        <div className="flex items-center justify-between gap-2">
                            <span className="min-w-20 pl-3 font-semibold tabular-nums">{page} / {total}</span>
                            <div className="flex" role="group" aria-label="Layout">
                                {MODES.filter((m) => !m.wide || roomy).map(({ id, label, icon: Icon }) => (
                                    <button key={id} type="button" onClick={() => pickMode(id)} aria-pressed={view === id} aria-label={label} title={label} className={cx('inline-flex h-11 items-center gap-2 rounded-lg px-3 font-medium', view === id ? 'bg-white text-[#0b0f1c]' : 'hover:bg-white/15')}><Icon size={20} /><span className="hidden sm:inline">{label}</span></button>
                                ))}
                            </div>
                            <div className="flex">
                                <button type="button" className={icon} onClick={() => setZoom((z) => clamp(z - 0.5, 1, MAX_ZOOM))} disabled={zoom <= 1} aria-label="Zoom out"><ZoomOut size={20} /></button>
                                <button type="button" className={icon} onClick={() => setZoom((z) => clamp(z + 0.5, 1, MAX_ZOOM))} disabled={zoom >= MAX_ZOOM} aria-label="Zoom in"><ZoomIn size={20} /></button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            <Sheet open={marksOpen} onClose={() => setMarksOpen(false)} title="Bookmarks">
                {!bookmarks.length && <p className="py-6 text-center text-muted">No bookmarks yet. Use the bookmark button to save a page.</p>}
                <ul>
                    {bookmarks.map((b) => (
                        <li key={b.id} className="flex items-center">
                            <button type="button" className="min-h-12 flex-1 rounded-lg px-3 text-left hover:bg-sunk" onClick={() => { setMarksOpen(false); go(b.page_number); }}>
                                <span className="font-semibold">Page {b.page_number}</span>{b.note && <span className="block text-muted">{b.note}</span>}
                            </button>
                            <button type="button" className="btn-icon" onClick={() => removeMark(b)} aria-label={`Remove bookmark on page ${b.page_number}`}><Trash2 size={18} /></button>
                        </li>
                    ))}
                </ul>
            </Sheet>
        </div>
    );
}
