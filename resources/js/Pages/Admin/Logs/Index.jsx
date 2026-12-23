import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { ScrollText } from 'lucide-react';
import { Empty, PageTitle, Pager, Tag } from '@/Components/ui';
import { plural } from '@/lib/util';

const TONE = { error: 'accent', warning: 'brand', success: 'ok' };

export default function Index({ logs, filters }) {
    const [q, setQ] = useState(filters.q || '');
    const go = (level) => router.get(route('admin.logs.index'), Object.fromEntries(Object.entries({ q, level }).filter(([, v]) => v)), { preserveState: true });

    return (
        <>
            <Head title="Activity" />
            <PageTitle title="Activity" sub={plural(logs.total, 'entry', 'entries')} />
            <form className="mb-4 flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); go(filters.level); }}>
                <input type="search" className="field min-w-0 basis-full sm:flex-1 sm:basis-0" placeholder="Search messages" aria-label="Search messages" value={q} onChange={(e) => setQ(e.target.value)} />
                <select className="field min-w-0 flex-1 sm:w-40 sm:flex-none" aria-label="Level" value={filters.level || ''} onChange={(e) => go(e.target.value)}><option value="">Every level</option>{['info', 'warning', 'error'].map((l) => <option key={l}>{l}</option>)}</select>
                <button className="btn btn-plain">Search</button>
            </form>
            {logs.data.length ? (
                <ul className="panel divide-y divide-line">
                    {logs.data.map((l) => (
                        <li key={l.id} className="p-3 sm:px-4">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1"><Tag tone={TONE[l.level]}>{l.level}</Tag><time className="text-sm text-muted">{new Date(l.created_at).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' })}</time></div>
                            <p className="mt-1">{l.message}</p>
                            {l.context && Object.keys(l.context).length > 0 && <details><summary className="inline-flex min-h-11 cursor-pointer items-center text-[15px] font-semibold text-muted">Details</summary><pre className="overflow-x-auto rounded-lg bg-sunk p-3 text-sm">{JSON.stringify(l.context, null, 2)}</pre></details>}
                        </li>
                    ))}
                </ul>
            ) : <Empty icon={ScrollText} title="Nothing logged" />}
            <Pager page={logs} />
        </>
    );
}
