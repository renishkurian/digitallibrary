import { Head, useForm } from '@inertiajs/react';
import { AuthForm } from '@/Layouts/AuthLayout';
import { TextField } from '@/Components/ui';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    return (
        <>
            <Head title="Confirm it is you" />
            <AuthForm title="Confirm it is you" intro="Enter your password to continue." onSubmit={(e) => { e.preventDefault(); post(route('password.confirm'), { onFinish: () => reset() }); }}>
                <TextField label="Password" type="password" autoComplete="current-password" required autoFocus value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password} />
                <button className="btn btn-primary w-full" disabled={processing}>Continue</button>
            </AuthForm>
        </>
    );
}
