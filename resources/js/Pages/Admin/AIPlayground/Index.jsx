import { useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { SendHorizontal } from 'lucide-react';
import { PageTitle } from '@/Components/ui';
import { cx } from '@/lib/util';

const IDEAS = ['Which comics are read the most?', 'Find comics called Balarama'];

export default function Index({ provider, model }) {
    const [messages, setMessages] = useState([]);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const end = useRef(null);
    useEffect(() => { if (messages.length) end.current?.scrollIntoView({ block: 'end', behavior: 'smooth' }); }, [messages, busy]);

    const ask = async (prompt) => {
        if (!prompt.trim() || busy) return;
        setMessages((m) => [...m, { me: true, text: prompt }]);
        setText(''); setBusy(true);
        try {
            const { data } = await axios.post(route('admin.ai-playground.query'), { prompt });
            setMessages((m) => [...m, { text: data.answer || 'No answer came back.' }]);
        } catch (e) {
            setMessages((m) => [...m, { failed: true, text: e.response?.data?.error || 'The assistant did not respond. Check Settings.' }]);
        } finally { setBusy(false); }
    };

    return (
        <>
            <Head title="Assistant" />
            <PageTitle title="Assistant" sub={`${provider}, ${model}. It can look up comics and rewrite summaries.${provider === 'ollama' ? ' Local models cannot use the library tools.' : ''}`} />
            <div className="panel flex min-h-[55dvh] flex-col">
                <div className="flex-1 space-y-3 p-4 sm:p-6" aria-live="polite">
                    {!messages.length && <div className="flex flex-wrap gap-2">{IDEAS.map((i) => <button key={i} type="button" className="chip" onClick={() => ask(i)}>{i}</button>)}</div>}
                    {messages.map((m, i) => <div key={i} className={cx('w-fit max-w-[88%] whitespace-pre-wrap rounded-xl px-4 py-2.5', m.me ? 'ml-auto bg-brand text-brand-ink' : m.failed ? 'bg-accent/15 text-accent' : 'bg-sunk')}>{m.text}</div>)}
                    {busy && <p className="text-muted">Thinking…</p>}
                </div>
                <form className="sticky bottom-[var(--tabbar)] flex gap-2 rounded-b-xl border-t border-line bg-surface p-3 md:bottom-0" onSubmit={(e) => { e.preventDefault(); ask(text); }}>
                    <input className="field" aria-label="Your question" placeholder="Ask about the library" value={text} onChange={(e) => setText(e.target.value)} />
                    <button className="btn btn-primary px-3.5" disabled={busy || !text.trim()} aria-label="Send"><SendHorizontal size={20} /></button>
                </form>
                <div ref={end} className="scroll-mb-40" />
            </div>
        </>
    );
}
