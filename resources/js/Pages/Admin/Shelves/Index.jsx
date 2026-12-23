import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ExternalLink, Library, Plus, Trash2 } from 'lucide-react';
import { confirmAction, Empty, Field, PageTitle, Sheet, Tag, TextField, Toggle } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Index({ shelves }) {
    const [editing, setEditing] = useState(null); // null, 'new' or a shelf
    const [q, setQ] = useState('');
    const shown = shelves.filter((s) => s.label.toLowerCase().includes(q.trim().toLowerCase()));

    return (
        <>
            <Head title="Manage shelves" />
            <PageTitle title="Shelves" sub={plural(shelves.length, 'shelf', 'shelves')}><button type="button" className="btn btn-primary" onClick={() => setEditing('new')}><Plus size={18} />New shelf</button></PageTitle>
            <input type="search" className="field mb-4" placeholder="Find a shelf" aria-label="Find a shelf" value={q} onChange={(e) => setQ(e.target.value)} />
            {shown.length ? (
                <ul className="panel divide-y divide-line overflow-hidden">
                    {shown.map((s) => (
                        <li key={s.id} className="flex items-center gap-1 pr-1 hover:bg-sunk">
                            <button type="button" onClick={() => setEditing(s)} className="flex min-h-14 min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-0.5 py-2 text-left" style={{ paddingLeft: `${1 + (q ? 0 : Math.min(s.depth, 4)) * 1.25}rem` }}>
                                <span className="font-semibold">{s.label}</span><span className="text-[15px] text-muted">{plural(s.comics_count, 'comic')}</span>
                                {s.concealed && <Tag>{s.is_hidden ? 'Hidden' : 'Hidden by parent'}</Tag>}{!s.is_common && <Tag>{s.owner ? `Only ${s.owner}` : 'Private'}</Tag>}
                            </button>
                            <Link href={s.concealed ? route('admin.comics.index', { shelf: s.id }) : route('shelves.show', s.public_id)} className="btn-icon" aria-label={`Open ${s.label}`}><ExternalLink size={18} /></Link>
                        </li>
                    ))}
                </ul>
            ) : <Empty icon={Library} title="No shelves here" />}
            <Sheet open={!!editing} onClose={() => setEditing(null)} title={editing === 'new' ? 'New shelf' : 'Edit shelf'}>
                {editing && <ShelfForm key={editing.id ?? 'new'} shelf={editing === 'new' ? null : editing} shelves={shelves} onDone={() => setEditing(null)} />}
            </Sheet>
        </>
    );
}

function ShelfForm({ shelf, shelves, onDone }) {
    const { data, setData, post, processing, errors, transform } = useForm({ name: shelf?.name || '', description: shelf?.description || '', parent_id: shelf?.parent_id || '', is_hidden: shelf?.is_hidden ?? false, is_common: shelf?.is_common ?? true, cover_image: null });
    // The list is depth-first, so everything deeper right after a shelf is inside it.
    const at = shelf ? shelves.findIndex((s) => s.id === shelf.id) : -1;
    const inside = new Set(shelf ? [shelf.id] : []);
    for (let i = at + 1; shelf && i < shelves.length && shelves[i].depth > shelves[at].depth; i++) inside.add(shelves[i].id);

    const save = (e) => {
        e.preventDefault();
        transform((d) => ({ ...d, is_hidden: d.is_hidden ? 1 : 0, is_common: d.is_common ? 1 : 0 }));
        post(shelf ? route('admin.shelves.update', shelf.id) : route('admin.shelves.store'), { preserveScroll: true, onSuccess: onDone });
    };
    const destroy = async () => {
        const kids = inside.size - 1;
        if (await confirmAction({ title: `Delete “${shelf.label}”?`, body: `The comics stay in the library.${kids ? ` ${plural(kids, 'shelf', 'shelves')} inside it will move to the top level.` : ''}`, action: 'Delete shelf', danger: true })) router.delete(route('admin.shelves.destroy', shelf.id), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={save} className="space-y-5">
            <TextField label="Name" required maxLength={255} value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} />
            <Field label="Inside" error={errors.parent_id}>{(a) => <select {...a} className="field" value={data.parent_id} onChange={(e) => setData('parent_id', e.target.value)}><option value="">Top level</option>{shelves.filter((s) => !inside.has(s.id)).map((s) => <option key={s.id} value={s.id}>{'\u2003'.repeat(s.depth)}{s.label}</option>)}</select>}</Field>
            <Field label="Description" error={errors.description}>{(a) => <textarea {...a} rows={3} className="field" value={data.description} onChange={(e) => setData('description', e.target.value)} />}</Field>
            <Field label="Cover" hint="Leave empty to use the newest issue" error={errors.cover_image}>{(a) => <input {...a} type="file" accept="image/*" className="field" onChange={(e) => setData('cover_image', e.target.files[0] ?? null)} />}</Field>
            <div>
                <Toggle label="Visible to everyone" hint="Off: only the owner sees it" checked={data.is_common} onChange={(v) => setData('is_common', v)} />
                <Toggle label="Hidden" hint="Nobody sees this shelf, the shelves inside it, or comics that are only there" checked={data.is_hidden} onChange={(v) => setData('is_hidden', v)} />
            </div>
            <div className="flex gap-2">
                {shelf && <button type="button" className="btn btn-plain text-accent" onClick={destroy}><Trash2 size={18} />Delete</button>}
                <button className="btn btn-primary flex-1" disabled={processing}>{shelf ? 'Save shelf' : 'Create shelf'}</button>
            </div>
        </form>
    );
}
