export const cx = (...c) => c.filter(Boolean).join(' ');

/** "2024-06-14" -> "14 Jun 2024", without the timezone shift new Date(string) causes. */
export function fmtDate(ymd, opts = { day: 'numeric', month: 'short', year: 'numeric' }) {
    if (!ymd) return '';
    const [y, m, d] = ymd.slice(0, 10).split('-').map(Number);
    return new Date(y, m - 1, d).toLocaleDateString('en-GB', opts);
}

export function fmtSize(bytes) {
    if (!bytes) return '';
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
    const n = bytes / 1024 ** i;
    return `${n >= 100 || i === 0 ? Math.round(n) : n.toFixed(1)} ${units[i]}`;
}

export function fmtTime(seconds) {
    const min = Math.round((seconds || 0) / 60);
    if (min < 60) return `${min} min`;
    return min % 60 ? `${Math.floor(min / 60)} h ${min % 60} min` : `${min / 60} h`;
}

export const plural = (n, one, many = `${one}s`) => `${Number(n).toLocaleString('en-IN')} ${n === 1 ? one : many}`;

const cookie = (name) => {
    const m = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
    return m ? decodeURIComponent(m[1]) : '';
};

/** A POST that still completes while the page is closing, with a valid CSRF token. */
export const postKeepalive = (url, body) =>
    fetch(url, {
        method: 'POST',
        keepalive: true,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': cookie('XSRF-TOKEN'),
        },
        body: JSON.stringify(body),
    }).then((r) => {
        if (!r.ok) throw new Error(`HTTP ${r.status}`);
    });

export const isDark = () => document.documentElement.classList.contains('dark');

export function setTheme(theme) {
    const dark = theme === 'system' ? matchMedia('(prefers-color-scheme: dark)').matches : theme === 'dark';
    try {
        theme === 'system' ? localStorage.removeItem('theme') : localStorage.setItem('theme', theme);
    } catch { /* private mode */ }
    document.documentElement.classList.toggle('dark', dark);
    document.querySelector('meta[name=theme-color]').content = dark ? '#0e1322' : '#eef1f7';
}

export const savedTheme = () => {
    try { return localStorage.getItem('theme') || 'system'; } catch { return 'system'; }
};
