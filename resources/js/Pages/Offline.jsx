import { Head } from '@inertiajs/react';
import { WifiOff } from 'lucide-react';
import { Empty } from '@/Components/ui';

export default function Offline() {
    return (
        <>
            <Head title="Offline" />
            <h1 className="sr-only">Offline</h1>
            <Empty icon={WifiOff} title="You are offline" action={<button type="button" className="btn btn-primary" onClick={() => window.location.assign('/')}>Try again</button>}>The library needs a connection. Your reading progress is safe.</Empty>
        </>
    );
}
