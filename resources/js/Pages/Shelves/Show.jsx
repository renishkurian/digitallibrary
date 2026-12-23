import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, CalendarDays, ChevronLeft } from 'lucide-react';
import ComicGrid from '@/Components/ComicGrid';
import ShelfCard from '@/Components/ShelfCard';
import { Empty, PageTitle } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Show({ shelf, children, comics, sort }) {
    return (
        <>
            <Head title={shelf.name} />
            <Link href={shelf.parent ? route('shelves.show', shelf.parent.id) : route('shelves.index')} className="-ml-1 mb-1 inline-flex min-h-11 items-center gap-1 font-semibold text-muted hover:text-ink"><ChevronLeft size={18} />{shelf.parent?.name ?? 'Shelves'}</Link>
            <PageTitle title={shelf.name} sub={[plural(shelf.count, 'comic'), shelf.description].filter(Boolean).join('. ')}>
                <Link href={route('comics.calendar', { shelf: shelf.id })} className="btn btn-plain"><CalendarDays size={18} />Calendar</Link>
                <select className="field w-auto" aria-label="Sort comics" value={sort} onChange={(e) => router.get(route('shelves.show', shelf.id), { sort: e.target.value }, { preserveState: true, preserveScroll: true, replace: true })}>
                    <option value="newest">Newest first</option><option value="oldest">Oldest first</option>
                </select>
            </PageTitle>
            {children.length > 0 && <div className="mb-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{children.map((c) => <ShelfCard key={c.id} shelf={c} />)}</div>}
            {comics.data.length ? <ComicGrid comics={comics} /> : <Empty icon={BookOpen} title="No comics on this shelf yet" />}
        </>
    );
}
