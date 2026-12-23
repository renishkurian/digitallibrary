import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';
import toast from 'react-hot-toast';
import { RefreshCw } from 'lucide-react';

/** Scans the library folder for new files, and reports how the scan is going. */
export default function SyncButton() {
    const [s, setS] = useState({ status: 'idle' });
    const was = useRef(null);
    const running = s.status === 'running';

    const check = () => axios.get(route('admin.comics.sync-status')).then(({ data }) => {
        if (was.current === 'running' && data.status !== 'running') {
            data.status === 'error' ? toast.error(data.error || 'Sync failed') : toast.success('Sync finished');
            router.reload();
        }
        was.current = data.status;
        setS(data);
    }).catch(() => {});

    useEffect(() => { check(); }, []);
    useEffect(() => {
        if (!running) return;
        const t = setInterval(check, 3000);
        return () => clearInterval(t);
    }, [running]);

    return (
        <div className="min-w-0">
            <button type="button" className="btn btn-plain" disabled={running} onClick={() => router.post(route('admin.comics.sync'), {}, { preserveScroll: true, preserveState: true, onSuccess: check })}><RefreshCw size={18} className={running ? 'animate-spin' : ''} />{running ? 'Syncing…' : 'Sync folder'}</button>
            {running && s.progress && <p role="status" className="mt-1 max-w-[16rem] truncate text-sm text-muted">{s.progress}</p>}
        </div>
    );
}
