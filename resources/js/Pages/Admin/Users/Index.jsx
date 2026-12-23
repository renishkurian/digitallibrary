import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { confirmAction, Field, PageTitle, Pager, Sheet, Tag, TextField } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Index({ users, roles }) {
    const [id, setId] = useState(null);
    const user = users.data.find((u) => u.id === id);

    return (
        <>
            <Head title="Manage users" />
            <PageTitle title="Users" sub={plural(users.total, 'person', 'people')} />
            <ul className="panel divide-y divide-line overflow-hidden">
                {users.data.map((u) => (
                    <li key={u.id}><button type="button" onClick={() => setId(u.id)} className="flex w-full items-center gap-3 p-3 text-left hover:bg-sunk sm:p-4">
                        <span aria-hidden="true" className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sunk text-lg font-bold">{[...u.name][0]?.toUpperCase()}</span>
                        <span className="min-w-0 flex-1"><span className="flex flex-wrap items-center gap-x-2"><span className="font-semibold">{u.name}</span>{u.is_admin ? <Tag tone="brand">admin</Tag> : u.roles.map((r) => <Tag key={r}>{r}</Tag>)}</span><span className="block truncate text-[15px] text-muted">{u.email}</span><span className="block text-sm text-muted sm:hidden">{plural(u.read_comics_count, 'comic')} opened</span></span>
                        <span className="hidden shrink-0 text-right text-[15px] text-muted sm:block">{plural(u.read_comics_count, 'comic')} opened<br />{u.last_login_at ? `Signed in ${u.last_login_at}` : `Joined ${u.created_at ?? ''}`}</span>
                    </button></li>
                ))}
            </ul>
            <Pager page={users} />
            <Sheet open={!!user} onClose={() => setId(null)} title="Edit user">{user && <UserForm key={user.id} user={user} roles={roles} onDone={() => setId(null)} />}</Sheet>
        </>
    );
}

function UserForm({ user, roles, onDone }) {
    const me = usePage().props.auth.user.id === user.id;
    const form = useForm({ name: user.name, email: user.email, password: '', password_confirmation: '' });
    const bind = (k) => ({ value: form.data[k], onChange: (e) => form.setData(k, e.target.value), error: form.errors[k] });
    const role = user.is_admin ? 'admin' : user.roles[0] || '';
    const destroy = async () => {
        if (await confirmAction({ title: `Delete ${user.name}?`, body: 'Their lists, bookmarks and reading history are removed for good.', action: 'Delete user', danger: true })) router.delete(route('admin.users.destroy', user.id), { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <div className="space-y-6">
            <Field label="Role" hint={me ? 'You cannot change your own role.' : 'Saved as soon as you choose it.'}>{(a) => <select {...a} className="field" value={role} disabled={me} onChange={(e) => router.post(route('admin.users.role', user.id), { role: e.target.value }, { preserveScroll: true, preserveState: true })}>{!role && <option value="">No role</option>}{roles.map((r) => <option key={r}>{r}</option>)}</select>}</Field>
            <form className="space-y-5 border-t border-line pt-5" onSubmit={(e) => { e.preventDefault(); form.post(route('admin.users.update', user.id), { preserveScroll: true, onSuccess: onDone }); }}>
                <TextField label="Name" required {...bind('name')} />
                <TextField label="Email" type="email" required {...bind('email')} />
                <TextField label="New password" type="password" autoComplete="new-password" hint="Leave empty to keep the current one" {...bind('password')} />
                {form.data.password && <TextField label="New password again" type="password" autoComplete="new-password" required {...bind('password_confirmation')} />}
                <div className="flex gap-2">
                    {!me && <button type="button" className="btn btn-plain text-accent" onClick={destroy}><Trash2 size={18} />Delete</button>}
                    <button className="btn btn-primary flex-1" disabled={form.processing}>Save user</button>
                </div>
            </form>
        </div>
    );
}
