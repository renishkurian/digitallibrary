import { useForm } from '@inertiajs/react';
import { CheckList, Field, TextField, Toggle } from '@/Components/ui';

export default function EditComic({ comic, shelves, categories, onDone }) {
    const form = useForm({
        title: comic.title, shelf_ids: comic.shelves.map((s) => s.id), category_ids: comic.categories.map((c) => c.id),
        is_hidden: comic.is_hidden, is_personal: comic.is_personal, is_approved: comic.is_approved, thumbnail: null, published_date: comic.date || '',
        author: comic.author || '', series: comic.series || '', series_index: comic.series_index ?? '', publisher: comic.publisher || '',
        description: comic.description || '', language: comic.language || '', isbn: comic.isbn || '',
    });
    const file = useForm({ new_filename: comic.filename || '', update_title: false });
    const { data, setData, errors } = form;
    const bind = (k) => ({ value: data[k], onChange: (e) => setData(k, e.target.value), error: errors[k] });

    const save = (e) => {
        e.preventDefault();
        // Multipart cannot carry booleans, so send 1/0.
        form.transform((d) => ({ ...d, is_hidden: d.is_hidden ? 1 : 0, is_personal: d.is_personal ? 1 : 0, is_approved: d.is_approved ? 1 : 0 }));
        form.post(route('admin.comics.update', comic.id), { preserveScroll: true, preserveState: true, onSuccess: onDone });
    };

    return (
        <>
            <form onSubmit={save} className="space-y-5">
                <div className="grid gap-5 sm:grid-cols-2">
                    <TextField className="sm:col-span-2" label="Title" required maxLength={255} {...bind('title')} />
                    <TextField label="Published" type="date" {...bind('published_date')} />
                    <Field label="New cover" hint="JPG or PNG, up to 2 MB" error={errors.thumbnail}>{(a) => <input {...a} type="file" accept="image/*" className="field file:mr-3 file:rounded file:border-0 file:bg-sunk file:px-3 file:py-1 file:font-semibold file:text-ink" onChange={(e) => setData('thumbnail', e.target.files[0] ?? null)} />}</Field>
                    <CheckList label="Shelves" options={shelves} selected={data.shelf_ids} onChange={(v) => setData('shelf_ids', v)} />
                    {categories.length > 0 && <CheckList label="Categories" options={categories} selected={data.category_ids} onChange={(v) => setData('category_ids', v)} />}
                </div>
                <div className="grid gap-x-8 sm:grid-cols-3">
                    <Toggle label="Approved" checked={data.is_approved} onChange={(v) => setData('is_approved', v)} />
                    <Toggle label="Hidden" checked={data.is_hidden} onChange={(v) => setData('is_hidden', v)} />
                    <Toggle label="Personal" checked={data.is_personal} onChange={(v) => setData('is_personal', v)} />
                </div>
                <div className="grid grid-cols-2 gap-4 sm:gap-5">
                    <TextField label="Author" {...bind('author')} />
                    <TextField label="Publisher" {...bind('publisher')} />
                    <TextField label="Series" {...bind('series')} />
                    <TextField label="Number in series" type="number" step="any" inputMode="decimal" {...bind('series_index')} />
                    <TextField label="Language" maxLength={10} {...bind('language')} />
                    <TextField label="ISBN" maxLength={20} {...bind('isbn')} />
                </div>
                <Field label="Description" error={errors.description}>{(a) => <textarea {...a} rows={4} className="field" value={data.description} onChange={(e) => setData('description', e.target.value)} />}</Field>
                <button className="btn btn-primary w-full" disabled={form.processing}>{form.processing ? 'Saving…' : 'Save changes'}</button>
            </form>
            <form className="mt-7 space-y-3 border-t border-line pt-5" onSubmit={(e) => { e.preventDefault(); file.post(route('admin.comics.rename', comic.id), { preserveScroll: true, preserveState: true }); }}>
                <TextField label="File name on disk" required value={file.data.new_filename} onChange={(e) => file.setData('new_filename', e.target.value)} error={file.errors.new_filename} />
                <Toggle label="Use the file name as the title" checked={file.data.update_title} onChange={(v) => file.setData('update_title', v)} />
                <button className="btn btn-plain w-full" disabled={file.processing || (file.data.new_filename === comic.filename)}>Rename file</button>
            </form>
        </>
    );
}
