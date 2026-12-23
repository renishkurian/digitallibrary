import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { CopyCheck } from 'lucide-react';
import Cover from '@/Components/Cover';
import { confirmAction, Empty, PageTitle, Pager, Tag } from '@/Components/ui';
import { cx, plural } from '@/lib/util';

const stay = { preserveScroll: true, preserveState: true };

export default function Duplicates({ paginatedData: { data: groups, meta }, filters }) {
    const [q, setQ] = useState(filters.q || '');
    const [picked, setPicked] = useState([]);
    const all = groups.flatMap((g) => g.items);
    useEffect(() => setPicked((p) => p.filter((id) => all.some((c) => c.id === id))), [groups]);

    const flip = (id) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
    const suggest = () => setPicked(groups.flatMap((g) => g.items.filter((c) => c.id !== g.suggested_keep_id).map((c) => c.id)));
    // Guards against losing every copy of something.
    const wiped = groups.filter((g) => g.items.every((c) => picked.includes(c.id))).length;
    const warn = wiped ? ` Careful: ${plural(wiped, 'group')} would lose every copy.` : '';
    const n = plural(picked.length, 'comic');

    const trash = async () => {
        if (await confirmAction({ title: `Move ${n} to the trash?`, body: `You can restore them later.${warn}`, action: 'Move to trash', danger: !!wiped })) router.post(route('admin.duplicates.bulk-trash'), { ids: picked }, stay);
    };
    const destroy = async () => {
        if (await confirmAction({ title: `Delete ${n} permanently?`, body: `The PDFs are removed from the disk. This cannot be undone.${warn}`, action: 'Delete permanently', danger: true })) router.delete(route('admin.duplicates.bulk-delete'), { ...stay, data: { ids: picked } });
    };

    return (
        <>
            <Head title="Duplicates" />
            <PageTitle title="Duplicates" sub={`${plural(meta.total, 'group')} with matching covers and page counts. Check before deleting.`} />
            <form className="mb-5 flex gap-2" onSubmit={(e) => { e.preventDefault(); router.get(route('admin.duplicates.index'), q ? { q } : {}, stay); }}>
                <input type="search" className="field" placeholder="Title or file name" aria-label="Search duplicates" value={q} onChange={(e) => setQ(e.target.value)} />
                <button className="btn btn-plain">Search</button>
            </form>
            {groups.length > 0 && <button type="button" className="btn btn-plain mb-4" onClick={suggest}>Select all but the smallest copies</button>}
            {!groups.length && <Empty icon={CopyCheck} title="No duplicates found" />}
            <div className="space-y-4">
                {groups.map((g) => (
                    <section key={g.items[0].id} className="panel overflow-hidden" aria-label={`${g.count} copies of ${g.items[0].title}`}>
                        <ul className="divide-y divide-line">
                            {g.items.map((c) => (
                                <li key={c.id} className={cx('flex items-center gap-3 p-3', picked.includes(c.id) && 'bg-accent/10')}>
                                    <label className="flex h-11 w-7 shrink-0 items-center justify-center"><input type="checkbox" className="check" aria-label={`Select ${c.filename}`} checked={picked.includes(c.id)} onChange={() => flip(c.id)} /></label>
                                    <Link href={route('comics.show', c.public_id)} className="flex min-w-0 flex-1 items-center gap-3">
                                        <span className="block aspect-[3/4] w-14 shrink-0 overflow-hidden rounded"><Cover comic={c} /></span>
                                        <span className="min-w-0"><span className="line-clamp-2 font-semibold leading-snug">{c.title}</span><span className="line-clamp-2 text-sm text-muted">{c.path}</span><span className="mt-1 flex flex-wrap items-center gap-1.5 text-sm"><Tag>{c.size}</Tag>{c.id === g.suggested_keep_id && <Tag tone="ok">Smallest, suggested to keep</Tag>}<span className="text-muted">{c.shelf}</span></span></span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
            <Pager page={meta} />
            {picked.length > 0 && (
                <div role="region" aria-label="Selected copies" className="sticky bottom-[calc(var(--tabbar)+0.5rem)] z-20 mt-4 flex flex-wrap items-center gap-1 rounded-xl bg-ink p-2 text-page shadow-lg md:bottom-4 [&_button]:min-h-11 [&_button]:rounded-lg [&_button]:px-3 [&_button]:font-semibold">
                    <span className="mr-auto px-2 font-bold">{picked.length} selected</span>
                    <button type="button" onClick={() => setPicked([])}>Cancel</button><button type="button" onClick={destroy}>Delete</button><button type="button" className="bg-brand text-brand-ink" onClick={trash}>Trash</button>
                </div>
            )}
        </>
    );
}
