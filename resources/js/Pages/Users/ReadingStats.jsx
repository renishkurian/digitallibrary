import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { BarChart3 } from 'lucide-react';
import Cover from '@/Components/Cover';
import DayBars from '@/Components/DayBars';
import { Empty, PageTitle, Section, Tag } from '@/Components/ui';
import { cx, fmtDate, fmtTime, plural } from '@/lib/util';

export default function ReadingStats({ days, streak, goal, totals, shelves, history }) {
    const [span, setSpan] = useState(14);
    const all = Object.entries(days).map(([date, seconds]) => ({ date, seconds }));
    const top = Math.max(...shelves.map((s) => s.seconds), 1);
    const numbers = [
        [streak, streak === 1 ? 'day in a row' : 'days in a row'], [fmtTime(totals.seconds), 'spent reading'],
        [totals.finished.toLocaleString('en-IN'), `finished of ${totals.opened} opened`], [totals.pages.toLocaleString('en-IN'), 'pages turned'],
    ];

    return (
        <>
            <Head title="Reading stats" />
            <PageTitle title="Reading stats"><Link href={route('profile.edit')} className="btn btn-plain">Goal: {goal} min a day</Link></PageTitle>
            <dl className="mb-6 grid grid-cols-2 gap-x-6 gap-y-5 border-y border-line py-5 lg:grid-cols-4">
                {numbers.map(([n, l]) => <div key={l} className="flex flex-col-reverse justify-end"><dt className="mt-1 text-muted">{l}</dt><dd className="display text-[clamp(1.5rem,6vw,2.25rem)]">{n}</dd></div>)}
            </dl>

            {!history.length ? <Empty icon={BarChart3} title="Nothing to count yet" action={<Link href={route('comics.index')} className="btn btn-primary">Find something to read</Link>}>Open a comic and your reading time shows up here.</Empty> : (
                <>
                    <div className="mb-10 grid gap-4 lg:grid-cols-[3fr_2fr]">
                        <section className="panel min-w-0 p-4 sm:p-6">
                            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-lg font-bold">Time per day</h2>
                                <div className="flex gap-1.5" role="group" aria-label="Period">{[[14, '2 weeks'], [28, '4 weeks'], [84, '12 weeks']].map(([n, l]) => <button key={n} type="button" aria-pressed={span === n} onClick={() => setSpan(n)} className={cx('chip px-3', span === n && 'chip-on')}>{l}</button>)}</div>
                            </div>
                            <DayBars key={span} days={all.slice(-span)} goal={goal} label="Reading time per day" />
                        </section>
                        <section className="panel min-w-0 p-4 sm:p-6">
                            <h2 className="mb-4 text-lg font-bold">Most-read shelves</h2>
                            <ul className="space-y-4">
                                {shelves.map((s) => (
                                    <li key={s.name}>
                                        <div className="mb-1 flex justify-between gap-3"><span className="min-w-0 truncate font-semibold">{s.name}</span><span className="shrink-0 text-muted">{fmtTime(s.seconds)}, {plural(s.count, 'comic')}</span></div>
                                        <div className="h-3 rounded-r bg-brand ring-1 ring-ink/50" style={{ width: `${Math.max(1, (s.seconds / top) * 100)}%` }} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </div>
                    <Section title="Recently read" href={route('comics.index', { status: 'history' })}>
                        <ul className="panel divide-y divide-line">
                            {history.map((c) => (
                                <li key={c.id}><Link href={route('comics.show', c.id)} className="flex items-center gap-4 p-3 hover:bg-sunk">
                                    <span className="block aspect-[3/4] w-12 shrink-0 overflow-hidden rounded"><Cover comic={c} /></span>
                                    <span className="min-w-0 flex-1"><span className="line-clamp-2 font-semibold leading-snug">{c.title}</span><span className="block text-[15px] text-muted">{[c.shelf, fmtDate(c.date)].filter(Boolean).join(' · ')}</span></span>
                                    <span className="shrink-0 text-right text-[15px]">{c.progress?.finished ? <Tag tone="ok">Finished</Tag> : <span className="font-semibold">Page {c.progress?.page}</span>}<span className="block text-muted">{fmtTime(c.seconds)}</span></span>
                                </Link></li>
                            ))}
                        </ul>
                    </Section>
                </>
            )}
        </>
    );
}
