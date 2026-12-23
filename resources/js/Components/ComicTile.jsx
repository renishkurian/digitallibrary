import { Link } from '@inertiajs/react';
import { Check, EyeOff, Lock, MoreVertical } from 'lucide-react';
import Cover from '@/Components/Cover';
import { openActions } from '@/Components/ActionSheet';
import { cx, fmtDate } from '@/lib/util';

/** `resume` opens the reader directly instead of the comic's page. */
export default function ComicTile({ comic, className, resume, eager }) {
    const p = comic.progress;
    const meta = fmtDate(comic.date) || (comic.pages && `${comic.pages} pages`);

    return (
        <article
            className={cx('group relative min-w-0', className)}
            onContextMenu={(e) => {
                // Long-press on touch screens; leave the right-click menu alone on desktop.
                if (matchMedia('(pointer: coarse)').matches) { e.preventDefault(); openActions(comic); }
            }}
        >
            <Link href={route('comics.show', comic.id) + (resume ? '#read' : '')} className="block rounded-lg [-webkit-touch-callout:none]">
                <div className="relative aspect-[3/4] overflow-hidden rounded-lg bg-sunk ring-1 ring-ink/10 transition-transform duration-200 group-hover:-translate-y-1">
                    <Cover comic={comic} eager={eager} />
                    <div className="absolute left-1.5 top-1.5 flex gap-1">
                        {p?.finished && <span className="tag bg-brand text-brand-ink"><Check size={14} strokeWidth={3} className="mr-0.5" />Read</span>}
                        {comic.hidden && <span className="tag bg-ink text-page"><EyeOff size={14} /><span className="sr-only">Hidden</span></span>}
                        {comic.personal && <span className="tag bg-ink text-page"><Lock size={14} /><span className="sr-only">Personal</span></span>}
                    </div>
                    {p && !p.finished && (
                        <div className="absolute inset-x-0 bottom-0 h-1.5 bg-black/60">
                            <div className="h-full bg-brand" style={{ width: `${Math.max(4, p.percent)}%` }} />
                        </div>
                    )}
                </div>
                <h3 className="mt-2 line-clamp-2 pr-8 text-[15px] font-semibold leading-snug">{comic.title}</h3>
                <p className="mt-0.5 pr-8 text-sm leading-snug text-muted">
                    {p && !p.finished ? `Page ${p.page}${comic.pages ? ` of ${comic.pages}` : ''}` : meta || comic.shelf}
                </p>
            </Link>
            <button type="button" aria-label={`Actions for ${comic.title}`} onClick={() => openActions(comic)} className="absolute -bottom-1 -right-2 flex h-11 w-10 items-center justify-center rounded-lg text-muted hover:text-ink">
                <MoreVertical size={18} />
            </button>
        </article>
    );
}

export const Rail = ({ comics, resume, eager }) => (
    <div className="rail -mx-4 px-4 pb-2 pt-1 sm:-mx-6 sm:px-6">
        {comics.map((c) => <ComicTile key={c.id} comic={c} resume={resume} eager={eager} className="w-[38vw] max-w-[10.5rem] shrink-0" />)}
    </div>
);
