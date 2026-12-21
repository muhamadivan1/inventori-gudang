/**
 * Memasang mode demo:
 *  - data awal dari snapshot.json (diekspor dari database asli lewat `php artisan demo:export`),
 *  - HttpClient Inertia kustom yang menjawab request di browser (tanpa server),
 *  - konfigurasi Ziggy agar route() menghasilkan URL dengan query "p" (index.html?p=/tickets/5).
 */
import type { HttpClient, HttpRequestConfig, HttpResponse, Page } from '@inertiajs/core';
import { HttpResponseError } from '@inertiajs/core';
import { addDays } from './domain';
import { DemoServer } from './server';
import snapshot from './snapshot.json';
import type { DemoDb } from './types';
import { Ziggy } from './ziggy.js';

const KEY = 'inventori-demo-v1';
const DAY = 24 * 3600e3;
const WEEK = 7 * DAY;

/**
 * Data snapshot digeser maju per kelipatan 7 hari agar tetap "segar"
 * tanpa merusak pola hari kerja (Senin tetap Senin, jam tetap sama).
 * Kolom waktu (epoch ms) dan kolom tanggal ("YYYY-MM-DD") ikut digeser.
 */
function freshSnapshot(): DemoDb {
    const weeks = Math.max(0, Math.floor((Date.now() - snapshot.exported_at) / WEEK));
    const shift = weeks * WEEK;
    const ms = (t: number | null) => (t ? t + shift : t);
    const date = (d: string | null) => (d ? addDays(d, weeks * 7) : d);
    const data = structuredClone(snapshot) as unknown as DemoDb & { exported_at: number };

    data.purchase_orders.forEach((po) => {
        po.order_date = date(po.order_date)!;
        po.expected_date = date(po.expected_date);
        po.created_at = ms(po.created_at)!;
        po.submitted_at = ms(po.submitted_at);
        po.approved_at = ms(po.approved_at);
    });
    data.receipts.forEach((r) => (r.received_at = ms(r.received_at)!));
    data.issues.forEach((r) => (r.issued_at = ms(r.issued_at)!));
    data.transfers.forEach((r) => (r.transferred_at = ms(r.transferred_at)!));
    data.opnames.forEach((o) => {
        o.created_at = ms(o.created_at)!;
        o.submitted_at = ms(o.submitted_at);
        o.posted_at = ms(o.posted_at);
    });
    data.movements.forEach((m) => (m.created_at = ms(m.created_at)!));
    data.notifications.forEach((n) => {
        n.created_at = ms(n.created_at)!;
        n.read_at = ms(n.read_at);
    });

    const tables = [
        data.users,
        data.warehouses,
        data.categories,
        data.suppliers,
        data.products,
        data.stocks,
        data.purchase_orders,
        data.po_items,
        data.receipts,
        data.receipt_items,
    ];
    const more = [data.issues, data.issue_items, data.transfers, data.transfer_items, data.opnames, data.opname_items, data.movements];
    const maxId = Math.max(...[...tables, ...more].flat().map((r) => (r as { id: number }).id));
    return { ...data, seq: maxId + 1, sessionUserId: null } as DemoDb;
}

function load(): DemoDb {
    try {
        const raw = localStorage.getItem(KEY);
        if (raw) return JSON.parse(raw);
    } catch {
        /* penyimpanan tidak tersedia */
    }
    return freshSnapshot();
}

export const server = new DemoServer(load());

export function save() {
    try {
        localStorage.setItem(KEY, JSON.stringify(server.db));
    } catch {
        /* demo tetap jalan tanpa penyimpanan */
    }
}
export function resetDemo() {
    server.reset(freshSnapshot());
    save();
}
export function loginAs(email: string) {
    const u = server.db.users.find((x) => x.email === email);
    server.db.sessionUserId = u?.id ?? null;
    save();
}

// ---------- URL halaman demo ----------
// Inertia membuang bagian #hash dari URL request, jadi path aplikasi disimpan
// di query "p":  index.html?p=/tickets/5   (filter tambahan ikut sebagai query biasa)
const base = () => `${location.origin}${location.pathname}`;
/** "https://x/index.html?p=/tickets?q=vpn&status=all" -> { path: "/tickets", query: q, status } */
export function parse(url: string) {
    const u = new URL(url, location.href);
    const query = new URLSearchParams(u.search);
    const raw = query.get('p') ?? (u.hash.startsWith('#/') ? u.hash.slice(1) : u.pathname === location.pathname ? '/' : u.pathname);
    query.delete('p');
    const [path, hq] = raw.split('?');
    new URLSearchParams(hq ?? '').forEach((v, k) => query.set(k, v));
    return { path: path || '/', query };
}
export function urlFor(pathWithQuery: string) {
    const [path, q] = pathWithQuery.split('?');
    return `${base()}?p=${path}${q ? `&${q}` : ''}`;
}

// Ziggy: route('tickets.show', 5) -> https://x/index.html?p=/tickets/5
(globalThis as unknown as { Ziggy: unknown }).Ziggy = {
    ...Ziggy,
    url: `${base()}?p=`,
    port: null,
    // route().current() membaca path aplikasi dari query "p"
    get location() {
        const { path, query } = parse(location.href);
        const q = query.toString();
        return { host: location.host, pathname: `${location.pathname}?p=${path}`, search: q ? `?${q}` : '' };
    },
};

// ---------- HttpClient Inertia ----------
function toObject(data: unknown) {
    const out: Record<string, unknown> = {};
    const files: Record<string, File[]> = {};
    if (data instanceof FormData) {
        data.forEach((v, k) => {
            const key = k.replace(/\[\d*\]$/, '');
            if (v instanceof File) (files[key] ??= []).push(v);
            else out[k] = v;
        });
        // Laravel method spoofing (_method=PUT) dan boolean dari FormData
        for (const [k, v] of Object.entries(out)) if (v === '1' || v === '0') out[k] = v === '1';
    } else if (data && typeof data === 'object') Object.assign(out, data);
    return { out, files };
}

export function page(component: string, props: Record<string, unknown>, path: string): Page {
    return { component, props, url: urlFor(path), version: 'demo', rescuedProps: [], flash: {}, rememberedState: {} } as unknown as Page;
}

export const demoClient: HttpClient = {
    async request(config: HttpRequestConfig): Promise<HttpResponse> {
        await new Promise((r) => setTimeout(r, 80)); // rasa jaringan sungguhan
        const { path, query } = parse(config.url);
        Object.entries(config.params ?? {}).forEach(([k, v]) => v !== undefined && v !== null && v !== '' && query.set(k, String(v)));
        const headers = Object.fromEntries(Object.entries(config.headers ?? {}).map(([k, v]) => [k.toLowerCase(), String(v)]));
        const { out, files } = toObject(config.data);
        const method = String(out._method ?? config.method).toUpperCase();
        delete out._method;
        const partial = headers['x-inertia-partial-data']?.split(',') ?? null;

        const res = server.handle({ method, path, query, data: out, files, partial });
        if (method !== 'GET' || path.startsWith('/kb/') || path.startsWith('/notifications/')) save();
        const response: HttpResponse = {
            status: res.status,
            data: JSON.stringify(page(res.component, res.props, res.path)),
            headers: { 'x-inertia': 'true', 'content-type': 'application/json', vary: 'X-Inertia' },
        };
        if (res.status >= 400) throw new HttpResponseError(`Request failed with status ${res.status}`, response, config.url);
        return response;
    },
};

/** Halaman pertama saat demo dibuka (dari hash URL, atau dashboard). */
export function initialPage(): Page {
    const { path, query } = parse(location.href);
    const res = server.handle({ method: 'GET', path, query, data: {}, files: {}, partial: null });
    save();
    return page(res.component, res.props, res.path);
}

/**
 * Tautan unduhan CSV laporan ditangani di browser.
 * Di artefak Claude memakai kapabilitas `downloads`, di GitHub Pages memakai Blob biasa.
 */
export function interceptDownloads(onToast: (text: string) => void) {
    document.addEventListener(
        'click',
        async (e) => {
            const a = (e.target as Element | null)?.closest?.('a[href]') as HTMLAnchorElement | null;
            if (!a) return;
            const { path, query } = parse(a.href);
            const kind = path === '/reports/movements.csv' ? 'movements' : path === '/reports/valuation.csv' ? 'valuation' : null;
            if (!kind) return;
            e.preventDefault();
            e.stopPropagation();
            const csv = server.exportCsv(kind, query);

            type Downloads = { save(r: { filename: string; data: string }): Promise<unknown> };
            const claude = (window as unknown as { claude?: { use(n: string): Promise<Downloads | null> } }).claude;
            if (claude) {
                const dl = await claude.use('downloads').catch(() => null);
                if (!dl) return onToast('Unduhan tidak tersedia di tampilan ini.');
                dl.save({ filename: csv.filename, data: csv.text }).catch(
                    (err: { code?: string }) => err.code !== 'declined' && onToast('Gagal mengunduh CSV.'),
                );
                return;
            }
            const url = URL.createObjectURL(new Blob([csv.text], { type: 'text/csv;charset=utf-8' }));
            const link = Object.assign(document.createElement('a'), { href: url, download: csv.filename });
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
        true,
    );
}
