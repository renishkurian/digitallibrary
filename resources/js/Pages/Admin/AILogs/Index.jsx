import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { Empty, PageTitle, Pager, Sheet, Tag } from '@/Components/ui';
import { plural } from '@/lib/util';

export default function Index({ logs }) {
    const [log, setLog] = useState(null);
    return (
        <>
            <Head title="AI usage" />
            <PageTitle title="AI usage" sub={plural(logs.total, 'request')} />
            {logs.data.length ? (
                <ul className="panel divide-y divide-line overflow-hidden">
                    {logs.data.map((l) => (
                        <li key={l.id}><button type="button" onClick={() => setLog(l)} className="block w-full p-3 text-left hover:bg-sunk sm:px-4">
                            <span className="flex flex-wrap items-center gap-x-3 gap-y-1"><Tag>{l.action}</Tag><span className="font-semibold">{l.model}</span><span className="ml-auto text-sm text-muted">{(l.tokens_used ?? 0).toLocaleString('en-IN')} tokens</span></span>
                            <span className="mt-1 line-clamp-1 text-[15px]">{l.prompt}</span>
                            <span className="text-sm text-muted">{l.created_at} by {l.user?.name ?? 'the system'}</span>
                        </button></li>
                    ))}
                </ul>
            ) : <Empty icon={Sparkles} title="No AI requests yet" />}
            <Pager page={logs} />
            <Sheet wide open={!!log} onClose={() => setLog(null)} title="AI request">
                {log && [['Prompt', log.prompt], ['Response', log.response]].map(([h, t]) => <div key={h} className="mb-5"><h3 className="mb-1.5 font-bold">{h}</h3><pre className="max-h-80 overflow-auto whitespace-pre-wrap rounded-lg bg-sunk p-3 font-sans text-[15px]">{t || 'Empty'}</pre></div>)}
            </Sheet>
        </>
    );
}
