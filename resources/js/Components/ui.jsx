import { useEffect, useId, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import { cx } from '@/lib/util';

/** Modal: slides up from the bottom on phones, centred on larger screens. */
export function Sheet({ open, onClose, title, children, footer, wide }) {
    const ref = useRef(null);
    const titleId = useId();

    useEffect(() => {
        const el = ref.current;
        if (open && !el.open) el.showModal();
        if (!open && el.open) el.close();
    }, [open]);

    return (
        <dialog
            ref={ref}
            className={cx('sheet', wide && 'sheet-wide')}
            aria-labelledby={titleId}
            onCancel={(e) => { if (e.target === ref.current) { e.preventDefault(); onClose(); } }}
            onMouseDown={(e) => { if (e.target === ref.current) onClose(); }}
        >
            {open && (
                <div className="flex flex-col">
                    <div className="sticky top-0 z-10 flex items-center gap-2 border-b border-line bg-surface py-2 pl-4 pr-2 sm:pl-5">
                        <h2 id={titleId} className="min-w-0 flex-1 truncate text-lg font-bold">{title}</h2>
                        <button type="button" className="btn-icon" onClick={onClose} aria-label="Close"><X size={20} /></button>
                    </div>
                    <div className="p-4 sm:p-5">{children}</div>
                    {footer && <div className="sticky bottom-0 flex gap-2 border-t border-line bg-surface p-3 sm:justify-end sm:px-5 [&>*]:flex-1 sm:[&>*]:flex-none">{footer}</div>}
                </div>
            )}
        </dialog>
    );
}

let ask = null;

/** `if (await confirmAction({ title, body, action, danger })) …` */
export const confirmAction = (options) => new Promise((resolve) => ask?.({ ...options, resolve }));

export function ConfirmHost() {
    const [q, setQ] = useState(null);
    useEffect(() => { ask = setQ; return () => { ask = null; }; }, []);
    const answer = (yes) => { q?.resolve(yes); setQ(null); };

    return (
        <Sheet
            open={!!q}
            onClose={() => answer(false)}
            title={q?.title}
            footer={<>
                <button type="button" className="btn btn-plain" onClick={() => answer(false)}>Cancel</button>
                <button type="button" className={cx('btn', q?.danger ? 'btn-danger' : 'btn-primary')} onClick={() => answer(true)}>{q?.action || 'Continue'}</button>
            </>}
        >
            <p className="text-base text-muted">{q?.body}</p>
        </Sheet>
    );
}

/** Label + control + error. The child function receives the id/aria props to spread. */
export function Field({ label, error, hint, children, className }) {
    const id = useId();
    const note = error || hint;
    return (
        <div className={className}>
            <label htmlFor={id} className="mb-1.5 block text-[15px] font-semibold">{label}</label>
            {children({ id, 'aria-invalid': error ? true : undefined, 'aria-describedby': note ? `${id}-note` : undefined })}
            {note && <p id={`${id}-note`} className={cx('mt-1.5 text-sm', error ? 'font-medium text-accent' : 'text-muted')}>{note}</p>}
        </div>
    );
}

export const TextField = ({ label, error, hint, className, ...input }) => (
    <Field {...{ label, error, hint, className }}>{(a) => <input {...a} className="field" {...input} />}</Field>
);

export function Toggle({ label, hint, checked, onChange }) {
    return (
        <label className="flex min-h-11 cursor-pointer items-center gap-3 py-1.5">
            <span className="min-w-0 flex-1">
                <span className="block text-base font-medium">{label}</span>
                {hint && <span className="block text-sm text-muted">{hint}</span>}
            </span>
            <input type="checkbox" role="switch" className="peer sr-only" checked={checked} onChange={(e) => onChange(e.target.checked)} />
            <span aria-hidden="true" className="relative h-7 w-12 shrink-0 rounded-full border border-muted bg-sunk transition-colors after:absolute after:left-0.5 after:top-0.5 after:h-[22px] after:w-[22px] after:rounded-full after:bg-muted after:transition-transform peer-checked:border-brand peer-checked:bg-brand peer-checked:after:translate-x-5 peer-checked:after:bg-brand-ink peer-focus-visible:outline peer-focus-visible:outline-[3px] peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ink" />
        </label>
    );
}

/** Checkbox list with a search box once it gets long. */
export function CheckList({ label, options, selected, onChange }) {
    const [q, setQ] = useState('');
    const shown = options.filter((o) => o.name.toLowerCase().includes(q.toLowerCase()));
    const flip = (id) => onChange(selected.includes(id) ? selected.filter((x) => x !== id) : [...selected, id]);

    return (
        <fieldset>
            <legend className="mb-1.5 text-[15px] font-semibold">
                {label}{selected.length > 0 && <span className="font-normal text-muted"> ({selected.length} chosen)</span>}
            </legend>
            <div className="overflow-hidden rounded-lg border border-line">
                {options.length > 8 && (
                    <input type="search" className="field rounded-none border-0 border-b" placeholder="Find…" aria-label={`Find in ${label}`} value={q} onChange={(e) => setQ(e.target.value)} />
                )}
                <div className="max-h-48 overflow-y-auto p-1">
                    {shown.map((o) => (
                        <label key={o.id} className="flex min-h-10 cursor-pointer items-center gap-3 rounded px-2 hover:bg-sunk">
                            <input type="checkbox" className="check" checked={selected.includes(o.id)} onChange={() => flip(o.id)} />
                            <span className="min-w-0 truncate">{o.name}</span>
                        </label>
                    ))}
                    {!shown.length && <p className="p-2 text-muted">Nothing here.</p>}
                </div>
            </div>
        </fieldset>
    );
}

export function PageTitle({ title, sub, children }) {
    return (
        <header className="mb-5 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 sm:mb-7">
            <div className="min-w-0">
                <h1 className="display display-title text-[clamp(1.75rem,7vw,2.75rem)]">{title}</h1>
                {sub && <p className="mt-1 text-base text-muted">{sub}</p>}
            </div>
            {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
        </header>
    );
}

export function Section({ title, href, linkText = 'See all', children, className }) {
    return (
        <section className={cx('mb-9 sm:mb-12', className)}>
            <div className="mb-3 flex min-h-11 items-center justify-between gap-4">
                <h2 className="display text-xl sm:text-2xl">{title}</h2>
                {href && <Link href={href} className="-mr-2 inline-flex min-h-11 items-center gap-0.5 rounded-lg px-2 text-[15px] font-semibold text-muted hover:text-ink">{linkText}<ChevronRight size={18} /></Link>}
            </div>
            {children}
        </section>
    );
}

export function Empty({ icon: Icon, title, children, action }) {
    return (
        <div className="flex flex-col items-center rounded-xl border border-dashed border-line px-6 py-14 text-center">
            {Icon && <Icon size={32} className="mb-3 text-muted" aria-hidden="true" />}
            <p className="text-lg font-bold">{title}</p>
            {children && <p className="mt-1 max-w-sm text-muted">{children}</p>}
            {action && <div className="mt-5">{action}</div>}
        </div>
    );
}

const TONES = {
    plain: 'bg-sunk text-ink',
    brand: 'bg-brand text-brand-ink',
    accent: 'bg-accent/15 text-accent',
    ok: 'bg-ok/15 text-ok',
};
export const Tag = ({ tone = 'plain', children }) => <span className={cx('tag', TONES[tone])}>{children}</span>;

export function Progress({ percent, className, label = 'Read' }) {
    return (
        <div role="progressbar" aria-label={label} aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} className={cx('h-1.5 overflow-hidden rounded-full bg-sunk', className)}>
            <div className="h-full rounded-full bg-brand" style={{ width: `${Math.max(3, percent)}%` }} />
        </div>
    );
}

/** Previous / next with the page count. Works from a Laravel paginator. */
export function Pager({ page }) {
    const { current_page: at, last_page: last } = page;
    if (last <= 1) return null;
    const to = (n) => {
        const u = new URL(window.location.href);
        u.searchParams.set('page', n);
        return u.pathname + u.search;
    };
    const step = (n, label, Icon, flip) => {
        const inner = flip ? <>{label}<Icon size={18} /></> : <><Icon size={18} />{label}</>;
        return n >= 1 && n <= last
            ? <Link href={to(n)} className="btn btn-plain">{inner}</Link>
            : <span className="btn btn-plain opacity-40" aria-disabled="true">{inner}</span>;
    };
    return (
        <nav aria-label="Pages" className="mt-6 flex items-center justify-between gap-3">
            {step(at - 1, 'Previous', ChevronLeft)}
            <span className="text-center text-muted">{at} of {last}</span>
            {step(at + 1, 'Next', ChevronRight, true)}
        </nav>
    );
}
