import { useState } from 'react';
import { cx, fmtDate, fmtTime } from '@/lib/util';

/** Minutes per day as bars. `days` is [{ date, seconds }], oldest first. */
export default function DayBars({ days, goal, label }) {
    const [on, setOn] = useState(null);
    const top = Math.max(...days.map((d) => d.seconds), (goal || 0) * 60, 60);
    const total = days.reduce((n, d) => n + d.seconds, 0);
    const day = on === null ? null : days[on];

    return (
        <figure>
            <p className="mb-3 min-h-6 text-[15px] text-muted" aria-live="polite">{day ? <><b className="text-ink">{fmtTime(day.seconds)}</b> on {fmtDate(day.date)}</> : <><b className="text-ink">{fmtTime(total)}</b> in {days.length} days{goal > 0 && `, goal ${goal} min a day`}</>}</p>
            <div className="relative h-36 border-b border-muted" role="group" aria-label={label} onPointerLeave={() => setOn(null)}>
                {goal > 0 && <div className="pointer-events-none absolute inset-x-0 border-t border-dashed border-muted" style={{ bottom: `${((goal * 60) / top) * 100}%` }}></div>}
                <div className="flex h-full items-end">
                    {days.map((d, i) => (
                        <button key={d.date} type="button" aria-label={`${fmtDate(d.date)}: ${fmtTime(d.seconds)}`} onPointerEnter={() => setOn(i)} onFocus={() => setOn(i)} onClick={() => setOn(i)} className="flex h-full min-w-0 flex-1 items-end justify-center px-px">
                            <span className={cx('w-full max-w-6 rounded-t border-ink/60 bg-brand', d.seconds > 0 && 'border border-b-0', on !== null && on !== i && 'opacity-50')} style={{ height: d.seconds ? `max(3px, ${(d.seconds / top) * 100}%)` : 0 }} />
                        </button>
                    ))}
                </div>
            </div>
            <div className="mt-1.5 flex justify-between text-sm text-muted"><span>{fmtDate(days[0].date, { day: 'numeric', month: 'short' })}</span><span>{fmtDate(days.at(-1).date, { day: 'numeric', month: 'short' })}</span></div>
            <details className="mt-3">
                <summary className="inline-flex min-h-11 cursor-pointer items-center text-[15px] font-semibold text-muted">Show as a table</summary>
                <table className="w-full text-left text-[15px]">
                    <thead><tr className="border-b border-line"><th className="py-1.5 font-semibold">Day</th><th className="text-right font-semibold">Time</th></tr></thead>
                    <tbody>{[...days].reverse().map((d) => <tr key={d.date} className="border-b border-line"><td className="py-1.5">{fmtDate(d.date)}</td><td className="text-right tabular-nums">{fmtTime(d.seconds)}</td></tr>)}</tbody>
                </table>
            </details>
        </figure>
    );
}
