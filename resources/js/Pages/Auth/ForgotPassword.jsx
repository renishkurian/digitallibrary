import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AuthForm } from '@/Layouts/AuthLayout';
import { TextField } from '@/Components/ui';

export default function ForgotPassword() {
    const { flash } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    return (
        <>
            <Head title="Reset password" />
            <AuthForm title="Reset password" intro="Enter your email and we will send you a link to choose a new one." status={flash.status} onSubmit={(e) => { e.preventDefault(); post(route('password.email')); }}>
                <TextField label="Email" type="email" autoComplete="username" required autoFocus value={data.email} onChange={(e) => setData('email', e.target.value)} error={errors.email} />
                <button className="btn btn-primary w-full" disabled={processing}>Send the link</button>
            </AuthForm>
            <p className="mt-6 text-center"><Link href={route('login')} className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Back to sign in</Link></p>
        </>
    );
}
