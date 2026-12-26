import { lazy, Suspense, useCallback, useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import toast from 'react-hot-toast';
import { BookOpen, CheckCheck, ChevronLeft, ChevronRight, MoreHorizontal, Star } from 'lucide-react';
import { openActions } from '@/Components/ActionSheet';
import Cover from '@/Components/Cover';
import { Rail } from '@/Components/ComicTile';
import { Progress, Section } from '@/Components/ui';
import { fmtDate, fmtSize } from '@/lib/util';

// pdf.js is large; fetch it only when someone opens a comic.
const Reader = lazy(() => import('@/Components/Reader'));

// Inertia restores old props on browser-back, so progress made in the reader outlives them here.
const fresh = new Map();

export default function Show(props) {
    return <Comic key={props.comic.id} {...props} />;
}

function Comic({ comic, bookmarks: savedMarks, canListen, previous, next, similar }) {
    const user = usePage().props.auth.user;
    const [reading, setReading] = useState(() => window.location.hash === '#read');
    const [progress, setProgress] = useState(() => (fresh.has(comic.id) ? fresh.get(comic.id) : comic.progress));
    const [bookmarks, setBookmarks] = useState(savedMarks);

    useEffect(() => {
        const sync = () => setReading(window.location.hash === '#read');
        window.addEventListener('hashchange', sync);
        window.addEventListener('popstate', sync);
        return () => { window.removeEventListener('hashchange', sync); window.removeEventListener('popstate', sync); };
    }, []);

    const remember = useCallback((p) => { fresh.set(comic.id, p); setProgress(p); }, [comic.id]);
    const onPage = useCallback((page, total) => remember({ page, percent: Math.round((page / total) * 100), finished: page >= total }), [remember]);

    // The hash makes the phone's back button close the reader.
    const open = () => { window.location.hash = 'read'; };
    const close = useCallback(() => {
        setReading(false);
        router.replace({ url: window.location.pathname + window.location.search, preserveScroll: true, preserveState: true });
    }, []);

    const toggleRead = async () => {
        try {
            const { data } = await axios.post(route('comics.toggle-read', comic.id));
            remember(data.finished ? { page: comic.pages || 1, percent: 100, finished: true } : null);
        } catch { toast.error('That did not work. Please try again.'); }
    };

    const facts = [
        ['Published', fmtDate(comic.date, { day: 'numeric', month: 'long', year: 'numeric' })],
        ['Series', comic.series && { href: route('comics.index', { series: comic.series }), text: comic.series }],
        ['Author', comic.author],
        ['Publisher', comic.publisher && { href: route('comics.index', { publisher: comic.publisher }), text: comic.publisher }],
        ['Language', comic.language],
        ['Pages', comic.pages],
        ['Size', fmtSize(comic.size)],
        ['Readers', comic.readers || null],
    ].filter(([, v]) => v);
    const text = comic.summary || comic.description;
    const started = progress && !progress.finished;

    return (
        <>
            <Head title={comic.title} />
            <div className="mb-10 grid gap-6 sm:grid-cols-[minmax(0,15rem)_1fr] sm:gap-10 lg:grid-cols-[minmax(0,20rem)_1fr]">
                <button type="button" onClick={open} aria-label={`Read ${comic.title}`} className="mx-auto block aspect-[3/4] w-[58vw] max-w-[17rem] overflow-hidden rounded-xl ring-1 ring-ink/10 sm:mx-0 sm:w-full sm:max-w-none">
                    <Cover comic={comic} eager />
                </button>
                <div className="min-w-0">
                    {comic.shelf && <Link href={route('shelves.show', comic.shelfId)} className="inline-flex min-h-11 items-center font-semibold text-muted underline decoration-line decoration-2 underline-offset-4 hover:text-ink">{comic.shelf}</Link>}
                    <h1 className="display display-title text-[clamp(1.75rem,6.5vw,3rem)]">{comic.title}</h1>
                    {comic.rating > 0 && <p className="mt-3 flex items-center gap-1.5 font-semibold"><Star size={18} className="fill-brand text-ink" />{comic.rating}<span className="sr-only"> rating</span></p>}

                    {started && (
                        <div className="mt-5 max-w-md">
                            <p className="mb-1.5 text-muted">Page {progress.page}{comic.pages ? ` of ${comic.pages}` : ''}</p>
                            <Progress percent={progress.percent} />
                        </div>
                    )}
                    <div className="mt-5 flex flex-wrap gap-2">
                        <button type="button" onClick={open} className="btn btn-primary min-h-12 basis-full px-6 text-lg sm:basis-auto"><BookOpen size={20} />{started ? 'Continue' : progress?.finished ? 'Read again' : 'Read'}</button>
                        {user && <button type="button" onClick={toggleRead} aria-pressed={!!progress?.finished} className="btn btn-plain min-h-12 flex-1 sm:flex-none"><CheckCheck size={20} className={progress?.finished ? 'text-ok' : 'text-muted'} />{progress?.finished ? 'Finished' : 'Mark finished'}</button>}
                        <button type="button" onClick={() => openActions(comic)} className="btn btn-plain min-h-12 px-3.5" aria-label="More actions"><MoreHorizontal size={20} /></button>
                    </div>

                    {text && <p className="mt-6 max-w-prose whitespace-pre-line text-[17px] leading-relaxed">{text}</p>}
                    {comic.tags.length > 0 && <div className="mt-5 flex flex-wrap gap-2">{comic.tags.map((t) => <Link key={t} href={route('comics.index', { q: t })} className="chip">{t}</Link>)}</div>}

                    <dl className="mt-6 grid max-w-xl grid-cols-2 gap-x-6 gap-y-4 border-t border-line pt-5 sm:grid-cols-3">
                        {facts.map(([k, v]) => (
                            <div key={k} className="min-w-0">
                                <dt className="text-sm text-muted">{k}</dt>
                                <dd className="font-semibold">{v.href ? <Link href={v.href} className="-my-2 inline-block py-2 underline decoration-line decoration-2 underline-offset-4 hover:decoration-ink">{v.text}</Link> : v}</dd>
                            </div>
                        ))}
                    </dl>
                </div>
            </div>

            {(previous || next) && (
                <nav aria-label="Issues on this shelf" className="mb-10 grid grid-cols-2 gap-3">
                    {previous ? <Neighbour comic={previous} label="Previous issue" /> : <span />}
                    {next && <Neighbour comic={next} label="Next issue" end />}
                </nav>
            )}

            {similar.length > 0 && <Section title="More like this"><Rail comics={similar} /></Section>}

            {reading && (
                <Suspense fallback={<div data-reader className="fixed inset-0 z-40 flex items-center justify-center bg-[#0b0f1c] text-white">Opening…</div>}>
                    <Reader comic={comic} bookmarks={bookmarks} setBookmarks={setBookmarks} startPage={progress && !progress.finished ? progress.page : 1} next={next} signedIn={!!user} canListen={canListen} onPage={onPage} onClose={close} />
                </Suspense>
            )}
        </>
    );
}

const Neighbour = ({ comic, label, end }) => (
    <Link href={route('comics.show', comic.id)} className={`panel flex min-w-0 items-center gap-2 p-3 hover:border-muted sm:gap-4 ${end ? 'flex-row-reverse text-right' : ''}`}>
        {end ? <ChevronRight size={20} className="shrink-0 text-muted" /> : <ChevronLeft size={20} className="shrink-0 text-muted" />}
        <span className="hidden aspect-[3/4] w-12 shrink-0 overflow-hidden rounded sm:block"><Cover comic={comic} /></span>
        <span className="min-w-0 flex-1">
            <span className="block text-sm text-muted">{label}</span>
            <span className="line-clamp-2 font-semibold leading-snug">{comic.date ? fmtDate(comic.date) : comic.title}</span>
        </span>
    </Link>
);
