import { useEffect } from 'react';
import { Link, usePage } from '@inertiajs/react';
import toast from 'react-hot-toast';
import { Toasts } from '@/Layouts/AppLayout';

export default function AuthLayout({ children }) {
    const { flash } = usePage().props;
    useEffect(() => {
        if (flash?.error) toast.error(flash.error);
        if (flash?.success) toast.success(flash.success);
    }, [flash]);

    return (
        <main className="flex min-h-dvh flex-col items-center px-4 pb-10 pt-[max(2.5rem,env(safe-area-inset-top))] sm:justify-center">
            <Link href="/" className="display mb-8 flex items-center gap-2.5 text-2xl"><img src="/icon.svg" alt="" className="h-10 w-10" />ComicVault</Link>
            <div className="w-full max-w-sm">{children}</div>
            <Toasts />
        </main>
    );
}

/** Heading, optional notice, and the form fields in one consistent column. */
export function AuthForm({ title, intro, status, onSubmit, children }) {
    return (
        <form onSubmit={onSubmit} className="space-y-5">
            <div>
                <h1 className="display text-3xl">{title}</h1>
                {intro && <p className="mt-2 text-muted">{intro}</p>}
            </div>
            {status && <p role="status" className="rounded-lg bg-ok/15 px-3 py-2.5 font-medium text-ok">{status}</p>}
            {children}
        </form>
    );
}
