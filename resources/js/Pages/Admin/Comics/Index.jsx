import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Check, Copy, Eye, EyeOff, ImageIcon, MoreVertical, Pencil, RotateCcw, SearchX, Share2, Sparkles, Trash2, Upload } from 'lucide-react';
import { shareLink } from '@/Components/ActionSheet';
import Cover from '@/Components/Cover';
import EditComic from '@/Components/Admin/EditComic';
import ShareEditor from '@/Components/ShareEditor';
import SyncButton from '@/Components/SyncButton';
import UploadComics from '@/Components/Admin/UploadComics';
import { confirmAction, Empty, PageTitle, Pager, Sheet, Tag } from '@/Components/ui';
import { cx, fmtDate, fmtSize, plural } from '@/lib/util';

const TABS = [['all', 'All', {}], ['pending', 'Pending', { approval: 'pending' }], ['public', 'Public', { visibility: 'public' }], ['hidden', 'Hidden', { visibility: 'hidden' }], ['trash', 'Trash', { approval: 'trash' }]];
const stay = { preserveScroll: true, preserveState: true };

export default function Index({ comics, editing, counts, ai_enabled: ai, shelves, categories, users, roles, filters }) {
    const [picked, setPicked] = useState([]);
    const [menu, setMenu] = useState(null);
    const [editId, setEditId] = useState(editing?.id ?? null);
    const [shareId, setShareId] = useState(null);
    const [uploading, setUploading] = useState(false);
    const [shelving, setShelving] = useState(false);
    const [q, setQ] = useState(filters.q || '');
    const typed = useRef(false);

    const rows = comics.data;
    const find = (id) => rows.find((c) => c.id === id) ?? (editing?.id === id ? editing : null);
    const editComic = find(editId);
    const tab = filters.approval !== 'all' ? filters.approval : filters.visibility;
    const trash = tab === 'trash';

    // Selections never carry over to rows that are no longer on screen.
    useEffect(() => setPicked((p) => p.filter((id) => rows.some((c) => c.id === id))), [rows]);

    const visit = (patch) => {
        typed.current = false;
        const f = { q, shelf: filters.shelf, no_cover: filters.no_cover ? 1 : '', approval: filters.approval, visibility: filters.visibility, ...patch };
        router.get(route('admin.comics.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v && v !== 'all')), { ...stay, replace: true });
    };
    useEffect(() => {
        if (!typed.current) return;
        const t = setTimeout(() => visit({}), 350);
        return () => clearTimeout(t);
    }, [q]);

    const bulk = (name, data = {}, method = 'post') => {
        const body = { ids: picked, ...data };
        const done = { ...stay, onSuccess: () => { setPicked([]); setShelving(false); } };
        method === 'delete' ? router.delete(route(name), { ...done, data: body }) : router.post(route(name), body, done);
    };
    const bulkAsk = async (ask, ...args) => { if (await confirmAction(ask)) bulk(...args); };
    const n = plural(picked.length, 'comic');

    const act = (method, name, id) => { setMenu(null); router[method](route(name, id), ...(method === 'delete' ? [stay] : [{}, stay])); };
    const actAsk = async (ask, ...args) => { setMenu(null); if (await confirmAction(ask)) act(...args); };

    const menuItems = !menu ? [] : trash ? [
        [RotateCcw, 'Restore', () => act('post', 'admin.comics.restore', menu.id)],
        [Trash2, 'Delete permanently', () => actAsk({ title: 'Delete permanently?', body: `“${menu.title}” and its PDF will be removed from the disk. This cannot be undone.`, action: 'Delete permanently', danger: true }, 'delete', 'admin.comics.force-delete', menu.id), true],
    ] : [
        [Pencil, 'Edit details', () => { setEditId(menu.id); setMenu(null); }],
        !menu.is_approved && [Check, 'Approve', () => act('post', 'admin.comics.approve', menu.id)],
        [menu.is_hidden ? Eye : EyeOff, menu.is_hidden ? 'Show to readers' : 'Hide from readers', () => act('post', 'admin.comics.toggle-visibility', menu.id)],
        [Share2, 'Choose who can see it', () => { setShareId(menu.id); setMenu(null); }],
        [Copy, 'Share public link', () => { shareLink(menu.title, menu.share_url); setMenu(null); }],
        [ImageIcon, 'Make the cover again', () => act('post', 'admin.comics.regenerate-thumbnail', menu.id)],
        ai && [Sparkles, 'Write AI summary', () => act('post', 'admin.comics.generate-ai', menu.id)],
        [Trash2, 'Move to trash', () => act('delete', 'admin.comics.destroy', menu.id), true],
    ].filter(Boolean);
    const shareComic = find(shareId);

    return (
        <>
            <Head title="Manage comics" />
            <PageTitle title="Comics" sub={plural(comics.total, 'comic')}>
                <SyncButton />
                <button type="button" className="btn btn-primary" onClick={() => setUploading(true)}><Upload size={18} />Upload</button>
            </PageTitle>

            <div className="rail -mx-4 mb-3 !gap-2 px-4 sm:mx-0 sm:px-0" role="group" aria-label="Show">
                {TABS.map(([id, label, f]) => <button key={id} type="button" aria-pressed={tab === id} onClick={() => visit({ approval: '', visibility: '', ...f })} className={cx('chip', tab === id && 'chip-on')}>{label} <span className="opacity-75">{counts[id].toLocaleString('en-IN')}</span></button>)}
            </div>
            <div className="mb-4 flex flex-wrap gap-2">
                <input type="search" className="field min-w-0 basis-full sm:flex-1 sm:basis-0" placeholder="Title or file name" aria-label="Search comics" value={q} onChange={(e) => { typed.current = true; setQ(e.target.value); }} />
                <select className="field min-w-0 flex-1 sm:w-52 sm:flex-none" aria-label="Shelf" value={filters.shelf || ''} onChange={(e) => visit({ shelf: e.target.value })}><option value="">Every shelf</option>{shelves.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select>
                <button type="button" aria-pressed={filters.no_cover} className={cx('chip min-h-11 rounded-lg', filters.no_cover && 'chip-on')} onClick={() => visit({ no_cover: filters.no_cover ? '' : 1 })}>No cover</button>
            </div>

            {rows.length > 0 && (
                <div className="mb-2 flex min-h-11 flex-wrap items-center justify-between gap-2">
                    <label className="flex min-h-11 items-center gap-3 pl-3"><input type="checkbox" className="check" checked={picked.length === rows.length} onChange={(e) => setPicked(e.target.checked ? rows.map((c) => c.id) : [])} />Select all on this page</label>
                    {tab === 'pending' && <button type="button" className="btn btn-plain" onClick={async () => { if (await confirmAction({ title: 'Approve everything?', body: `${plural(counts.pending, 'comic')} will be visible to readers.`, action: 'Approve all' })) router.post(route('admin.comics.approve-all-pending'), {}, stay); }}>Approve all {counts.pending}</button>}
                    {ai && tab === 'all' && <button type="button" className="btn btn-quiet text-muted" onClick={async () => { if (await confirmAction({ title: 'Summarise the whole library?', body: 'Every comic without a summary is queued for AI. This can take many hours and may cost money with a paid provider.', action: 'Queue them all' })) router.post(route('admin.comics.auto-tag-all-pending'), {}, stay); }}><Sparkles size={18} />Summarise all</button>}
                </div>
            )}

            {rows.length ? (
                <ul className="panel divide-y divide-line overflow-hidden">
                    {rows.map((c) => (
                        <li key={c.id} className={cx('flex items-center gap-3 p-2.5 pr-1 sm:p-3', picked.includes(c.id) && 'bg-brand/15')}>
                            <label className="flex h-11 w-7 shrink-0 items-center justify-center"><input type="checkbox" className="check" aria-label={`Select ${c.title}`} checked={picked.includes(c.id)} onChange={() => setPicked((p) => (p.includes(c.id) ? p.filter((x) => x !== c.id) : [...p, c.id]))} /></label>
                            <div className="aspect-[3/4] w-12 shrink-0 overflow-hidden rounded"><Cover comic={{ ...c, shelf: c.shelves[0]?.name }} /></div>
                            <button type="button" className="min-w-0 flex-1 self-stretch text-left" onClick={() => (trash ? setMenu(c) : setEditId(c.id))}>
                                <span className="line-clamp-2 font-semibold leading-snug">{c.title}</span>
                                <span className="block truncate text-sm text-muted">{[c.shelves.map((s) => s.name).join(', ') || 'No shelf', fmtDate(c.date), fmtSize(c.file_size)].filter(Boolean).join(' · ')}</span>
                                <span className="mt-1 flex flex-wrap gap-1 empty:hidden">
                                    {!c.is_approved && <Tag tone="accent">Pending</Tag>}{c.is_hidden && <Tag>Hidden</Tag>}{c.is_personal && <Tag>Personal</Tag>}{c.ai_summary && <Tag tone="ok">Summary</Tag>}{c.shared_with.length + c.shared_roles.length > 0 && <Tag>Shared</Tag>}
                                </span>
                            </button>
                            {!trash && <Link href={route('comics.show', c.public_id)} className="btn-icon hidden sm:inline-flex" aria-label={`Open ${c.title}`}><BookOpen size={18} /></Link>}
                            <button type="button" className="btn-icon" onClick={() => setMenu(c)} aria-label={`Actions for ${c.title}`}><MoreVertical size={18} /></button>
                        </li>
                    ))}
                </ul>
            ) : <Empty icon={SearchX} title={trash ? 'The trash is empty' : 'No comics here'} />}
            <Pager page={comics} />

            {picked.length > 0 && (
                <div role="region" aria-label="Selected comics" className="sticky bottom-[calc(var(--tabbar)+0.5rem)] z-20 mt-4 rounded-xl bg-ink p-2 text-page shadow-lg md:bottom-4">
                    <div className="rail items-center !gap-1 [&_button]:min-h-11 [&_button]:shrink-0 [&_button]:rounded-lg [&_button]:px-3 [&_button]:font-semibold [&_button:hover]:bg-page/15">
                        <span className="shrink-0 whitespace-nowrap px-2 font-bold">{picked.length} selected</span>
                        {trash ? <>
                            <button type="button" onClick={() => bulk('admin.comics.bulk-restore')}>Restore</button>
                            <button type="button" onClick={() => bulkAsk({ title: `Delete ${n} permanently?`, body: 'The PDFs are removed from the disk. This cannot be undone.', action: 'Delete permanently', danger: true }, 'admin.comics.bulk-force-delete', {}, 'delete')}>Delete permanently</button>
                        </> : <>
                            <button type="button" onClick={() => bulk('admin.comics.bulk-approve')}>Approve</button>
                            <button type="button" onClick={() => setShelving(true)}>Shelf</button>
                            <button type="button" onClick={() => bulk('admin.comics.bulk-visibility', { hidden: false })}>Show</button>
                            <button type="button" onClick={() => bulk('admin.comics.bulk-visibility', { hidden: true })}>Hide</button>
                            {ai && <button type="button" onClick={() => bulk('admin.comics.bulk-generate-ai')}>Summarise</button>}
                            <button type="button" onClick={() => bulkAsk({ title: `Move ${n} to the trash?`, body: 'You can restore them later.', action: 'Move to trash', danger: true }, 'admin.comics.bulk-trash')}>Trash</button>
                        </>}
                        <button type="button" onClick={() => setPicked([])}>Cancel</button>
                    </div>
                </div>
            )}

            <Sheet open={!!menu} onClose={() => setMenu(null)} title={menu?.title}>
                {menuItems.map(([Icon, label, run, danger]) => <button key={label} type="button" onClick={run} className={cx('flex min-h-12 w-full items-center gap-3 rounded-lg px-2 text-left font-medium hover:bg-sunk', danger && 'text-accent')}><Icon size={20} />{label}</button>)}
            </Sheet>
            <Sheet open={!!shareComic} onClose={() => setShareId(null)} title="Who can see it">
                {shareComic && <ShareEditor item={shareComic} people={shareComic.shared_with} roles={shareComic.shared_roles} users={users} allRoles={roles} routes={['admin.comics.share', 'admin.comics.revoke-share', 'admin.comics.share-role', 'admin.comics.revoke-role-share']} />}
            </Sheet>
            <Sheet open={shelving} onClose={() => setShelving(false)} title={`Put ${n} on a shelf`}><ShelfPicker shelves={shelves} onPick={(shelf_id, action) => bulk('admin.comics.bulk-shelves', { shelf_id, action })} /></Sheet>
            <Sheet wide open={!!editComic} onClose={() => setEditId(null)} title="Edit comic">
                {editComic && <EditComic key={editComic.id} comic={editComic} shelves={shelves} categories={categories} onDone={() => setEditId(null)} />}
            </Sheet>
            <UploadComics open={uploading} onClose={() => setUploading(false)} shelves={shelves} ai={ai} />
        </>
    );
}

function ShelfPicker({ shelves, onPick }) {
    const [q, setQ] = useState('');
    const [id, setId] = useState('');
    const shown = useMemo(() => shelves.filter((s) => s.name.toLowerCase().includes(q.toLowerCase())), [q, shelves]);
    return (
        <div className="space-y-4">
            <input type="search" className="field" placeholder="Find a shelf" aria-label="Find a shelf" value={q} onChange={(e) => setQ(e.target.value)} />
            <div className="max-h-64 overflow-y-auto rounded-lg border border-line p-1" role="radiogroup" aria-label="Shelf">
                {shown.map((s) => <label key={s.id} className="flex min-h-11 cursor-pointer items-center gap-3 rounded px-2 hover:bg-sunk"><input type="radio" name="shelf" className="check" checked={id === s.id} onChange={() => setId(s.id)} />{s.name}</label>)}
            </div>
            <div className="grid grid-cols-2 gap-2">
                <button type="button" className="btn btn-plain" disabled={!id} onClick={() => onPick(id, 'set')}>Move here</button>
                <button type="button" className="btn btn-primary" disabled={!id} onClick={() => onPick(id, 'add')}>Add here too</button>
            </div>
        </div>
    );
}
