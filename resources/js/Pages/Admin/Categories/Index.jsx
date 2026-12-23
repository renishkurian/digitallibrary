import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Plus, Share2, Tags, Trash2 } from 'lucide-react';
import ShareEditor from '@/Components/ShareEditor';
import { confirmAction, Empty, Field, PageTitle, Sheet, Tag, TextField, Toggle } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Index({ categories, parentCategories, users, roles }) {
    const [editing, setEditing] = useState(null);
    const [shareId, setShareId] = useState(null);
    const sharing = categories.find((c) => c.id === shareId);
    const top = categories.filter((c) => !c.parent_id);
    const ordered = top.flatMap((p) => [p, ...categories.filter((c) => c.parent_id === p.id)]);
    const rows = [...ordered, ...categories.filter((c) => !ordered.includes(c))];

    return (
        <>
            <Head title="Manage categories" />
            <PageTitle title="Categories" sub="Group comics by theme and share a whole group at once."><button type="button" className="btn btn-primary" onClick={() => setEditing('new')}><Plus size={18} />New category</button></PageTitle>
            {rows.length ? (
                <ul className="panel divide-y divide-line overflow-hidden">
                    {rows.map((c) => (
                        <li key={c.id} className="flex items-center gap-1 pr-1 hover:bg-sunk">
                            <button type="button" onClick={() => setEditing(c)} className={`flex min-h-14 min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-0.5 py-2 text-left ${c.parent_id ? 'pl-9' : 'pl-4'}`}>
                                <span className="font-semibold">{c.name}</span><span className="text-[15px] text-muted">{plural(c.comics_count, 'comic')}</span>{!c.is_common && <Tag>Private</Tag>}{c.shared_users.length + c.shared_roles.length > 0 && <Tag>Shared</Tag>}
                            </button>
                            <button type="button" className="btn-icon" onClick={() => setShareId(c.id)} aria-label={`Share ${c.name}`}><Share2 size={18} /></button>
                        </li>
                    ))}
                </ul>
            ) : <Empty icon={Tags} title="No categories yet" />}
            <Sheet open={!!editing} onClose={() => setEditing(null)} title={editing === 'new' ? 'New category' : 'Edit category'}>
                {editing && <CategoryForm key={editing.id ?? 'new'} category={editing === 'new' ? null : editing} parents={parentCategories} onDone={() => setEditing(null)} />}
            </Sheet>
            <Sheet open={!!sharing} onClose={() => setShareId(null)} title={`Share ${sharing?.name ?? ''}`}>
                {sharing && <ShareEditor item={sharing} people={sharing.shared_users} roles={sharing.shared_roles} users={users} allRoles={roles} routes={['admin.categories.share-user', 'admin.categories.revoke-user-share', 'admin.categories.share-role', 'admin.categories.revoke-role-share']} />}
            </Sheet>
        </>
    );
}

function CategoryForm({ category, parents, onDone }) {
    const { data, setData, post, processing, errors } = useForm({ name: category?.name || '', parent_id: category?.parent_id || '', description: category?.description || '', is_common: !!(category?.is_common ?? true) });
    const save = (e) => { e.preventDefault(); post(category ? route('admin.categories.update', category.id) : route('admin.categories.store'), { preserveScroll: true, onSuccess: onDone }); };
    const destroy = async () => {
        if (await confirmAction({ title: `Delete “${category.name}”?`, body: 'Its subcategories may be deleted too. The comics stay in the library.', action: 'Delete category', danger: true })) router.delete(route('admin.categories.destroy', category.id), { preserveScroll: true, onSuccess: onDone });
    };
    return (
        <form onSubmit={save} className="space-y-5">
            <TextField label="Name" required maxLength={255} value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} />
            <Field label="Inside" error={errors.parent_id}>{(a) => <select {...a} className="field" value={data.parent_id} onChange={(e) => setData('parent_id', e.target.value)}><option value="">Top level</option>{parents.filter((p) => p.id !== category?.id).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select>}</Field>
            <Field label="Description" error={errors.description}>{(a) => <textarea {...a} rows={3} className="field" value={data.description} onChange={(e) => setData('description', e.target.value)} />}</Field>
            <Toggle label="Visible to everyone" checked={data.is_common} onChange={(v) => setData('is_common', v)} />
            <div className="flex gap-2">
                {category && <button type="button" className="btn btn-plain text-accent" onClick={destroy}><Trash2 size={18} />Delete</button>}
                <button className="btn btn-primary flex-1" disabled={processing}>{category ? 'Save category' : 'Create category'}</button>
            </div>
        </form>
    );
}
