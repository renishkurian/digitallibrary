import { useEffect, useRef } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { cx } from '@/lib/util';

const LINKS = [
    ['/dashboard', 'Overview'], ['/admin/comics', 'Comics'], ['/admin/duplicates', 'Duplicates'], ['/admin/shelves', 'Shelves'],
    ['/admin/categories', 'Categories'], ['/admin/users', 'Users'], ['/admin/roles', 'Roles'], ['/admin/settings', 'Settings'],
    ['/admin/ai-playground', 'Assistant'], ['/admin/ai-logs', 'AI usage'], ['/admin/logs', 'Activity'],
];

export default function AdminLayout({ children }) {
    const url = usePage().url.split(/[?#]/)[0];
    const active = useRef(null);

    // Scroll only the strip, never the page.
    useEffect(() => {
        const el = active.current;
        if (el) el.parentElement.scrollLeft = el.offsetLeft - el.parentElement.clientWidth / 2 + el.clientWidth / 2;
    }, [url]);

    return (
        <div className="lg:flex lg:gap-10">
            <nav aria-label="Manage library" className="rail relative -mx-4 mb-6 !gap-1 px-4 sm:-mx-6 sm:px-6 lg:sticky lg:top-24 lg:mx-0 lg:w-44 lg:shrink-0 lg:flex-col lg:self-start lg:px-0">
                {LINKS.map(([href, label]) => {
                    const on = url === href;
                    return <Link key={href} ref={on ? active : null} href={href} aria-current={on ? 'page' : undefined} className={cx('flex min-h-11 shrink-0 items-center rounded-lg px-3 font-semibold', on ? 'bg-ink text-page' : 'text-muted hover:bg-sunk hover:text-ink')}>{label}</Link>;
                })}
            </nav>
            <div className="min-w-0 flex-1">{children}</div>
        </div>
    );
}
