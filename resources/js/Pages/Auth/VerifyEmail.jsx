import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AuthForm } from '@/Layouts/AuthLayout';

export default function VerifyEmail() {
    const { flash } = usePage().props;
    const { post, processing } = useForm({});

    return (
        <>
            <Head title="Check your email" />
            <AuthForm title="Check your email" intro="We sent you a link to confirm your address. Open it to finish setting up." status={flash.status === 'verification-link-sent' ? 'A new link is on its way.' : null} onSubmit={(e) => { e.preventDefault(); post(route('verification.send')); }}>
                <button className="btn btn-primary w-full" disabled={processing}>Send it again</button>
            </AuthForm>
            <p className="mt-6 text-center"><Link href={route('logout')} method="post" as="button" className="font-semibold underline underline-offset-4">Sign out</Link></p>
        </>
    );
}
