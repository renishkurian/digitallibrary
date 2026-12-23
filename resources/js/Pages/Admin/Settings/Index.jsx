import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import axios from 'axios';
import { Field, PageTitle, TextField, Toggle } from '@/Components/ui';
import { cx } from '@/lib/util';

const PROVIDERS = {
    openai: ['OpenAI', '', 'gpt-4o'], gemini: ['Google Gemini', '', 'gemini-1.5-pro'], anthropic: ['Anthropic', '', 'claude-haiku-5-5'],
    ollama: ['Ollama (on this server)', 'http://127.0.0.1:11434/v1', 'gemma4:e4b'], custom: ['Other, OpenAI-compatible', '', ''],
};

export default function Index({ settings }) {
    const { data, setData, post, processing, errors } = useForm(settings);
    const [test, setTest] = useState(null);
    const bind = (k) => ({ value: data[k] ?? '', onChange: (e) => setData(k, e.target.value), error: errors[k] });
    const on = data.ai_enabled === '1';

    const runTest = async () => {
        setTest({ busy: true });
        try {
            const { data: r } = await axios.post(route('admin.settings.test'), data);
            setTest({ ok: true, text: `Connected${r.latency_ms ? ` in ${r.latency_ms} ms` : ''}.` });
        } catch (e) {
            setTest({ ok: false, text: e.response?.data?.message || 'The test failed.' });
        }
    };

    return (
        <>
            <Head title="Settings" />
            <PageTitle title="Settings" />
            <form className="max-w-2xl space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('admin.settings.update'), { preserveScroll: true }); }}>
                <section className="panel p-4 sm:p-6">
                    <h2 className="mb-2 text-lg font-bold">Accounts</h2>
                    <Toggle label="Let new people sign up" hint="When off, nobody can create an account" checked={data.registration_open === '1'} onChange={(v) => setData('registration_open', v ? '1' : '0')} />
                </section>
                <section className="panel space-y-5 p-4 sm:p-6">
                    <div><h2 className="mb-2 text-lg font-bold">AI summaries</h2><Toggle label="Use AI" hint="Writes summaries, tags and ratings from the PDF text" checked={on} onChange={(v) => setData('ai_enabled', v ? '1' : '0')} /></div>
                    {on && <>
                        <Field label="Provider" error={errors.ai_provider}>{(a) => <select {...a} className="field" value={data.ai_provider} onChange={(e) => { const [, url, model] = PROVIDERS[e.target.value]; setData({ ...data, ai_provider: e.target.value, ai_base_url: url, ai_model: model }); setTest(null); }}>{Object.entries(PROVIDERS).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select>}</Field>
                        <TextField label="Model" {...bind('ai_model')} />
                        <TextField label="API key" type="password" autoComplete="off" hint={settings.ai_api_key ? 'A key is saved. Type a new one to replace it.' : 'Not needed for Ollama'} {...bind('ai_api_key')} />
                        <TextField label="Server address" type="url" placeholder="Leave empty for the provider’s own" {...bind('ai_base_url')} />
                        <div className="flex flex-wrap items-center gap-3"><button type="button" className="btn btn-plain" disabled={test?.busy || !data.ai_model} onClick={runTest}>{test?.busy ? 'Testing…' : 'Test connection'}</button>{test && !test.busy && <p role="status" className={cx('font-medium', test.ok ? 'text-ok' : 'text-accent')}>{test.text}</p>}</div>
                    </>}
                </section>
                <button className="btn btn-primary w-full sm:w-auto" disabled={processing}>Save settings</button>
            </form>
        </>
    );
}
