import { useEffect, useState } from 'react';
import { cx, fmtDate } from '@/lib/util';

// Flat print inks, each dark enough for white lettering.
const INKS = ['#8f2a18', '#1d5a4c', '#2a4590', '#6a2c63', '#7a4a0c', '#245b75', '#4c4a8c', '#5b5d1c'];
const inkFor = (s) => INKS[[...String(s)].reduce((h, c) => (h * 31 + c.codePointAt(0)) >>> 0, 7) % INKS.length];

/** The cover image, or a printed stand-in when the file is missing. Fills its parent. */
export default function Cover({ comic, className, eager }) {
    const [broken, setBroken] = useState(false);
    useEffect(() => setBroken(false), [comic.thumbnail]);

    if (comic.thumbnail && !broken) {
        return (
            <img
                src={`/thumbs/${encodeURIComponent(comic.thumbnail)}`}
                alt=""
                loading={eager ? 'eager' : 'lazy'}
                decoding="async"
                onError={() => setBroken(true)}
                className={cx('h-full w-full bg-sunk object-cover', className)}
            />
        );
    }

    const name = comic.shelf || comic.title || '';
    // Shrink to fit the longest word, so names never break in the middle.
    const longest = Math.max(1, ...name.split(/\s+/).map((w) => w.length));
    const size = Math.min(15, 122 / longest);
    return (
        <div aria-hidden="true" className={cx('flex h-full w-full flex-col justify-between overflow-hidden p-[9%] text-white', className)} style={{ background: inkFor(name), containerType: 'inline-size' }}>
            <span className="display line-clamp-4" style={{ fontSize: `clamp(5px, ${size.toFixed(1)}cqw, 34px)`, lineHeight: 1.25 }}>{name}</span>
            <span className="border-t border-white/50 pt-[4%] font-semibold" style={{ fontSize: 'clamp(8px, 9cqw, 18px)', lineHeight: 1.15 }}>
                {comic.date ? fmtDate(comic.date) : comic.shelf ? <span className="line-clamp-2">{comic.title}</span> : 'ComicVault'}
            </span>
        </div>
    );
}
