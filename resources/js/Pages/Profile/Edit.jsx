import { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { PageTitle, Sheet, TextField } from '@/Components/ui';
import { cx, savedTheme, setTheme } from '@/lib/util';

const Card = ({ title, children }) => <section className="panel p-4 sm:p-6"><h2 className="mb-4 text-lg font-bold">{title}</h2>{children}</section>;

export default function Edit({ dailyGoal }) {
    const { user } = usePage().props.auth;
    const [theme, setT] = useState(savedTheme);
    const [deleting, setDeleting] = useState(false);
    const me = useForm({ name: user.name, email: user.email });
    const goal = useForm({ daily_goal_minutes: dailyGoal });
    const pass = useForm({ current_password: '', password: '', password_confirmation: '' });
    const gone = useForm({ password: '' });
    const bind = (form, k) => ({ value: form.data[k], onChange: (e) => form.setData(k, e.target.value), error: form.errors[k] });
    const opts = { preserveScroll: true };

    return (
        <>
            <Head title="Profile" />
            <PageTitle title="Profile" />
            <div className="grid max-w-5xl gap-4 lg:grid-cols-2 lg:items-start">
                <Card title="Theme">
                    <div className="grid grid-cols-3 gap-2" role="group" aria-label="Theme">
                        {[['system', 'Automatic'], ['light', 'Light'], ['dark', 'Dark']].map(([v, l]) => <button key={v} type="button" aria-pressed={theme === v} onClick={() => { setTheme(v); setT(v); }} className={cx('btn px-2', theme === v ? 'btn-primary' : 'btn-plain')}>{l}</button>)}
                    </div>
                </Card>
                <Card title="Daily goal">
                    <form className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); goal.put(route('profile.goal'), opts); }}>
                        <TextField className="flex-1" label="Minutes a day" type="number" inputMode="numeric" min="5" max="240" required {...bind(goal, 'daily_goal_minutes')} />
                        <button className="btn btn-primary" disabled={goal.processing}>Save</button>
                    </form>
                </Card>
                <Card title="Your details">
                    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); me.patch(route('profile.update'), opts); }}>
                        <TextField label="Name" autoComplete="name" required {...bind(me, 'name')} />
                        <TextField label="Email" type="email" autoComplete="email" required {...bind(me, 'email')} />
                        <button className="btn btn-primary" disabled={me.processing}>Save details</button>
                    </form>
                </Card>
                <Card title="Password">
                    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); pass.put(route('password.update'), { ...opts, errorBag: 'updatePassword', onSuccess: () => pass.reset() }); }}>
                        <TextField label="Current password" type="password" autoComplete="current-password" required {...bind(pass, 'current_password')} />
                        <TextField label="New password" type="password" autoComplete="new-password" required {...bind(pass, 'password')} />
                        <TextField label="New password again" type="password" autoComplete="new-password" required {...bind(pass, 'password_confirmation')} />
                        <button className="btn btn-primary" disabled={pass.processing}>Change password</button>
                    </form>
                </Card>
                <Card title="Delete account">
                    <p className="mb-4 text-muted">This removes your lists, bookmarks and reading history for good.</p>
                    <button type="button" className="btn btn-plain text-accent" onClick={() => setDeleting(true)}>Delete my account</button>
                </Card>
            </div>
            <Sheet open={deleting} onClose={() => { setDeleting(false); gone.reset(); gone.clearErrors(); }} title="Delete your account?">
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); gone.delete(route('profile.destroy'), { ...opts, errorBag: 'userDeletion' }); }}>
                    <p className="text-muted">This cannot be undone. Enter your password to confirm.</p>
                    <TextField label="Password" type="password" autoComplete="current-password" required {...bind(gone, 'password')} />
                    <button className="btn btn-danger w-full" disabled={gone.processing}>Delete my account</button>
                </form>
            </Sheet>
        </>
    );
}
