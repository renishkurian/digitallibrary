import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { confirmAction, PageTitle, Sheet } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Index({ roles, permissions }) {
    const [role, setRole] = useState(null);
    const [picked, setPicked] = useState([]);
    const { data, setData, post, processing, errors, reset } = useForm({ name: '' });

    const destroy = async (r) => {
        if (await confirmAction({ title: `Delete the ${r.name} role?`, body: 'People with this role lose whatever was shared with it.', action: 'Delete role', danger: true })) router.delete(route('admin.roles.destroy', r.id), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Manage roles" />
            <PageTitle title="Roles" sub="Share comics and categories with everyone who has a role." />
            <form className="mb-6 max-w-xl" onSubmit={(e) => { e.preventDefault(); post(route('admin.roles.store'), { preserveScroll: true, onSuccess: () => reset() }); }}>
                <div className="flex gap-2"><input className="field" required aria-label="New role name" placeholder="New role name" value={data.name} onChange={(e) => setData('name', e.target.value)} /><button className="btn btn-primary" disabled={processing}>Add role</button></div>
                {errors.name && <p className="mt-1.5 text-sm font-medium text-accent">{errors.name}</p>}
            </form>
            <ul className="panel divide-y divide-line">
                {roles.map((r) => (
                    <li key={r.id} className="flex min-h-14 items-center gap-2 py-1 pl-4 pr-1">
                        <span className="min-w-0 flex-1"><span className="font-semibold">{r.name}</span>{permissions.length > 0 && <span className="block text-[15px] text-muted">{plural(r.permissions.length, 'permission')}</span>}</span>
                        {permissions.length > 0 && <button type="button" className="btn btn-quiet" onClick={() => { setRole(r); setPicked(r.permissions.map((p) => p.name)); }}>Permissions</button>}
                        {r.name !== 'admin' && <button type="button" className="btn-icon text-accent" onClick={() => destroy(r)} aria-label={`Delete ${r.name}`}><Trash2 size={18} /></button>}
                    </li>
                ))}
            </ul>
            <Sheet open={!!role} onClose={() => setRole(null)} title={`Permissions for ${role?.name}`} footer={<button type="button" className="btn btn-primary" onClick={() => router.put(route('admin.roles.update', role.id), { permissions: picked }, { preserveScroll: true, preserveState: true, onSuccess: () => setRole(null) })}>Save permissions</button>}>
                {permissions.map((p) => <label key={p.id} className="flex min-h-11 items-center gap-3"><input type="checkbox" className="check" checked={picked.includes(p.name)} onChange={() => setPicked((s) => (s.includes(p.name) ? s.filter((x) => x !== p.name) : [...s, p.name]))} />{p.name}</label>)}
            </Sheet>
        </>
    );
}
