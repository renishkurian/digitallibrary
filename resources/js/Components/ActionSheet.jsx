import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import toast from 'react-hot-toast';
import { Bookmark, BookOpen, Check, CheckCheck, Library, ListPlus, Pencil, Plus, Share2 } from 'lucide-react';
import { Sheet } from '@/Components/ui';
import Cover from '@/Components/Cover';
import { cx, fmtDate, fmtSize } from '@/lib/util';

let show = null;
export const openActions = (comic) => show?.(comic);

export async function shareLink(title, url) {
    try {
        if (navigator.share) return await navigator.share({ title, url });
        if (!navigator.clipboard) throw new Error('no clipboard');
        await navigator.clipboard.writeText(url);
        toast.success('Link copied');
    } catch (e) {
        if (e.name === 'AbortError') return;
        window.prompt('Copy this link', url); // plain-http sites have no clipboard access
    }
}

const Row = ({ icon: Icon, children, on, ...props }) => {
    const Tag = props.href ? Link : 'button';
    return (
        <Tag {...(props.href ? {} : { type: 'button', 'aria-pressed': on })} {...props} className="flex min-h-12 w-full items-center gap-3 rounded-lg px-2 text-left text-base font-medium hover:bg-sunk">
            <Icon size={20} className="shrink-0 text-muted" aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate">{children}</span>
            {on && <Check size={20} strokeWidth={3} className="text-ok" aria-hidden="true" />}
        </Tag>
    );
};

/** Everything you can do with one comic, from any tile. */
export default function ActionSheet() {
    const user = usePage().props.auth.user;
    const [comic, setComic] = useState(null);
    const [info, setInfo] = useState(null);
    const [newList, setNewList] = useState('');
    const changed = useRef(false);

    useEffect(() => {
        show = (c) => {
            setComic(c); setInfo(null); setNewList(''); changed.current = false;
            axios.get(route('comics.quick', c.id)).then((r) => setInfo(r.data))
                .catch(() => { toast.error('Could not load this comic'); setComic(null); });
        };
        return () => { show = null; };
    }, []);

    useEffect(() => router.on('start', () => setComic(null)), []);

    const close = () => {
        setComic(null);
        if (changed.current) router.reload({ preserveScroll: true });
    };

    const act = async (fn) => {
        try { await fn(); changed.current = true; } catch { toast.error('That did not work. Please try again.'); }
    };
    const patch = (p) => setInfo((i) => ({ ...i, ...p }));

    const toggleList = (l) => act(async () => {
        await (l.has ? axios.delete(route('lists.detach', [l.id, comic.id])) : axios.post(route('lists.attach', l.id), { comic_id: comic.id }));
        setInfo((i) => ({ ...i, lists: i.lists.map((x) => (x.id === l.id ? { ...x, has: !l.has } : x)) }));
    });

    const createList = (e) => {
        e.preventDefault();
        if (!newList.trim()) return;
        act(async () => {
            const { data } = await axios.post(route('lists.store'), { name: newList.trim() });
            await axios.post(route('lists.attach', data.id), { comic_id: comic.id });
            setInfo((i) => ({ ...i, lists: [...i.lists.filter((x) => x.id !== data.id), { ...data, has: true }] }));
            setNewList('');
        });
    };

    const done = info?.progress?.finished;

    return (
        <Sheet open={!!comic} onClose={close} title="Comic actions">
            {comic && (
                <>
                    <div className="mb-4 flex gap-4">
                        <div className="aspect-[3/4] w-20 shrink-0 overflow-hidden rounded-md"><Cover comic={comic} /></div>
                        <div className="min-w-0">
                            <p className="line-clamp-3 text-lg font-bold leading-snug">{comic.title}</p>
                            <p className="mt-1 text-[15px] text-muted">{[comic.shelf, fmtDate(comic.date), fmtSize(comic.size)].filter(Boolean).join(' · ')}</p>
                        </div>
                    </div>
                    {!info ? <p className="py-8 text-center text-muted">Loading…</p> : (
                        <>
                            {info.summary && <p className="mb-3 line-clamp-4 text-[15px] text-muted">{info.summary}</p>}
                            <Row icon={BookOpen} href={`${route('comics.show', comic.id)}#read`}>{info.progress && !done ? `Continue from page ${info.progress.page}` : 'Read now'}</Row>
                            {user && <>
                                <Row icon={Bookmark} on={info.saved} onClick={() => act(async () => patch((await axios.post(route('comics.save', comic.id))).data))}>Read later</Row>
                                <Row icon={CheckCheck} on={!!done} onClick={() => act(async () => {
                                    const { data } = await axios.post(route('comics.toggle-read', comic.id));
                                    patch({ progress: data.finished ? { page: info.pages || 1, percent: 100, finished: true } : null });
                                })}>{done ? 'Finished' : 'Mark as finished'}</Row>
                            </>}
                            <Row icon={Share2} onClick={() => shareLink(info.title, info.shareUrl)}>Share the PDF</Row>
                            {info.shelfId && <Row icon={Library} href={route('shelves.show', info.shelfId)}>More from {info.shelf}</Row>}
                            {info.editId && <Row icon={Pencil} href={route('admin.comics.index', { edit: comic.id })}>Edit details</Row>}

                            {user && (
                                <div className="mt-3 border-t border-line pt-3">
                                    <h3 className="px-2 pb-1 text-[15px] font-bold">Your lists</h3>
                                    {info.lists.map((l) => <Row key={l.id} icon={ListPlus} on={l.has} onClick={() => toggleList(l)}>{l.name}</Row>)}
                                    <form onSubmit={createList} className="mt-1 flex gap-2 px-2">
                                        <input className="field" placeholder="New list" aria-label="New list name" maxLength={120} value={newList} onChange={(e) => setNewList(e.target.value)} />
                                        <button className="btn btn-plain px-3" aria-label="Create list and add comic" disabled={!newList.trim()}><Plus size={20} /></button>
                                    </form>
                                </div>
                            )}
                            {info.personalShelves.some((s) => !s.has) && (
                                <div className="mt-3 border-t border-line pt-3">
                                    <h3 className="px-2 pb-1 text-[15px] font-bold">Add to a shelf</h3>
                                    <div className={cx(info.personalShelves.length > 6 && 'max-h-60 overflow-y-auto')}>
                                        {info.personalShelves.filter((s) => !s.has).map((s) => (
                                            <Row key={s.id} icon={Library} onClick={() => act(async () => {
                                                await axios.post(route('comics.add-to-shelf', comic.id), { shelf_id: s.id });
                                                setInfo((i) => ({ ...i, personalShelves: i.personalShelves.map((x) => (x.id === s.id ? { ...x, has: true } : x)) }));
                                                toast.success(`Added to ${s.name}`);
                                            })}>{s.name}</Row>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </>
            )}
        </Sheet>
    );
}
