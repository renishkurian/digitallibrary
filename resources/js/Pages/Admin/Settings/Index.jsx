import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import axios from 'axios';
import { Field, PageTitle, TextField, Toggle } from '@/Components/ui';
import { cx } from '@/lib/util';

const PROVIDERS = {
    openai: ['OpenAI', '', 'gpt-4o'], gemini: ['Google Gemini', '', 'gemini-1.5-pro'], anthropic: ['Anthropic', '', 'claude-haiku-5-5'],
    ollama: ['Ollama (on this server)', 'http://127.0.0.1:11434/v1', 'gemma4:e4b'],
    omniroute: ['OmniRoute (on this server)', 'http://127.0.0.1:20128/v1', 'auto'], custom: ['Other, OpenAI-compatible', '', ''],
};

function TestButton({ values }) {
    const [test, setTest] = useState(null);

    const run = async () => {
        setTest({ busy: true });
        try {
            const { data: r } = await axios.post(route('admin.settings.test'), values);
            setTest({ ok: true, text: `Connected${r.latency_ms ? ` in ${r.latency_ms} ms` : ''}.` });
        } catch (e) {
            setTest({ ok: false, text: e.response?.data?.message || 'The test failed.' });
        }
    };

    return (
        <div className="flex flex-wrap items-center gap-3">
            <button type="button" className="btn btn-plain" disabled={test?.busy || !values.ai_model} onClick={run}>{test?.busy ? 'Testing…' : 'Test connection'}</button>
            {test && !test.busy && <p role="status" className={cx('font-medium', test.ok ? 'text-ok' : 'text-accent')}>{test.text}</p>}
        </div>
    );
}

export default function Index({ settings }) {
    const { data, setData, post, processing, errors } = useForm(settings);
    const bind = (k) => ({ value: data[k] ?? '', onChange: (e) => setData(k, e.target.value), error: errors[k] });
    const on = data.ai_enabled === '1';

    const sameProvider = data.ai_provider === settings.ai_provider;
    const keyHint = settings.ai_api_key && sameProvider ? 'A key is saved. Type a new one to replace it.' : data.ai_provider === 'ollama' ? 'Not needed for Ollama' : 'Paste the key for this provider';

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
                    <div><h2 className="mb-2 text-lg font-bold">AI summaries</h2><Toggle label="Use AI" hint="Writes summaries, tags and ratings, and titles for file names that are hard to read" checked={on} onChange={(v) => setData('ai_enabled', v ? '1' : '0')} /></div>
                    {on && <>
                        <Field label="Provider" error={errors.ai_provider}>{(a) => <select {...a} className="field" value={data.ai_provider} onChange={(e) => { const [, url, model] = PROVIDERS[e.target.value]; setData({ ...data, ai_provider: e.target.value, ai_base_url: url, ai_model: model, ai_api_key: e.target.value === settings.ai_provider ? settings.ai_api_key : '' }); }}>{Object.entries(PROVIDERS).map(([k, [l]]) => <option key={k} value={k}>{l}</option>)}</select>}</Field>
                        <TextField label="Model" {...bind('ai_model')} />
                        <TextField label="API key" type="password" autoComplete="off" hint={keyHint} {...bind('ai_api_key')} />
                        <TextField label="Server address" type="url" placeholder="Leave empty for the provider’s own" {...bind('ai_base_url')} />
                        <TestButton key={data.ai_provider} values={data} />
                    </>}
                </section>
                {on && data.ai_provider !== 'omniroute' && <section className="panel space-y-5 p-4 sm:p-6">
                    <div><h2 className="mb-2 text-lg font-bold">Fallback</h2><Toggle label="Use OmniRoute as the fallback" hint="Takes over when the provider above has no key, fails or gives a bad answer" checked={data.ai_fallback_enabled === '1'} onChange={(v) => setData('ai_fallback_enabled', v ? '1' : '0')} /></div>
                    {data.ai_fallback_enabled === '1' && <>
                        <TextField label="OmniRoute model" hint="“auto” lets OmniRoute choose" {...bind('ai_fallback_model')} />
                        <TextField label="OmniRoute API key" type="password" autoComplete="off" hint={settings.ai_fallback_api_key ? 'A key is saved. Type a new one to replace it.' : 'Create one in the OmniRoute dashboard'} {...bind('ai_fallback_api_key')} />
                        <TextField label="OmniRoute address" type="url" {...bind('ai_fallback_base_url')} />
                        <TestButton values={{ fallback: true, ai_provider: 'omniroute', ai_model: data.ai_fallback_model, ai_api_key: data.ai_fallback_api_key, ai_base_url: data.ai_fallback_base_url }} />
                    </>}
                </section>}
                <button className="btn btn-primary w-full sm:w-auto" disabled={processing}>Save settings</button>
            </form>
        </>
    );
}
