import { useCallback, useEffect, useRef, useState } from 'react';
import axios from 'axios';

export const SPEEDS = [0.8, 1, 1.25, 1.5];
const AHEAD = 2; // pages made ready while one plays

// Phones only let a page start sound during a tap. Playing this at once keeps the
// element allowed to play later, when the real audio is ready.
const SILENCE = 'data:audio/wav;base64,UklGRiYAAABXQVZFZm10IBAAAAABAAEAQB8AAIA+AAACABAAZGF0YQIAAAAAAA==';

const rememberedSpeed = () => {
    try { return SPEEDS.find((s) => String(s) === localStorage.getItem('audio-speed')) || 1; } catch { return 1; }
};

/**
 * Reads pages aloud one after another. status is off, preparing, playing, paused or failed.
 * onPage follows along when a page is finished; onEnd is called after the last one.
 */
export default function usePageAudio({ comic, total, onPage, onEnd }) {
    const [status, setStatus] = useState('off');
    const [speed, setSpeedState] = useState(rememberedSpeed);
    const [page, setPage] = useState(null);
    const audio = useRef(null);
    const run = useRef(0); // raised whenever the listener moves, so older waiting stops
    const latest = useRef({});
    latest.current = { onPage, onEnd, total, speed, status, page };

    const ask = useCallback((n) => axios.post(route('comics.audio', [comic.id, n])).then((r) => r.data), [comic.id]);

    const start = useCallback(async (from) => {
        const mine = ++run.current;
        const el = audio.current;
        el.pause();
        setStatus('preparing');

        for (let n = from; n <= latest.current.total; n++) {
            setPage(n);
            if (n !== from) latest.current.onPage(n);
            let answer;
            let misses = 0;
            do {
                if (answer || misses) await new Promise((r) => setTimeout(r, 1500));
                if (mine !== run.current) return;
                try {
                    answer = await ask(n);
                    misses = 0;
                } catch (e) {
                    // A dropped connection is worth another try; a refusal is not.
                    if (e.response && e.response.status !== 429) misses = 5;
                    answer = null;
                    if (++misses >= 5) { if (mine === run.current) setStatus('failed'); return; }
                }
                if (mine !== run.current) return;
            } while (!answer || answer.status === 'working');

            for (let i = 1; i <= AHEAD; i++) if (n + i <= latest.current.total) ask(n + i).catch(() => {});

            if (answer.status === 'failed') return setStatus('failed');
            if (answer.status === 'ready') {
                el.src = answer.url;
                el.playbackRate = latest.current.speed;
                try {
                    await el.play();
                } catch {
                    if (mine === run.current) setStatus('paused'); // needs another tap
                }
                return;
            }
            // silent: only pictures, so go on to the next page
        }
        setStatus('off');
        latest.current.onEnd();
    }, [ask]);

    const stop = useCallback(() => {
        run.current++;
        audio.current?.pause();
        setStatus('off');
        setPage(null);
    }, []);

    const listen = useCallback((from) => {
        const el = audio.current;
        el.src = SILENCE;
        el.play().catch(() => {});
        start(from);
    }, [start]);

    const toggle = useCallback(() => {
        const { status: now, page: at } = latest.current;
        if (now === 'playing') audio.current.pause();
        else if (now === 'paused') audio.current.play().catch(() => {});
        else if (now === 'failed') listen(at);
    }, [listen]);

    // The reader moved to another page. Waits a moment, as the slider passes many.
    const follow = useRef(null);
    const seek = useCallback((n) => {
        clearTimeout(follow.current);
        const { status: now, page: at } = latest.current;
        if (now === 'off' || n === at) return;
        run.current++;
        audio.current.pause();
        setStatus('preparing');
        setPage(n);
        follow.current = setTimeout(() => start(n), 400);
    }, [start]);

    const setSpeed = useCallback((s) => {
        setSpeedState(s);
        audio.current.playbackRate = s;
        try { localStorage.setItem('audio-speed', s); } catch { /* private mode */ }
    }, []);

    useEffect(() => {
        const el = new Audio();
        audio.current = el;
        const real = () => el.src && !el.src.startsWith('data:');
        el.onplaying = () => real() && setStatus('playing');
        // Also fires at the end of a page, and when moving to another one.
        el.onpause = () => real() && !el.ended && setStatus((s) => (s === 'playing' ? 'paused' : s));
        el.onerror = () => real() && setStatus('failed');
        el.onended = () => {
            if (!real()) return;
            const next = latest.current.page + 1;
            if (next > latest.current.total) { stop(); latest.current.onEnd(); return; }
            latest.current.onPage(next);
            start(next);
        };
        return () => {
            run.current++;
            clearTimeout(follow.current);
            el.onplaying = el.onpause = el.onerror = el.onended = null;
            el.pause();
            el.removeAttribute('src');
        };
    }, [start, stop]);

    // Lock screen and headphone buttons.
    const on = status !== 'off';
    useEffect(() => {
        const session = navigator.mediaSession;
        if (!session || !on) return;
        const move = (by) => () => {
            const to = latest.current.page + by;
            if (to < 1 || to > latest.current.total) return;
            latest.current.onPage(to);
            start(to);
        };
        const handlers = { play: toggle, pause: toggle, previoustrack: move(-1), nexttrack: move(1) };
        Object.entries(handlers).forEach(([k, f]) => session.setActionHandler(k, f));
        return () => {
            Object.keys(handlers).forEach((k) => session.setActionHandler(k, null));
            session.metadata = null;
        };
    }, [on, start, toggle]);
    useEffect(() => {
        if (!navigator.mediaSession || !on) return;
        navigator.mediaSession.metadata = new MediaMetadata({ title: comic.title, artist: `Page ${page} of ${total}` });
    }, [on, page, total, comic.title]);

    return { status, page, speed, on, listen, stop, toggle, seek, setSpeed };
}
