import { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import ComicTile from '@/Components/ComicTile';
import Cover from '@/Components/Cover';
import { Empty, PageTitle } from '@/Components/ui';
import { cx, fmtDate, plural } from '@/lib/util';

const MONTHS = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleDateString('en-GB', { month: 'long' }));
const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

export default function Calendar({ comics, month, year, years, today, magazines, currentShelfId }) {
    const [day, setDay] = useState(null);
    useEffect(() => setDay(null), [month, year, currentShelfId]);

    const go = (patch) => {
        const p = { month, year, shelf: currentShelfId, ...patch };
        if (p.month < 1) { p.month = 12; p.year--; }
        if (p.month > 12) { p.month = 1; p.year++; }
        if (!p.shelf) delete p.shelf;
        router.get(route('comics.calendar'), p, { preserveState: true, preserveScroll: true, only: ['comics', 'month', 'year', 'years', 'today', 'currentShelfId'] });
    };

    const byDay = useMemo(() => comics.reduce((m, c) => ({ ...m, [c.date]: [...(m[c.date] || []), c] }), {}), [comics]);
    const blanks = (new Date(year, month - 1, 1).getDay() + 6) % 7;
    const count = new Date(year, month, 0).getDate();
    const ymd = (d) => `${year}-${String(month).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    const shown = day ? byDay[day] || [] : comics;

    return (
        <>
            <Head title={`${MONTHS[month - 1]} ${year}`} />
            <PageTitle title="Calendar" sub="Issues by publication date">
                <select className="field w-full sm:w-64" aria-label="Magazine" value={currentShelfId || ''} onChange={(e) => go({ shelf: e.target.value })}>
                    <option value="">All magazines</option>{magazines.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </select>
            </PageTitle>

            <div className="lg:grid lg:grid-cols-[minmax(0,34rem)_1fr] lg:gap-10">
                <div>
                    <div className="mb-3 flex items-center gap-1 sm:gap-2">
                        <button type="button" className="btn-icon" onClick={() => go({ month: month - 1 })} aria-label="Previous month"><ChevronLeft /></button>
                        <select className="field min-w-0 flex-1 font-semibold" aria-label="Month" value={month} onChange={(e) => go({ month: Number(e.target.value) })}>{MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}</select>
                        <select className="field w-[5.75rem] font-semibold" aria-label="Year" value={year} onChange={(e) => go({ year: Number(e.target.value) })}>
                            {/* Keeps the box showing the year on screen without offering it in the list. */}
                            {!years.includes(year) && <option value={year} hidden>{year}</option>}
                            {years.map((y) => <option key={y} value={y}>{y}</option>)}
                        </select>
                        <button type="button" className="btn-icon" onClick={() => go({ month: month + 1 })} aria-label="Next month"><ChevronRight /></button>
                    </div>
                    <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
                        {DAYS.map((d) => <div key={d} className="py-1 text-center text-sm font-semibold text-muted">{d}</div>)}
                        {Array.from({ length: blanks }, (_, i) => <div key={`b${i}`} />)}
                        {Array.from({ length: count }, (_, i) => {
                            const d = ymd(i + 1);
                            const issues = byDay[d];
                            const num = <span className={cx('tag absolute left-0.5 top-0.5 min-w-6 justify-center', d === today ? 'bg-brand text-brand-ink' : issues ? 'bg-black/75 text-white' : 'text-muted')}>{i + 1}</span>;
                            if (!issues) return <div key={d} className="relative aspect-[3/4] rounded-md bg-sunk/60">{num}</div>;
                            return (
                                <button key={d} type="button" aria-pressed={day === d} onClick={() => setDay(day === d ? null : d)} aria-label={`${fmtDate(d)}, ${plural(issues.length, 'issue')}`} className={cx('relative aspect-[3/4] overflow-hidden rounded-md', day === d && 'ring-4 ring-brand', day && day !== d && 'opacity-50')}>
                                    <Cover comic={issues[0]} />
                                    {num}
                                    {issues.length > 1 && <span className="tag absolute bottom-0.5 right-0.5 bg-brand text-brand-ink">{issues.length}</span>}
                                </button>
                            );
                        })}
                    </div>
                </div>

                <section className="mt-8 lg:mt-0">
                    <div className="mb-4 flex min-h-11 items-center justify-between gap-3" aria-live="polite">
                        <h2 className="display text-xl">{day ? fmtDate(day, { day: 'numeric', month: 'long' }) : plural(comics.length, 'issue')}</h2>
                        {day && <button type="button" className="btn btn-quiet" onClick={() => setDay(null)}>Show whole month</button>}
                    </div>
                    {shown.length
                        ? <div className="cover-grid lg:!grid-cols-3 xl:!grid-cols-4">{shown.map((c) => <ComicTile key={c.id} comic={c} />)}</div>
                        : <Empty icon={CalendarDays} title={`No issues in ${MONTHS[month - 1]} ${year}`}>Try another month or magazine.</Empty>}
                </section>
            </div>
        </>
    );
}
