import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { SearchX, SlidersHorizontal, X } from 'lucide-react';
import ComicGrid from '@/Components/ComicGrid';
import { Empty, Field, PageTitle, Sheet, TextField, Toggle } from '@/Components/ui';
import { cx, fmtDate, plural } from '@/lib/util';

const STATUSES = [['', 'All'], ['unread', 'Unread'], ['reading', 'Reading'], ['read', 'Finished'], ['history', 'History']];
// Older links and bookmarks use these names for the same thing.
const ALIAS = { completed: 'read', currently_reading: 'reading', unfinished: 'reading' };
const SORTS = [['', 'Newest issue'], ['oldest', 'Oldest issue'], ['added', 'Recently added'], ['title', 'Title'], ['rating', 'Highest rated'], ['popular', 'Most read']];

const clean = (o) => Object.fromEntries(Object.entries(o).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false));

export default function Index({ comics, filters, facets, shelves, categories }) {
    const { user } = usePage().props.auth;
    const [q, setQ] = useState(filters.q || '');
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const typed = useRef(false);
    const status = ALIAS[filters.status] || filters.status || '';

    const apply = (patch) => {
        typed.current = false;
        router.get(route('comics.index'), clean({ ...filters, q: q.trim(), ...patch }), {
            only: ['comics', 'filters'], preserveState: true, preserveScroll: true, replace: true,
            onStart: () => setBusy(true), onFinish: () => setBusy(false),
        });
    };
    const clearAll = () => { setQ(''); setOpen(false); router.get(route('comics.index')); };

    useEffect(() => {
        if (!typed.current) return;
        const t = setTimeout(() => apply({}), 350);
        return () => clearTimeout(t);
    }, [q]);
    useEffect(() => { if (!typed.current) setQ(filters.q || ''); }, [filters.q]);

    const flat = shelves.flatMap((s) => [s, ...s.children]);
    const chips = [
        filters.shelf && ['shelf', flat.find((s) => s.id === filters.shelf)?.name || 'Shelf'],
        filters.category && ['category', categories.flatMap((c) => [c, ...c.children]).find((c) => c.slug === filters.category)?.name || filters.category],
        filters.series && ['series', filters.series],
        filters.publisher && ['publisher', filters.publisher],
        filters.language && ['language', filters.language],
        filters.rating_min && ['rating_min', `Rated ${filters.rating_min} or more`],
        filters.rating_max && ['rating_max', `Rated ${filters.rating_max} or less`],
        filters.year_from && ['year_from', `From ${filters.year_from}`],
        filters.year_to && ['year_to', `Until ${filters.year_to}`],
        filters.date_from && ['date_from', `After ${fmtDate(filters.date_from)}`],
        filters.date_to && ['date_to', `Before ${fmtDate(filters.date_to)}`],
        filters.personal && ['personal', 'My uploads'],
        filters.shared && ['shared', 'Shared with me'],
        filters.hidden && ['hidden', 'Hidden'],
    ].filter(Boolean);

    return (
        <>
            <Head title="Library" />
            <PageTitle title="Library" sub={plural(comics.total, 'comic')} />

            <div className="mb-3 flex flex-wrap gap-2">
                <input type="search" className="field min-w-0 basis-full sm:flex-1 sm:basis-0" placeholder="Search titles, magazines, tags" aria-label="Search the library" value={q} onChange={(e) => { typed.current = true; setQ(e.target.value); }} />
                <select className="field min-w-0 flex-1 sm:w-48 sm:flex-none" aria-label="Sort by" value={filters.sort || ''} onChange={(e) => apply({ sort: e.target.value })} disabled={status === 'history'}>
                    {SORTS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                </select>
                <button type="button" className="btn btn-plain" onClick={() => setOpen(true)}><SlidersHorizontal size={18} />Filters{chips.length > 0 && <span className="tag bg-brand text-brand-ink">{chips.length}</span>}</button>
            </div>

            {user && (
                <div className="rail -mx-4 mb-3 !gap-2 px-4 sm:mx-0 sm:px-0" role="group" aria-label="Reading status">
                    {STATUSES.map(([v, l]) => <button key={v} type="button" aria-pressed={status === v} onClick={() => apply({ status: v })} className={cx('chip', status === v && 'chip-on')}>{l}</button>)}
                </div>
            )}

            {chips.length > 0 && (
                <div className="mb-3 flex flex-wrap items-center gap-2">
                    {chips.map(([k, l]) => <button key={k} type="button" className="chip bg-sunk" onClick={() => apply({ [k]: null })} aria-label={`Remove filter: ${l}`}><span className="max-w-[60vw] truncate">{l}</span><X size={16} /></button>)}
                    <button type="button" className="min-h-11 px-2 font-semibold text-muted underline underline-offset-4 hover:text-ink" onClick={clearAll}>Clear all</button>
                </div>
            )}

            <div className={cx('mt-5 transition-opacity', busy && 'opacity-50')} aria-busy={busy}>
                {comics.data.length
                    ? <ComicGrid comics={comics} />
                    : <Empty icon={SearchX} title="No comics match" action={<button type="button" className="btn btn-plain" onClick={clearAll}>Clear search and filters</button>}>Try fewer words or remove a filter.</Empty>}
            </div>

            <Sheet open={open} onClose={() => setOpen(false)} title="Filters">
                <Filters {...{ filters, facets, shelves, categories, user }} onApply={(f) => { setOpen(false); apply(f); }} onClear={clearAll} />
            </Sheet>
        </>
    );
}

function Filters({ filters, facets, shelves, categories, user, onApply, onClear }) {
    const [f, setF] = useState(() => Object.fromEntries(
        ['shelf', 'category', 'series', 'publisher', 'language', 'rating_min', 'rating_max', 'year_from', 'year_to', 'date_from', 'date_to', 'personal', 'shared', 'hidden'].map((k) => [k, filters[k] || '']),
    ));
    const set = (k) => (e) => setF({ ...f, [k]: e.target.value });
    const pick = (label, k, options) => options.length > 0 && (
        <Field label={label}>{(a) => <select {...a} className="field" value={f[k]} onChange={set(k)}><option value="">Any</option>{options}</select>}</Field>
    );
    const plain = (list) => list.map((v) => <option key={v}>{v}</option>);

    return (
        <form onSubmit={(e) => { e.preventDefault(); onApply(f); }} className="space-y-5">
            {pick('Shelf', 'shelf', shelves.flatMap((s) => [<option key={s.id} value={s.id}>{s.name} ({s.count})</option>, ...s.children.map((c) => <option key={c.id} value={c.id}>{'\u2003'}{c.name} ({c.count})</option>)]))}
            {pick('Category', 'category', categories.flatMap((c) => [<option key={c.slug} value={c.slug}>{c.name}</option>, ...c.children.map((x) => <option key={x.slug} value={x.slug}>{'\u2003'}{x.name}</option>)]))}
            {pick('Series', 'series', plain(facets.series))}
            {pick('Publisher', 'publisher', plain(facets.publishers))}
            {pick('Language', 'language', plain(facets.languages))}
            <div className="grid grid-cols-2 gap-3">
                <TextField label="From year" type="number" inputMode="numeric" min="1800" max="2200" value={f.year_from} onChange={set('year_from')} />
                <TextField label="To year" type="number" inputMode="numeric" min="1800" max="2200" value={f.year_to} onChange={set('year_to')} />
                <TextField label="Lowest rating" type="number" inputMode="decimal" min="0" max="10" step="0.1" value={f.rating_min} onChange={set('rating_min')} />
                <TextField label="Highest rating" type="number" inputMode="decimal" min="0" max="10" step="0.1" value={f.rating_max} onChange={set('rating_max')} />
            </div>
            {user && (
                <div>
                    <Toggle label="Only my uploads" checked={!!f.personal} onChange={(v) => setF({ ...f, personal: v ? 1 : '' })} />
                    <Toggle label="Only shared with me" checked={!!f.shared} onChange={(v) => setF({ ...f, shared: v ? 1 : '' })} />
                    {user.is_admin && <Toggle label="Only hidden comics" checked={!!f.hidden} onChange={(v) => setF({ ...f, hidden: v ? 1 : '' })} />}
                </div>
            )}
            <div className="sticky -bottom-4 -mx-4 flex gap-2 border-t border-line bg-surface p-4 sm:-bottom-5 sm:-mx-5 sm:px-5">
                <button type="button" className="btn btn-plain flex-1" onClick={onClear}>Clear all</button>
                <button className="btn btn-primary flex-1">Show comics</button>
            </div>
        </form>
    );
}
