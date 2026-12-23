import { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';
import { Check, FileUp, TriangleAlert } from 'lucide-react';
import { CheckList, Progress, Sheet, Toggle } from '@/Components/ui';
import { fmtSize } from '@/lib/util';

const CHUNK = 1024 * 1024; // under PHP's default 2 MB upload limit
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
// crypto.randomUUID needs https, which a home server often lacks.
const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');

async function send(file, options, onProgress) {
    const upload_id = newId();
    for (let index = 0; index * CHUNK < file.size; index++) {
        const body = new FormData();
        body.append('upload_id', upload_id);
        body.append('index', index);
        body.append('chunk', file.slice(index * CHUNK, (index + 1) * CHUNK), 'chunk');
        // Not retried: the server appends, so repeating a chunk it did receive would corrupt the file.
        await axios.post(route('admin.comics.upload-chunk'), body);
        onProgress(Math.min(99, Math.round((((index + 1) * CHUNK) / file.size) * 100)));
    }
    await axios.post(route('admin.comics.upload'), { upload_id, filename: file.name, size: file.size, ...options });
}

export default function UploadComics({ open, onClose, shelves, ai }) {
    const input = useRef(null);
    const [items, setItems] = useState([]);
    const [busy, setBusy] = useState(false);
    const [options, setOptions] = useState({ shelf_ids: [], is_personal: false, generate_ai: false });
    const patch = (i, p) => setItems((all) => all.map((x, n) => (n === i ? { ...x, ...p } : x)));

    const start = async () => {
        setBusy(true);
        for (const [i, item] of items.entries()) {
            if (item.state === 'done') continue;
            patch(i, { state: 'sending', percent: 0, error: null });
            try {
                try {
                    await send(item.file, options, (percent) => patch(i, { percent }));
                } catch (e) {
                    if (e.response) throw e;
                    await wait(2000); // a dropped connection: one fresh start with a new id
                    await send(item.file, options, (percent) => patch(i, { percent }));
                }
                patch(i, { state: 'done', percent: 100 });
            } catch (e) {
                patch(i, { state: 'failed', error: e.response?.data?.message || 'The connection dropped. Try again.' });
            }
        }
        setBusy(false);
        router.reload();
    };
    const close = () => { if (!busy) { setItems([]); onClose(); } };
    const left = items.filter((x) => x.state !== 'done').length;

    return (
        <Sheet open={open} onClose={close} title="Upload comics">
            <div className="space-y-5">
                <button type="button" disabled={busy} onClick={() => input.current.click()} onDragOver={(e) => e.preventDefault()} onDrop={(e) => { e.preventDefault(); if (!busy) add(e.dataTransfer.files); }} className="flex w-full flex-col items-center gap-2 rounded-xl border-2 border-dashed border-line px-4 py-8 hover:border-muted disabled:opacity-50"><FileUp size={28} className="text-muted" /><span className="font-semibold">Choose PDF files</span><span className="text-muted">Up to 1 GB each</span></button>
                <input ref={input} type="file" accept="application/pdf,.pdf" multiple className="hidden" onChange={(e) => { add(e.target.files); e.target.value = ''; }} />
                {items.length > 0 && (
                    <ul className="space-y-3">
                        {items.map((x, i) => (
                            <li key={i}>
                                <div className="flex items-center gap-2"><span className="min-w-0 flex-1 truncate font-medium">{x.file.name}</span>{x.state === 'done' ? <Check size={20} className="text-ok" aria-label="Uploaded" /> : x.state === 'failed' ? <TriangleAlert size={20} className="text-accent" aria-label="Failed" /> : <span className="text-muted">{x.state === 'sending' ? `${x.percent}%` : fmtSize(x.file.size)}</span>}</div>
                                {x.state === 'sending' && <Progress label={`Uploading ${x.file.name}`} percent={x.percent} className="mt-1.5" />}
                                {x.error && <p className="text-sm text-accent">{x.error}</p>}
                            </li>
                        ))}
                    </ul>
                )}
                <fieldset disabled={busy} className="space-y-3">
                    <CheckList label="Shelves" options={shelves} selected={options.shelf_ids} onChange={(v) => setOptions({ ...options, shelf_ids: v })} />
                    <Toggle label="Personal" hint="Only you can see it" checked={options.is_personal} onChange={(v) => setOptions({ ...options, is_personal: v })} />
                    {ai && <Toggle label="Write an AI summary" checked={options.generate_ai} onChange={(v) => setOptions({ ...options, generate_ai: v })} />}
                </fieldset>
                {left || !items.length
                    ? <button type="button" className="btn btn-primary w-full" disabled={!left || busy} onClick={start}>{busy ? 'Uploading…' : left ? `Upload ${left} ${left === 1 ? 'file' : 'files'}` : 'Upload'}</button>
                    : <button type="button" className="btn btn-primary w-full" onClick={close}>Done</button>}
            </div>
        </Sheet>
    );

    function add(files) {
        const pdfs = [...files].filter((f) => /\.pdf$/i.test(f.name)).map((file) => ({ file, state: 'ready', percent: 0 }));
        setItems((all) => [...all, ...pdfs]);
    }
}
