import { useCallback, useEffect, useRef } from 'react';
import { postKeepalive } from '@/lib/util';

const IDLE_AFTER = 3 * 60; // seconds on one page without touching anything

/** Saves the current page and the time actually spent reading. */
export default function useReadingSync({ comicId, page, total, enabled }) {
    const seconds = useRef(0);
    const idle = useRef(0);
    const latest = useRef({ page, total });
    const saved = useRef(null);
    latest.current = { page, total };

    const flush = useCallback(() => {
        const { page: at, total: of } = latest.current;
        if (!enabled || !of || (saved.current === at && seconds.current < 1)) return;
        const spent = seconds.current;
        const before = saved.current;
        seconds.current = 0;
        saved.current = at;
        postKeepalive(route('comics.sync-time', comicId), { page: at, seconds: spent, total_pages: of })
            .catch(() => { // keep the time for the next attempt
                seconds.current += spent;
                saved.current = before;
            });
    }, [comicId, enabled]);

    useEffect(() => {
        if (!enabled) return;
        const awake = () => { idle.current = 0; };
        const tick = setInterval(() => {
            if (document.visibilityState !== 'visible' || ++idle.current > IDLE_AFTER) return;
            if (++seconds.current >= 30) flush();
        }, 1000);
        const hidden = () => document.visibilityState === 'hidden' && flush();
        const events = ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchmove'];
        events.forEach((e) => window.addEventListener(e, awake, { passive: true }));
        document.addEventListener('visibilitychange', hidden);
        window.addEventListener('pagehide', flush);
        return () => {
            clearInterval(tick);
            events.forEach((e) => window.removeEventListener(e, awake));
            document.removeEventListener('visibilitychange', hidden);
            window.removeEventListener('pagehide', flush);
            flush();
        };
    }, [enabled, flush]);

    useEffect(() => {
        if (!enabled || !total) return;
        const t = setTimeout(flush, 1500);
        return () => clearTimeout(t);
    }, [page, total, enabled, flush]);
}
