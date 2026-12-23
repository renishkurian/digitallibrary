import { Head, useForm } from '@inertiajs/react';
import { AuthForm } from '@/Layouts/AuthLayout';
import { TextField } from '@/Components/ui';

export default function ResetPassword({ token, email }) {
    const { data, setData, post, processing, errors, reset } = useForm({ token, email: email || '', password: '', password_confirmation: '' });
    const bind = (k) => ({ value: data[k], onChange: (e) => setData(k, e.target.value), error: errors[k], required: true });

    return (
        <>
            <Head title="Choose a new password" />
            <AuthForm title="Choose a new password" onSubmit={(e) => { e.preventDefault(); post(route('password.store'), { onFinish: () => reset('password', 'password_confirmation') }); }}>
                <TextField label="Email" type="email" autoComplete="username" {...bind('email')} />
                <TextField label="New password" type="password" autoComplete="new-password" autoFocus hint="At least 8 characters" {...bind('password')} />
                <TextField label="New password again" type="password" autoComplete="new-password" {...bind('password_confirmation')} />
                <button className="btn btn-primary w-full" disabled={processing}>Save password</button>
            </AuthForm>
        </>
    );
}
