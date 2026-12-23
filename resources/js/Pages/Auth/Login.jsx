import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AuthForm } from '@/Layouts/AuthLayout';
import { TextField } from '@/Components/ui';

export default function Login({ canRegister }) {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors, reset } = useForm({ email: '', password: '', remember: true });

    return (
        <>
            <Head title="Sign in" />
            <AuthForm title="Sign in" status={flash.status} onSubmit={(e) => { e.preventDefault(); post(route('login'), { onFinish: () => reset('password') }); }}>
                <TextField label="Email" type="email" autoComplete="username" required autoFocus value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} />
                <TextField label="Password" type="password" autoComplete="current-password" required value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password} />
                <div className="flex flex-wrap items-center justify-between gap-x-4">
                    <label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" className="check" checked={data.remember} onChange={(e) => setData('remember', e.target.checked)} />Stay signed in</label>
                    <Link href={route('password.request')} className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Forgot password?</Link>
                </div>
                <button className="btn btn-primary w-full" disabled={processing}>Sign in</button>
            </AuthForm>
            <p className="mt-6 text-center text-muted">
                {canRegister && <>New here? <Link href={route('register')} className="inline-flex min-h-11 items-center font-semibold text-ink underline underline-offset-4">Create an account</Link> or </>}
                <Link href="/" className="inline-flex min-h-11 items-center font-semibold text-ink underline underline-offset-4">{canRegister ? 'browse as a guest' : 'Browse as a guest'}</Link>
            </p>
        </>
    );
}
