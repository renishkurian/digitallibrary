import { useCallback, useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import toast, { Toaster } from 'react-hot-toast';
import { BarChart3, BookOpen, CalendarDays, Dices, Home, LayoutDashboard, Library, ListChecks, LogIn, LogOut, Menu, Search, UserRound } from 'lucide-react';
import ActionSheet from '@/Components/ActionSheet';
import SearchOverlay from '@/Components/SearchOverlay';
import { ConfirmHost, Sheet } from '@/Components/ui';
import { cx } from '@/lib/util';

const STATUS = { 'profile-updated': 'Profile saved', 'password-updated': 'Password changed' };

const is = (path, url) => (path === '/' ? url === '/' : url === path || url.startsWith(`${path}/`));

export default function AppLayout({ children }) {
    const { props, url: full } = usePage();
    const { auth, flash } = props;
    const user = auth?.user;
    const url = full.split(/[?#]/)[0];
    const [searching, setSearching] = useState(false);
    const [menu, setMenu] = useState(false);
    const closeSearch = useCallback(() => setSearching(false), []);

    useEffect(() => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error, { duration: 6000 });
        if (flash?.warning) toast(flash.warning, { duration: 6000 });
        if (flash?.status) toast.success(STATUS[flash.status] ?? flash.status);
    }, [flash]);

    useEffect(() => router.on('start', () => setMenu(false)), []);

    useEffect(() => {
        const onKey = (e) => {
            const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || document.querySelector('dialog[open], [data-reader]');
            if ((e.key === '/' && !typing) || (e.key === 'k' && (e.ctrlKey || e.metaKey) && !document.querySelector('[data-reader]'))) { e.preventDefault(); setSearching(true); }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const main = [
        { href: '/', label: 'Home', icon: Home },
        { href: '/library', label: 'Library', icon: BookOpen },
        { href: '/shelves', label: 'Shelves', icon: Library },
        { href: '/calendar', label: 'Calendar', icon: CalendarDays },
    ];
    const more = [
        { href: '/calendar', label: 'Calendar', icon: CalendarDays, phone: true },
        user && { href: '/lists', label: 'Your lists', icon: ListChecks },
        user && { href: '/reading-stats', label: 'Reading stats', icon: BarChart3 },
        { href: '/random', label: 'Surprise me', icon: Dices },
        user && { href: '/profile', label: 'Profile and theme', icon: UserRound },
        user?.is_admin && { href: '/dashboard', label: 'Manage library', icon: LayoutDashboard },
    ].filter(Boolean);
    const inMore = more.some((m) => is(m.href, url)) || url.startsWith('/admin');
    const tab = 'flex h-full min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[13px] font-semibold';

    const pill = (on) => cx('flex h-7 w-14 items-center justify-center rounded-full', on && 'bg-brand text-brand-ink');

    return (
        <>
            <a href="#main" className="btn btn-primary fixed left-2 top-2 z-50 -translate-y-20 focus:translate-y-0">Skip to content</a>

            <header className="sticky top-0 z-30 border-b border-line bg-page pt-[env(safe-area-inset-top)]">
                <div className="mx-auto flex h-14 max-w-[88rem] items-center gap-2 px-4 sm:h-16 sm:px-6">
                    <Link href="/" className="display mr-auto flex min-h-11 items-center gap-2 text-xl md:mr-4">
                        <img src="/icon.svg" alt="" className="h-8 w-8" />ComicVault
                    </Link>
                    <nav aria-label="Main" className="mr-auto hidden md:flex">
                        {main.map((n) => (
                            <Link key={n.href} href={n.href} aria-current={is(n.href, url) ? 'page' : undefined} className={cx('flex min-h-11 items-center rounded-lg px-3 font-semibold', is(n.href, url) ? 'text-ink underline decoration-brand decoration-4 underline-offset-8' : 'text-muted hover:text-ink')}>{n.label}</Link>
                        ))}
                    </nav>
                    <button type="button" onClick={() => setSearching(true)} className="hidden min-h-11 items-center gap-2 rounded-lg border border-line bg-surface px-3 text-muted hover:border-muted md:flex lg:w-64">
                        <Search size={18} /><span className="flex-1 text-left">Search</span><kbd className="hidden rounded bg-sunk px-1.5 font-sans text-sm lg:block">/</kbd>
                    </button>
                    {!user && <Link href="/login" className="btn btn-primary">Sign in</Link>}
                    <button type="button" className="btn-icon hidden md:inline-flex" onClick={() => setMenu(true)} aria-label="Menu"><Menu size={22} /></button>
                </div>
            </header>

            <main id="main" tabIndex={-1} className="mx-auto max-w-[88rem] px-4 pb-[calc(var(--tabbar)+2rem)] pt-5 outline-none sm:px-6 sm:pt-8 md:pb-16">{children}</main>

            <nav aria-label="Main" className="fixed inset-x-0 bottom-0 z-30 flex h-[var(--tabbar)] border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] md:hidden">
                {main.slice(0, 3).map(({ href, label, icon: Icon }) => (
                    <Link key={href} href={href} className={tab} aria-current={is(href, url) ? 'page' : undefined}><span className={pill(is(href, url))}><Icon size={21} /></span>{label}</Link>
                ))}
                <button type="button" className={tab} onClick={() => setSearching(true)}><span className={pill(false)}><Search size={21} /></span>Search</button>
                <button type="button" className={tab} onClick={() => setMenu(true)}><span className={pill(inMore)}><Menu size={21} /></span>More</button>
            </nav>

            <Sheet open={menu} onClose={() => setMenu(false)} title={user ? user.name : 'Menu'}>
                <nav aria-label="More" className="-m-1">
                    {more.map(({ href, label, icon: Icon, phone }) => (
                        <Link key={href} href={href} className={cx('flex min-h-12 items-center gap-3 rounded-lg px-3 text-base font-medium hover:bg-sunk', phone && 'md:hidden', is(href, url) && 'bg-sunk')}><Icon size={20} className="text-muted" />{label}</Link>
                    ))}
                    {user
                        ? <button type="button" onClick={() => router.post(route('logout'))} className="mt-1 flex min-h-12 w-full items-center gap-3 rounded-lg border-t border-line px-3 text-base font-medium hover:bg-sunk"><LogOut size={20} className="text-muted" />Sign out</button>
                        : <Link href="/login" className="flex min-h-12 items-center gap-3 rounded-lg px-3 text-base font-medium hover:bg-sunk"><LogIn size={20} className="text-muted" />Sign in</Link>}
                </nav>
            </Sheet>
            <SearchOverlay open={searching} onClose={closeSearch} />
            <ActionSheet />
            <ConfirmHost />
            <Toasts />
        </>
    );
}

export const Toasts = () => (
    <Toaster position="top-center" containerStyle={{ top: 'calc(4.5rem + env(safe-area-inset-top))' }} toastOptions={{ style: { background: 'rgb(var(--ink))', color: 'rgb(var(--page))', fontWeight: 500, borderRadius: 10 } }} />
);
