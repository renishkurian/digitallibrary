import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { EyeOff } from 'lucide-react';
import Cover from '@/Components/Cover';
import { cx, fmtDate, plural } from '@/lib/util';

export default function ShelfCard({ shelf, className }) {
    const [broken, setBroken] = useState(false);
    const inside = typeof shelf.children === 'number' ? shelf.children : 0;

    return (
        <Link href={route('shelves.show', shelf.id)} className={cx('panel flex min-w-0 items-center gap-4 p-3 hover:border-muted', className)}>
            <span className="block aspect-[3/4] w-16 shrink-0 overflow-hidden rounded-md sm:w-20">
                {shelf.cover && !broken
                    ? <img src={shelf.cover} alt="" loading="lazy" onError={() => setBroken(true)} className="h-full w-full object-cover" />
                    : <Cover comic={{ shelf: shelf.name, date: shelf.latest }} />}
            </span>
            <span className="min-w-0">
                <span className="line-clamp-2 text-lg font-bold leading-tight">{shelf.name}</span>
                <span className="mt-1 block text-[15px] text-muted">{plural(shelf.count, 'comic')}{inside > 0 && `, ${plural(inside, 'shelf', 'shelves')}`}</span>
                {shelf.latest && <span className="block text-[15px] text-muted">Latest {fmtDate(shelf.latest)}</span>}
                {shelf.hidden && <span className="mt-1 flex items-center gap-1 text-sm font-semibold"><EyeOff size={14} />Hidden</span>}
            </span>
        </Link>
    );
}
