import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ChevronLeft, ListChecks, Pencil, Trash2, X } from 'lucide-react';
import ComicTile from '@/Components/ComicTile';
import Cover from '@/Components/Cover';
import { confirmAction, Empty, PageTitle } from '@/Components/ui';
import { fmtDate, plural } from '@/lib/util';

export default function Show({ list, comics }) {
    const [editing, setEditing] = useState(false);
    const [items, setItems] = useState(comics);
    const [name, setName] = useState(list.name);
    const builtIn = list.name === 'Read later';
    useEffect(() => setItems(comics), [comics]);

    const move = (i, by) => {
        const next = [...items];
        [next[i], next[i + by]] = [next[i + by], next[i]];
        setItems(next);
        router.post(route('lists.reorder', list.id), { order: next.map((c) => c.id) }, { preserveScroll: true, preserveState: true });
    };
    const remove = (c) => router.delete(route('lists.detach', [list.id, c.id]), { preserveScroll: true, preserveState: true });
    const done = () => {
        setEditing(false);
        if (!builtIn && name.trim() && name.trim() !== list.name) router.patch(route('lists.update', list.id), { name: name.trim() }, { preserveState: true });
    };
    const destroy = async () => {
        if (await confirmAction({ title: `Delete “${list.name}”?`, body: 'The comics stay in the library. Only the list goes away.', action: 'Delete list', danger: true })) router.delete(route('lists.destroy', list.id));
    };

    return (
        <>
            <Head title={list.name} />
            <Link href={route('lists.index')} className="-ml-1 mb-1 inline-flex min-h-11 items-center gap-1 font-semibold text-muted hover:text-ink"><ChevronLeft size={18} />Your lists</Link>
            <PageTitle title={list.name} sub={plural(items.length, 'comic')}>
                {editing
                    ? <button type="button" className="btn btn-primary" onClick={done}>Done</button>
                    : <button type="button" className="btn btn-plain" onClick={() => { setName(list.name); setEditing(true); }}><Pencil size={18} />Edit list</button>}
            </PageTitle>

            {editing ? (
                <div className="max-w-2xl">
                    {!builtIn && (
                        <div className="mb-5 flex gap-2">
                            <input className="field" aria-label="List name" maxLength={120} value={name} onChange={(e) => setName(e.target.value)} />
                            <button type="button" className="btn btn-plain text-accent" onClick={destroy}><Trash2 size={18} />Delete</button>
                        </div>
                    )}
                    <ol className="panel divide-y divide-line">
                        {items.map((c, i) => (
                            <li key={c.id} className="flex items-center gap-3 p-2">
                                <div className="aspect-[3/4] w-11 shrink-0 overflow-hidden rounded"><Cover comic={c} /></div>
                                <div className="min-w-0 flex-1"><p className="line-clamp-2 font-semibold leading-snug">{c.title}</p><p className="truncate text-sm text-muted">{fmtDate(c.date)}</p></div>
                                <div className="flex shrink-0 [&>*]:w-10">
                                    <button type="button" className="btn-icon" disabled={i === 0} onClick={() => move(i, -1)} aria-label={`Move ${c.title} up`}><ArrowUp size={18} /></button>
                                    <button type="button" className="btn-icon" disabled={i === items.length - 1} onClick={() => move(i, 1)} aria-label={`Move ${c.title} down`}><ArrowDown size={18} /></button>
                                    <button type="button" className="btn-icon" onClick={() => remove(c)} aria-label={`Remove ${c.title}`}><X size={18} /></button>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>
            ) : items.length ? <div className="cover-grid">{items.map((c) => <ComicTile key={c.id} comic={c} />)}</div>
                : <Empty icon={ListChecks} title="This list is empty" action={<Link href={route('comics.index')} className="btn btn-primary">Browse the library</Link>}>Use the menu on any comic to add it here.</Empty>}
        </>
    );
}
