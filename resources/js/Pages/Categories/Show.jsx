import { Head, Link } from '@inertiajs/react';
import { BookOpen, ChevronRight } from 'lucide-react';
import ComicGrid from '@/Components/ComicGrid';
import { Empty, PageTitle } from '@/Components/ui';

export default function Show({ category, comics, breadcrumbs }) {
    return (
        <>
            <Head title={category.name} />
            {breadcrumbs.length > 1 && (
                <nav aria-label="Breadcrumb" className="mb-1 flex flex-wrap items-center gap-1 text-muted">
                    {breadcrumbs.slice(0, -1).map((b) => <span key={b.slug} className="flex items-center gap-1"><Link href={route('categories.show', b.slug)} className="inline-flex min-h-11 items-center font-semibold hover:text-ink">{b.name}</Link><ChevronRight size={16} /></span>)}
                </nav>
            )}
            <PageTitle title={category.name} sub={category.description} />
            {comics.data.length ? <ComicGrid comics={comics} /> : <Empty icon={BookOpen} title="Nothing in this category yet" />}
        </>
    );
}
