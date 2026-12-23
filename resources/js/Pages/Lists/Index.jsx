import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { ListChecks, Plus } from 'lucide-react';
import Cover from '@/Components/Cover';
import { Empty, PageTitle, Sheet, TextField } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Index({ playlists }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '' });

    return (
        <>
            <Head title="Your lists" />
            <PageTitle title="Your lists" sub="Only you can see these."><button type="button" className="btn btn-primary" onClick={() => setOpen(true)}><Plus size={18} />New list</button></PageTitle>
            {playlists.length ? (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-5 lg:grid-cols-4">
                    {playlists.map((l) => (
                        <Link key={l.id} href={route('lists.show', l.id)} className="panel min-w-0 p-3 hover:border-muted">
                            <div className="grid aspect-square grid-cols-2 grid-rows-2 gap-1 overflow-hidden rounded-md">
                                {[0, 1, 2, 3].map((i) => <div key={i} className="min-h-0 bg-sunk">{l.covers[i] && <Cover comic={{ thumbnail: l.covers[i], title: l.name }} />}</div>)}
                            </div>
                            <h2 className="mt-3 line-clamp-2 text-lg font-bold leading-tight">{l.name}</h2>
                            <p className="text-muted">{plural(l.count, 'comic')}</p>
                        </Link>
                    ))}
                </div>
            ) : <Empty icon={ListChecks} title="No lists yet">Make one here, or use the menu on any comic to save it for later.</Empty>}

            <Sheet open={open} onClose={() => setOpen(false)} title="New list">
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); form.post(route('lists.store')); }}>
                    <TextField label="Name" maxLength={120} required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    <button className="btn btn-primary w-full" disabled={form.processing}>Create list</button>
                </form>
            </Sheet>
        </>
    );
}
