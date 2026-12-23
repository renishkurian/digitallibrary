import { Head, Link, useForm } from '@inertiajs/react';
import { AuthForm } from '@/Layouts/AuthLayout';
import { TextField } from '@/Components/ui';

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '', password: '', password_confirmation: '' });
    const bind = (k) => ({ value: data[k], onChange: (e) => setData(k, e.target.value), error: errors[k], required: true });

    return (
        <>
            <Head title="Create an account" />
            <AuthForm title="Create an account" onSubmit={(e) => { e.preventDefault(); post(route('register'), { onFinish: () => reset('password', 'password_confirmation') }); }}>
                <TextField label="Name" autoComplete="name" autoFocus {...bind('name')} />
                <TextField label="Email" type="email" autoComplete="username" autoCapitalize="none" {...bind('email')} />
                <TextField label="Password" type="password" autoComplete="new-password" hint="At least 8 characters" {...bind('password')} />
                <TextField label="Password again" type="password" autoComplete="new-password" {...bind('password_confirmation')} />
                <button className="btn btn-primary w-full" disabled={processing}>Create account</button>
            </AuthForm>
            <p className="mt-6 text-center text-muted">Already have one? <Link href={route('login')} className="inline-flex min-h-11 items-center font-semibold text-ink underline underline-offset-4">Sign in</Link></p>
        </>
    );
}
