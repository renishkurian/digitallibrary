import { useCallback, useEffect, useRef, useState } from 'react';
import axios from 'axios';
import ComicTile from '@/Components/ComicTile';

// Going back should land on the same comic, so remember what each address had loaded.
const loaded = new Map();
let wentBack = false;
window.addEventListener('popstate', () => { wentBack = true; });
document.addEventListener('inertia:start', () => { wentBack = false; });

const key = () => window.location.pathname + window.location.search;

/** A paginated grid that loads more as you scroll. */
export default function ComicGrid({ comics }) {
    const [state, setState] = useState(() => (wentBack && loaded.get(key())) || { items: comics.data, next: comics.next_page_url });
    const [status, setStatus] = useState('idle');
    const first = useRef(true);
    const run = useRef(0);
    const end = useRef(null);

    useEffect(() => {
        if (first.current) { first.current = false; return; }
        run.current++;
        setState({ items: comics.data, next: comics.next_page_url });
        setStatus('idle');
    }, [comics]);

    useEffect(() => { loaded.set(key(), state); }, [state]);

    const more = useCallback(async () => {
        if (!state.next || status === 'loading') return;
        const id = run.current;
        setStatus('loading');
        try {
            // Only the path: the paginator's host can differ behind a proxy.
            const u = new URL(state.next, window.location.origin);
            const { data } = await axios.get(u.pathname + u.search);
            if (id !== run.current) return; // the filters changed meanwhile
            setState((s) => {
                const seen = new Set(s.items.map((c) => c.id));
                return { items: [...s.items, ...data.data.filter((c) => !seen.has(c.id))], next: data.next_page_url };
            });
            setStatus('idle');
        } catch {
            if (id === run.current) setStatus('error');
        }
    }, [state.next, status]);

    useEffect(() => {
        if (!end.current || status !== 'idle' || !state.next) return;
        const io = new IntersectionObserver((e) => e[0].isIntersecting && more(), { rootMargin: '900px' });
        io.observe(end.current);
        return () => io.disconnect();
    }, [more, status, state.next]);

    return (
        <>
            <div className="cover-grid">{state.items.map((c, i) => <ComicTile key={c.id} comic={c} eager={i < 6} />)}</div>
            <div ref={end} className="flex min-h-16 items-center justify-center pt-6 text-muted" aria-live="polite">
                {status === 'loading' && 'Loading more…'}
                {status === 'error' && <button type="button" className="btn btn-plain" onClick={more}>Could not load more. Try again</button>}
            </div>
        </>
    );
}
