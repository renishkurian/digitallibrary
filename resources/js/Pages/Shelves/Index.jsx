import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { Library } from 'lucide-react';
import ShelfCard from '@/Components/ShelfCard';
import { Empty, PageTitle } from '@/Components/ui';
import { plural } from '@/lib/util';

const SORTS = {
    name: (a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }),
    latest: (a, b) => (b.latest || '').localeCompare(a.latest || ''),
    count: (a, b) => b.count - a.count,
};

export default function Index({ shelves }) {
    const [q, setQ] = useState('');
    const [sort, setSort] = useState('name');
    const shown = shelves.filter((s) => s.name.toLowerCase().includes(q.trim().toLowerCase())).sort(SORTS[sort]);

    return (
        <>
            <Head title="Shelves" />
            <PageTitle title="Shelves" sub={plural(shelves.length, 'shelf', 'shelves')}>
                <input type="search" className="field w-auto min-w-0 flex-1 sm:w-64" placeholder="Find a shelf" aria-label="Find a shelf" value={q} onChange={(e) => setQ(e.target.value)} />
                <select className="field w-auto" aria-label="Sort shelves" value={sort} onChange={(e) => setSort(e.target.value)}>
                    <option value="name">A to Z</option><option value="latest">Newest issue</option><option value="count">Most comics</option>
                </select>
            </PageTitle>
            {shown.length
                ? <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{shown.map((s) => <ShelfCard key={s.id} shelf={s} />)}</div>
                : <Empty icon={Library} title={q ? 'No shelf by that name' : 'No shelves yet'} />}
        </>
    );
}
