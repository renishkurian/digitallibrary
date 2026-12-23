import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, TriangleAlert } from 'lucide-react';
import Cover from '@/Components/Cover';
import DayBars from '@/Components/DayBars';
import { PageTitle, Tag } from '@/Components/ui';
import SyncButton from '@/Components/SyncButton';
import { fmtSize, plural } from '@/lib/util';

const when = (s) => (s ? new Date(s.replace(' ', 'T')).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : 'Never');

export default function Dashboard({ stats, attention, system, activity, recent, popular }) {
    const todo = [
        [attention.pending, 'waiting for approval', { approval: 'pending' }], [attention.noCover, 'without a cover', { no_cover: 1 }],
        [attention.hidden, 'hidden from readers', { visibility: 'hidden' }], [attention.trash, 'in the trash', { approval: 'trash' }],
    ].filter(([n]) => n > 0);
    const health = [
        ['Library folder', system.library, system.library ? 'Readable' : 'Cannot be read. Is the drive connected?'],
        ['Disk space', !system.diskFree || system.diskFree > 5e9, system.diskFree ? `${fmtSize(system.diskFree)} free of ${fmtSize(system.diskTotal)}` : 'Unknown'],
        ['Background jobs', !system.failed, `${system.queued ?? 0} waiting, ${system.failed ?? 0} failed`],
        ['Last sync', system.syncStatus !== 'error', system.syncStatus === 'running' ? 'Running now' : system.syncStatus === 'error' ? 'Failed' : when(system.lastSync)],
        ['AI summaries', true, system.aiEnabled ? 'On' : 'Off'],
    ];

    return (
        <>
            <Head title="Overview" />
            <PageTitle title="Overview"><SyncButton /></PageTitle>
            <dl className="mb-6 grid grid-cols-2 gap-x-6 gap-y-5 border-y border-line py-5 xl:grid-cols-4">
                {[[stats.comics.toLocaleString('en-IN'), 'comics'], [stats.shelves, 'shelves'], [stats.users, 'people'], [fmtSize(stats.bytes) || '0 MB', 'of PDFs']].map(([n, l]) => <div key={l} className="flex flex-col-reverse justify-end"><dt className="mt-1 text-muted">{l}</dt><dd className="display text-[clamp(1.5rem,6vw,2.25rem)]">{n}</dd></div>)}
            </dl>
            <div className="grid gap-4 xl:grid-cols-2">
                <section className="panel min-w-0 p-4 sm:p-6">
                    <h2 className="mb-2 text-lg font-bold">Needs attention</h2>
                    {todo.length ? <ul className="divide-y divide-line">{todo.map(([n, l, q]) => <li key={l}><Link href={route('admin.comics.index', q)} className="flex min-h-12 items-center justify-between gap-3 hover:underline"><span><b>{n.toLocaleString('en-IN')}</b> {l}</span><span className="font-semibold text-muted">Review</span></Link></li>)}</ul> : <p className="text-muted">All clear.</p>}
                </section>
                <section className="panel min-w-0 p-4 sm:p-6">
                    <h2 className="mb-2 text-lg font-bold">System</h2>
                    <ul className="divide-y divide-line">{health.map(([l, good, text]) => <li key={l} className="flex min-h-12 items-center gap-3 py-2">{good ? <CheckCircle2 size={20} className="shrink-0 text-ok" aria-label="Fine" /> : <TriangleAlert size={20} className="shrink-0 text-accent" aria-label="Problem" />}<span className="font-semibold">{l}</span><span className="ml-auto text-right text-muted">{text}</span></li>)}</ul>
                </section>
                <section className="panel min-w-0 p-4 sm:p-6"><h2 className="mb-2 text-lg font-bold">Everyone’s reading time</h2><DayBars days={activity} label="Reading time per day, all readers" /></section>
                <section className="panel min-w-0 p-4 sm:p-6">
                    <h2 className="mb-2 text-lg font-bold">Most read</h2>
                    {popular.length ? <ol className="divide-y divide-line">{popular.map((c) => <Row key={c.id} comic={c} side={plural(c.readers, 'reader')} />)}</ol> : <p className="text-muted">Nobody has opened a comic yet.</p>}
                </section>
                <section className="panel min-w-0 p-4 sm:p-6 xl:col-span-2">
                    <h2 className="mb-2 text-lg font-bold">Just added</h2>
                    <ul className="divide-y divide-line xl:grid xl:grid-cols-2 xl:gap-x-10">{recent.map((c) => <Row key={c.key} comic={c} side={<>{!c.approved && <Tag tone="accent">Pending</Tag>} {c.added}</>} />)}</ul>
                </section>
            </div>
        </>
    );
}

const Row = ({ comic, side }) => (
    <li><Link href={route('comics.show', comic.id)} className="flex items-center gap-3 py-2 hover:underline">
        <span className="block aspect-[3/4] w-10 shrink-0 overflow-hidden rounded"><Cover comic={comic} /></span>
        <span className="min-w-0 flex-1"><span className="line-clamp-1 font-semibold">{comic.title}</span><span className="block truncate text-sm text-muted">{comic.shelf || 'No shelf'}</span></span>
        <span className="shrink-0 text-right text-sm text-muted">{side}</span>
    </Link></li>
);
