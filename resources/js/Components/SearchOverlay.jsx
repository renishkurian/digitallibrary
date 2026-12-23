import { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import axios from 'axios';
import { ArrowRight, Library, Search, X } from 'lucide-react';
import Cover from '@/Components/Cover';
import { fmtDate, plural } from '@/lib/util';

export default function SearchOverlay({ open, onClose }) {
    const ref = useRef(null);
    const input = useRef(null);
    const [q, setQ] = useState('');
    const [found, setFound] = useState(null);
    const [failed, setFailed] = useState(false);
    const term = q.trim();

    useEffect(() => {
        if (open && !ref.current.open) { ref.current.showModal(); input.current?.focus(); input.current?.select(); }
        if (!open && ref.current.open) ref.current.close();
    }, [open]);

    useEffect(() => router.on('start', onClose), [onClose]);

    useEffect(() => {
        setFailed(false);
        if (term.length < 2) { setFound(null); return; }
        const ctl = new AbortController();
        const t = setTimeout(() => {
            axios.get(route('search'), { params: { q: term.slice(0, 100) }, signal: ctl.signal })
                .then((r) => setFound(r.data)).catch((e) => !axios.isCancel(e) && setFailed(true));
        }, 220);
        return () => { clearTimeout(t); ctl.abort(); };
    }, [term]);

    const all = () => router.get(route('comics.index'), { q: term });

    return (
        <dialog ref={ref} className="overlay" aria-label="Search" onCancel={(e) => { e.preventDefault(); onClose(); }}>
            <div className="mx-auto max-w-3xl px-4 pb-10 sm:px-6">
                <form role="search" className="sticky top-0 z-10 flex items-center gap-2 bg-page py-3 pt-[max(0.75rem,env(safe-area-inset-top))]" onSubmit={(e) => { e.preventDefault(); if (term) all(); }}>
                    <div className="relative flex-1">
                        <Search size={20} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                        <input ref={input} type="search" enterKeyHint="search" autoComplete="off" className="field h-12 pl-10 text-lg" placeholder="Title, magazine or year" aria-label="Search the library" value={q} onChange={(e) => setQ(e.target.value)} />
                    </div>
                    <button type="button" className="btn-icon" onClick={onClose} aria-label="Close search"><X size={22} /></button>
                </form>

                <div aria-live="polite">
                    {failed && <p className="py-10 text-center text-muted">Search is not responding. Check your connection and try again.</p>}
                    {!failed && !found && <p className="py-10 text-center text-muted">{term.length < 2 ? 'Try a magazine and a year, like “balarama 2019”.' : 'Searching…'}</p>}
                    {!failed && found && !found.comics.length && !found.shelves.length && <p className="py-10 text-center text-muted">Nothing matches “{term}”. Try fewer words.</p>}
                </div>

                {!failed && found && (
                    <>
                        {found.shelves.length > 0 && (
                            <div className="mb-4 mt-1 flex flex-wrap gap-2">
                                {found.shelves.map((s) => <Link key={s.id} href={route('shelves.show', s.id)} className="chip"><Library size={16} />{s.name}</Link>)}
                            </div>
                        )}
                        <ul>
                            {found.comics.map((c) => (
                                <li key={c.id}>
                                    <Link href={route('comics.show', c.id)} className="flex items-center gap-4 rounded-lg p-2 hover:bg-sunk">
                                        <div className="aspect-[3/4] w-12 shrink-0 overflow-hidden rounded"><Cover comic={c} /></div>
                                        <div className="min-w-0">
                                            <p className="line-clamp-2 font-semibold leading-snug">{c.title}</p>
                                            <p className="text-sm text-muted">{[c.shelf, fmtDate(c.date)].filter(Boolean).join(' · ')}</p>
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        {found.total > found.comics.length && <button type="button" className="btn btn-primary mt-4 w-full" onClick={all}>See all {plural(found.total, 'result')}<ArrowRight size={18} /></button>}
                    </>
                )}
            </div>
        </dialog>
    );
}
