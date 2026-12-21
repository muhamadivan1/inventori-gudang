/**
 * "Backend" mode demo: menjawab request Inertia di dalam browser.
 *
 * Setiap handler di sini meniru satu controller Laravel (app/Http/Controllers)
 * dan menghasilkan props dengan bentuk yang SAMA, sehingga halaman Vue yang
 * dipakai di demo adalah halaman yang sama persis dengan aplikasi aslinya.
 */
import type { PoStatus, Role } from '@/types';
import { addDays, canReceive, DomainError, Inventory, MOVEMENT_LABEL, OPNAME_LABEL, PO_LABEL, PO_OPEN, ROLE_LABEL, round2, todayWib } from './domain';
import type { DemoDb, MovementRow, OpnameRow, PoRow, ProductRow, UserRow } from './types';

export interface DemoRequest {
    method: string;
    path: string;
    query: URLSearchParams;
    data: Record<string, unknown>;
    files: Record<string, File[]>;
    partial: string[] | null;
}
type Props = Record<string, unknown>;
type Flash = { success?: string; error?: string };
type Result =
    | { page: string; props: Props }
    | { redirect: string; flash?: Flash }
    | { back: true; flash?: Flash }
    | { errors: Record<string, string> }
    | { status: number };

class Forbidden extends Error {}
class NotFound extends Error {}

const UNITS = ['pcs', 'box', 'pak', 'rim', 'roll', 'botol', 'liter', 'kg', 'meter', 'set', 'unit'];
const iso = (t: number | null | undefined) => (t ? new Date(t).toISOString() : null);
const str = (v: unknown) => (typeof v === 'string' ? v.trim() : v === null || v === undefined ? '' : String(v));
const num = (v: unknown) => (v === null || v === undefined || v === '' ? null : Number(v));
const bool = (v: unknown) => v === true || v === 1 || v === '1' || v === 'true';
const byName = <T extends { name: string }>(a: T, b: T) => a.name.localeCompare(b.name, 'id');

export class DemoServer {
    inv: Inventory;
    private flash: Flash = {};
    /** URL halaman terakhir (untuk "redirect back"). */
    lastPath = '/';

    constructor(public db: DemoDb) {
        this.inv = new Inventory(db);
    }

    /** Ganti seluruh data (tombol "Reset" di bilah demo). */
    reset(db: DemoDb) {
        this.db = db;
        this.inv = new Inventory(db);
        this.lastPath = '/';
    }

    // ================= Infrastruktur =================
    private me(): UserRow | undefined {
        return this.db.users.find((u) => u.id === this.db.sessionUserId && u.is_active);
    }
    private userName(id: number | null) {
        return this.db.users.find((u) => u.id === id)?.name ?? '-';
    }
    private only(...roles: Role[]) {
        const u = this.me()!;
        if (!roles.includes(u.role)) throw new Forbidden();
        return u;
    }
    private find<T extends { id: number }>(rows: T[], id: string | number): T {
        const row = rows.find((x) => x.id === Number(id));
        if (!row) throw new NotFound();
        return row;
    }
    private wh(id: number) {
        return this.db.warehouses.find((w) => w.id === id)!;
    }
    private sup(id: number) {
        return this.db.suppliers.find((s) => s.id === id)!;
    }

    shared(): Props {
        const u = this.me();
        const flash = { success: this.flash.success ?? null, error: this.flash.error ?? null };
        this.flash = {};
        return {
            app: { name: 'Inventori Gudang' },
            auth: { user: u ? { id: u.id, name: u.name, email: u.email, role: u.role, role_label: ROLE_LABEL[u.role], department: u.department } : null },
            unreadNotifications: u ? this.db.notifications.filter((n) => n.user_id === u.id && !n.read_at).length : 0,
            flash,
            errors: {},
        };
    }

    /** Proses satu request; hasilnya selalu halaman Inertia {component, props, path}. */
    handle(req: DemoRequest): { component: string; props: Props; path: string; status: number } {
        const guestOnly = req.path === '/login';
        if (!this.me() && !guestOnly) return this.render('/login');
        if (this.me() && guestOnly && req.method === 'GET') return this.render('/');

        let result: Result;
        try {
            result = this.route(req);
        } catch (e) {
            if (e instanceof DomainError) result = { errors: { [e.field]: e.message } };
            else if (e instanceof Forbidden) result = { status: 403 };
            else if (e instanceof NotFound) result = { status: 404 };
            else throw e;
        }

        if ('page' in result) {
            if (req.method === 'GET') this.lastPath = req.path + (req.query.toString() ? `?${req.query}` : '');
            const all = { ...this.shared(), ...result.props };
            const props = req.partial ? Object.fromEntries(Object.entries(all).filter(([k]) => req.partial!.includes(k) || k === 'errors')) : all;
            return { component: result.page, props, path: this.lastPath, status: 200 };
        }
        if ('errors' in result) {
            const page = this.render(this.lastPath);
            page.props.errors = result.errors;
            return page;
        }
        if ('status' in result) return { component: 'Error', props: { ...this.shared(), status: result.status }, path: req.path, status: result.status };
        if (result.flash) this.flash = result.flash;
        return this.render('redirect' in result ? result.redirect : this.lastPath);
    }

    private render(pathWithQuery: string) {
        const [path, qs] = pathWithQuery.split('?');
        return this.handle({ method: 'GET', path, query: new URLSearchParams(qs ?? ''), data: {}, files: {}, partial: null });
    }

    private route(r: DemoRequest): Result {
        const M = r.method;
        const is = (method: string, re: RegExp) => (M === method ? r.path.match(re) : null);
        let x: RegExpMatchArray | null;
        const A = ['admin'] as Role[];
        const AP = ['admin', 'purchasing'] as Role[];
        const AW = ['admin', 'warehouse'] as Role[];

        if (is('GET', /^\/login$/)) return { page: 'Auth/Login', props: {} };
        if (is('POST', /^\/login$/)) return this.login(r);
        if (is('POST', /^\/logout$/)) {
            this.db.sessionUserId = null;
            return { redirect: '/login' };
        }
        if (is('GET', /^\/$/)) return this.dashboard();

        // Barang & pemasok
        if (is('GET', /^\/products$/)) return this.productIndex(r);
        if (is('GET', /^\/products\/create$/)) return this.only(...AP) && this.productForm(null);
        if (is('POST', /^\/products$/)) return this.only(...AP) && this.productSave(null, r);
        if ((x = is('GET', /^\/products\/(\d+)\/edit$/))) return this.only(...AP) && this.productForm(Number(x[1]));
        if ((x = is('PUT', /^\/products\/(\d+)$/))) return this.only(...AP) && this.productSave(Number(x[1]), r);
        if ((x = is('GET', /^\/products\/(\d+)$/))) return this.productShow(Number(x[1]), r);
        if (is('GET', /^\/suppliers$/)) return this.supplierIndex(r);
        if (is('POST', /^\/suppliers$/)) return this.only(...AP) && this.supplierSave(null, r);
        if ((x = is('PUT', /^\/suppliers\/(\d+)$/))) return this.only(...AP) && this.supplierSave(Number(x[1]), r);

        // Purchase order
        if (is('GET', /^\/purchase-orders$/)) return this.poIndex(r);
        if (is('GET', /^\/purchase-orders\/create$/)) return this.only(...AP) && this.poForm(null, r);
        if (is('POST', /^\/purchase-orders$/)) return this.only(...AP) && this.poSave(null, r);
        if ((x = is('GET', /^\/purchase-orders\/(\d+)$/))) return this.poShow(Number(x[1]));
        if ((x = is('GET', /^\/purchase-orders\/(\d+)\/edit$/))) return this.poForm(Number(x[1]), r);
        if ((x = is('PUT', /^\/purchase-orders\/(\d+)$/))) return this.poSave(Number(x[1]), r);
        if ((x = is('POST', /^\/purchase-orders\/(\d+)\/(submit|approve|reject|cancel|receive)$/))) return this.poAction(Number(x[1]), x[2], r);

        // Dokumen gudang
        if (is('GET', /^\/issues$/)) return this.issueIndex(r);
        if (is('GET', /^\/issues\/create$/)) return this.only(...AW) && this.stockForm('Issues/Form');
        if (is('POST', /^\/issues$/)) return this.only(...AW) && this.issueStore(r);
        if ((x = is('GET', /^\/issues\/(\d+)$/))) return this.issueShow(Number(x[1]));
        if (is('GET', /^\/transfers$/)) return this.transferIndex(r);
        if (is('GET', /^\/transfers\/create$/)) return this.only(...AW) && this.stockForm('Transfers/Form');
        if (is('POST', /^\/transfers$/)) return this.only(...AW) && this.transferStore(r);
        if ((x = is('GET', /^\/transfers\/(\d+)$/))) return this.transferShow(Number(x[1]));
        if (is('GET', /^\/opnames$/)) return this.opnameIndex();
        if (is('POST', /^\/opnames$/)) return this.only(...AW) && this.opnameStart(r);
        if ((x = is('GET', /^\/opnames\/(\d+)$/))) return this.opnameShow(Number(x[1]));
        if ((x = is('PUT', /^\/opnames\/(\d+)\/counts$/))) return this.only(...AW) && this.opnameCounts(Number(x[1]), r);
        if ((x = is('POST', /^\/opnames\/(\d+)\/cancel$/))) return this.only(...AW) && this.opnameCancel(Number(x[1]));
        if ((x = is('POST', /^\/opnames\/(\d+)\/(post|reopen)$/))) return this.only(...A) && this.opnameManage(Number(x[1]), x[2]);

        // Notifikasi & profil
        if (is('GET', /^\/notifications$/)) return this.notifications(r);
        if (is('POST', /^\/notifications\/read-all$/)) return this.readAll();
        if ((x = is('GET', /^\/notifications\/([\w-]+)$/))) return this.openNotification(x[1]);
        if (is('GET', /^\/profile$/)) return this.profile();
        if (is('PUT', /^\/profile\/password$/)) return this.password(r);

        // Khusus manajer
        if (is('GET', /^\/reports$/)) return this.only(...A) && this.reports(r);
        if (is('GET', /^\/admin\/users$/)) return this.only(...A) && this.users(r);
        if (is('POST', /^\/admin\/users$/)) return this.only(...A) && this.userSave(null, r);
        if ((x = is('PUT', /^\/admin\/users\/(\d+)$/))) return this.only(...A) && this.userSave(Number(x[1]), r);
        if (is('GET', /^\/admin\/warehouses$/)) return this.only(...A) && this.warehouses();
        if (is('POST', /^\/admin\/warehouses$/)) return this.only(...A) && this.warehouseSave(null, r);
        if ((x = is('PUT', /^\/admin\/warehouses\/(\d+)$/))) return this.only(...A) && this.warehouseSave(Number(x[1]), r);
        if (is('GET', /^\/admin\/categories$/)) return this.only(...A) && this.categories();
        if (is('POST', /^\/admin\/categories$/)) return this.only(...A) && this.categorySave(null, r);
        if ((x = is('PUT', /^\/admin\/categories\/(\d+)$/))) return this.only(...A) && this.categorySave(Number(x[1]), r);
        if ((x = is('DELETE', /^\/admin\/categories\/(\d+)$/))) return this.only(...A) && this.categoryDelete(Number(x[1]));
        return { status: 404 };
    }

    /** Bentuk paginator Laravel: {data, links, current_page, last_page, total, from, to}. */
    private paginate<T>(rows: T[], r: DemoRequest, perPage: number, path: string) {
        const page = Math.max(1, Number(r.query.get('page') ?? 1));
        const last = Math.max(1, Math.ceil(rows.length / perPage));
        const data = rows.slice((page - 1) * perPage, page * perPage);
        const q = (p: number) => {
            const s = new URLSearchParams(r.query);
            s.set('page', String(p));
            return `${path}?${s}`;
        };
        // Batasi jumlah tautan halaman seperti Laravel (halaman sekitar saat ini)
        const pages = Array.from({ length: last }, (_, i) => i + 1).filter((p) => p === 1 || p === last || Math.abs(p - page) <= 2);
        const links = [
            { url: page > 1 ? q(page - 1) : null, label: '&laquo; Sebelumnya', active: false },
            ...pages.map((p) => ({ url: q(p), label: String(p), active: p === page })),
            { url: page < last ? q(page + 1) : null, label: 'Berikutnya &raquo;', active: false },
        ];
        const from = rows.length ? (page - 1) * perPage + 1 : null;
        const to = rows.length ? Math.min(page * perPage, rows.length) : null;
        return { data, links, current_page: page, last_page: last, total: rows.length, from, to };
    }

    // ================= Pilihan dropdown (app/Support/Options.php) =================
    private optWarehouses(onlyActive = true) {
        return this.db.warehouses
            .filter((w) => !onlyActive || w.is_active)
            .sort((a, b) => a.code.localeCompare(b.code))
            .map((w) => ({ id: w.id, code: w.code, name: w.name }));
    }
    private optCategories() {
        return [...this.db.categories].sort(byName).map((c) => ({ id: c.id, name: c.name }));
    }
    private optSuppliers() {
        return this.db.suppliers
            .filter((s) => s.is_active)
            .sort(byName)
            .map((s) => ({ id: s.id, code: s.code, name: s.name, lead_time_days: s.lead_time_days }));
    }
    private optProducts() {
        return this.db.products
            .filter((p) => p.is_active)
            .sort(byName)
            .map((p) => ({ id: p.id, sku: p.sku, name: p.name, unit: p.unit, avg_cost: p.avg_cost, supplier_id: p.supplier_id }));
    }
    private stockMap() {
        const map: Record<number, Record<number, number>> = {};
        for (const s of this.db.stocks.filter((x) => x.quantity > 0)) (map[s.warehouse_id] ??= {})[s.product_id] = s.quantity;
        return map;
    }

    /** Validasi baris barang (padanan aturan items.* di Form Request). */
    private validItems(raw: unknown, withCost: boolean) {
        const items = Array.isArray(raw) ? (raw as Record<string, unknown>[]) : [];
        const errors: Record<string, string> = {};
        if (!items.length) errors.items = 'Daftar barang wajib diisi.';
        const seen = new Set<number>();
        items.forEach((l, i) => {
            const pid = num(l.product_id);
            const p = this.db.products.find((x) => x.id === pid);
            if (!pid) errors[`items.${i}.product_id`] = 'Barang wajib diisi.';
            else if (!p || !p.is_active) errors[`items.${i}.product_id`] = 'Barang yang dipilih tidak valid.';
            else if (seen.has(pid)) errors[`items.${i}.product_id`] = 'Barang yang sama tercantum lebih dari sekali.';
            if (pid) seen.add(pid);
            const qty = num(l.quantity);
            if (qty === null || !Number.isInteger(qty) || qty < 1) errors[`items.${i}.quantity`] = 'Jumlah minimal 1.';
            if (withCost) {
                const cost = num(l.unit_cost);
                if (cost === null || Number.isNaN(cost) || cost < 0) errors[`items.${i}.unit_cost`] = 'Harga satuan wajib diisi.';
            }
        });
        if (Object.keys(errors).length) throw Object.assign(new DomainError('items', ''), { all: errors });
        return items.map((l) => ({ product_id: Number(l.product_id), quantity: Number(l.quantity), unit_cost: Number(l.unit_cost ?? 0) }));
    }

    // ================= Auth & profil =================
    private login(r: DemoRequest): Result {
        const email = str(r.data.email).toLowerCase();
        const u = this.db.users.find((x) => x.email.toLowerCase() === email);
        const errors: Record<string, string> = {};
        if (!email) errors.email = 'Email wajib diisi.';
        if (!r.data.password) errors.password = 'Password wajib diisi.';
        if (Object.keys(errors).length) return { errors };
        if (!u || !u.is_active || u.password !== r.data.password) return { errors: { email: 'Email atau password salah.' } };
        this.db.sessionUserId = u.id;
        return { redirect: '/' };
    }
    private profile(): Result {
        const u = this.me()!;
        return {
            page: 'Profile/Edit',
            props: { profile: { name: u.name, email: u.email, department: u.department, phone: u.phone, role: ROLE_LABEL[u.role] } },
        };
    }
    private password(r: DemoRequest): Result {
        const u = this.me()!;
        const pw = str(r.data.password);
        if (r.data.current_password !== u.password) return { errors: { current_password: 'Password saat ini salah.' } };
        if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) return { errors: { password: 'Password minimal 8 karakter, berisi huruf dan angka.' } };
        if (pw !== r.data.password_confirmation) return { errors: { password: 'Konfirmasi password tidak cocok.' } };
        u.password = pw;
        return { back: true, flash: { success: 'Password berhasil diganti.' } };
    }

    // ================= Dashboard =================
    private value(warehouseId?: number) {
        return round2(
            this.db.stocks
                .filter((s) => !warehouseId || s.warehouse_id === warehouseId)
                .reduce((sum, s) => sum + s.quantity * (this.db.products.find((p) => p.id === s.product_id)?.avg_cost ?? 0), 0),
        );
    }
    private dashboard(): Result {
        const u = this.me()!;
        const open = this.db.purchase_orders.filter((po) => PO_OPEN.includes(po.status));

        // Arus barang 30 hari (penerimaan vs pengeluaran)
        const labels: string[] = [];
        for (let i = 29; i >= 0; i--) labels.push(addDays(todayWib(), -i));
        const inMap: Record<string, number> = {};
        const outMap: Record<string, number> = {};
        for (const m of this.db.movements) {
            const day = todayWib(m.created_at);
            if (m.type === 'receipt') inMap[day] = (inMap[day] ?? 0) + Math.abs(m.quantity) * m.unit_cost;
            if (m.type === 'issue') outMap[day] = (outMap[day] ?? 0) + Math.abs(m.quantity) * m.unit_cost;
        }

        const low = this.db.products
            .filter((p) => this.inv.isLow(p))
            .map((p) => ({ p, total: this.inv.totalStock(p.id) }))
            .sort((a, b) => a.total / Math.max(a.p.min_stock, 1) - b.total / Math.max(b.p.min_stock, 1))
            .slice(0, 8)
            .map(({ p, total }) => ({
                id: p.id,
                sku: p.sku,
                name: p.name,
                unit: p.unit,
                total_stock: total,
                min_stock: p.min_stock,
                suggested_qty: this.inv.suggestedQty(p, total),
                supplier: p.supplier_id ? this.sup(p.supplier_id).name : null,
                supplier_id: p.supplier_id,
            }));

        const recent = [...this.db.movements]
            .sort((a, b) => b.id - a.id)
            .slice(0, 8)
            .map((m) => {
                const p = this.db.products.find((x) => x.id === m.product_id)!;
                return {
                    id: m.id,
                    created_at: iso(m.created_at),
                    type: m.type,
                    type_label: MOVEMENT_LABEL[m.type],
                    product_id: p.id,
                    product: p.name,
                    unit: p.unit,
                    warehouse: this.wh(m.warehouse_id).code,
                    quantity: m.quantity,
                    reference: m.reference,
                };
            });

        // Tugas per peran (lihat DashboardController::tasksFor)
        const tasks: { kind: string; id: number; title: string; subtitle: string }[] = [];
        const poTask = (po: PoRow, hint: string) => ({ kind: 'po', id: po.id, title: po.number, subtitle: `${this.sup(po.supplier_id).name} · ${hint}` });
        const isOverdue = (po: PoRow) => !!po.expected_date && canReceive(po.status) && po.expected_date < todayWib();
        if (u.role === 'admin') {
            this.db.purchase_orders
                .filter((po) => po.status === 'submitted' && po.created_by !== u.id)
                .slice(0, 5)
                .forEach((po) => tasks.push(poTask(po, 'perlu disetujui')));
            this.db.opnames
                .filter((o) => o.status === 'submitted')
                .slice(0, 5)
                .forEach((o) => tasks.push({ kind: 'opname', id: o.id, title: o.number, subtitle: `${this.wh(o.warehouse_id).name} · perlu diposting` }));
        }
        if (u.role === 'purchasing') {
            this.db.purchase_orders
                .filter((po) => po.status === 'draft' && po.created_by === u.id)
                .sort((a, b) => b.id - a.id)
                .slice(0, 5)
                .forEach((po) => tasks.push(poTask(po, 'draf belum diajukan')));
        }
        if (u.role === 'admin' || u.role === 'warehouse') {
            this.db.purchase_orders
                .filter((po) => canReceive(po.status))
                .sort((a, b) => (a.expected_date ?? '').localeCompare(b.expected_date ?? ''))
                .slice(0, 5)
                .forEach((po) => tasks.push(poTask(po, `menunggu barang datang${isOverdue(po) ? ' (terlambat)' : ''}`)));
        }
        if (u.role === 'warehouse') {
            this.db.opnames
                .filter((o) => o.status === 'counting')
                .slice(0, 5)
                .forEach((o) => tasks.push({ kind: 'opname', id: o.id, title: o.number, subtitle: `${this.wh(o.warehouse_id).name} · sedang dihitung` }));
        }

        return {
            page: 'Dashboard',
            props: {
                stats: {
                    inventory_value: this.value(),
                    active_products: this.db.products.filter((p) => p.is_active).length,
                    low_stock: this.db.products.filter((p) => this.inv.isLow(p)).length,
                    open_po: open.length,
                    open_po_value: round2(open.reduce((s, po) => s + po.total, 0)),
                },
                valueByWarehouse: [...this.db.warehouses]
                    .sort((a, b) => a.code.localeCompare(b.code))
                    .map((w) => ({ code: w.code, name: w.name, value: this.value(w.id) })),
                flow: { labels, in: labels.map((d) => round2(inMap[d] ?? 0)), out: labels.map((d) => round2(outMap[d] ?? 0)) },
                lowStock: low,
                recentMovements: recent,
                tasks,
            },
        };
    }

    // ================= Barang =================
    private productIndex(r: DemoRequest): Result {
        const filters = { q: r.query.get('q') ?? '', category: num(r.query.get('category')), status: r.query.get('status') || 'active' };
        const term = filters.q.toLowerCase();
        const rows = this.db.products
            .filter((p) => !term || p.name.toLowerCase().includes(term) || p.sku.toLowerCase().includes(term))
            .filter((p) => !filters.category || p.category_id === filters.category)
            .filter((p) =>
                filters.status === 'active' ? p.is_active : filters.status === 'inactive' ? !p.is_active : filters.status === 'low' ? this.inv.isLow(p) : true,
            )
            .sort(byName)
            .map((p) => {
                const total = this.inv.totalStock(p.id);
                return {
                    id: p.id,
                    sku: p.sku,
                    name: p.name,
                    unit: p.unit,
                    category: this.db.categories.find((c) => c.id === p.category_id)?.name,
                    min_stock: p.min_stock,
                    avg_cost: p.avg_cost,
                    total_stock: total,
                    is_low: p.min_stock > 0 && total <= p.min_stock,
                    is_active: p.is_active,
                    stocks: Object.fromEntries(this.db.stocks.filter((s) => s.product_id === p.id).map((s) => [s.warehouse_id, s.quantity])),
                };
            });
        return {
            page: 'Products/Index',
            props: {
                products: this.paginate(rows, r, 20, '/products'),
                filters,
                warehouses: this.optWarehouses(),
                categories: this.optCategories(),
                canManage: ['admin', 'purchasing'].includes(this.me()!.role),
            },
        };
    }
    private productShow(id: number, r: DemoRequest): Result {
        const p = this.find(this.db.products, id);
        const warehouseFilter = num(r.query.get('warehouse'));
        const stocks = [...this.db.warehouses]
            .sort((a, b) => a.code.localeCompare(b.code))
            .map((w) => ({ warehouse: { id: w.id, code: w.code, name: w.name }, quantity: this.inv.qtyAt(p.id, w.id) }));
        const total = stocks.reduce((s, x) => s + x.quantity, 0);
        const onOrder = this.db.po_items
            .filter((i) => i.product_id === p.id && canReceive(this.db.purchase_orders.find((po) => po.id === i.purchase_order_id)!.status))
            .reduce((s, i) => s + i.quantity - i.received_quantity, 0);
        const movements = this.db.movements
            .filter((m) => m.product_id === p.id && (!warehouseFilter || m.warehouse_id === warehouseFilter))
            .sort((a, b) => b.id - a.id)
            .map((m) => this.movementRow(m));
        return {
            page: 'Products/Show',
            props: {
                product: {
                    id: p.id,
                    sku: p.sku,
                    name: p.name,
                    unit: p.unit,
                    min_stock: p.min_stock,
                    reorder_qty: p.reorder_qty,
                    description: p.description,
                    is_active: p.is_active,
                    avg_cost: p.avg_cost,
                    category: this.db.categories.find((c) => c.id === p.category_id)?.name,
                    supplier: p.supplier_id ? this.sup(p.supplier_id).name : null,
                    total_stock: total,
                    stock_value: round2(total * p.avg_cost),
                    on_order: onOrder,
                    is_low: p.min_stock > 0 && total <= p.min_stock,
                    suggested_qty: this.inv.suggestedQty(p, total),
                },
                stocks,
                movements: this.paginate(movements, r, 15, `/products/${p.id}`),
                warehouseFilter,
                canManage: ['admin', 'purchasing'].includes(this.me()!.role),
            },
        };
    }
    private movementRow(m: MovementRow) {
        return {
            id: m.id,
            created_at: iso(m.created_at),
            type: m.type,
            type_label: MOVEMENT_LABEL[m.type],
            warehouse: this.wh(m.warehouse_id).code,
            quantity: m.quantity,
            unit_cost: m.unit_cost,
            balance_after: m.balance_after,
            reference: m.reference,
            user: this.userName(m.user_id),
        };
    }
    private productForm(id: number | null): Result {
        const p = id ? this.find(this.db.products, id) : null;
        return {
            page: 'Products/Form',
            props: {
                categories: this.optCategories(),
                suppliers: this.optSuppliers(),
                units: UNITS,
                product: p
                    ? {
                          id: p.id,
                          sku: p.sku,
                          name: p.name,
                          category_id: p.category_id,
                          supplier_id: p.supplier_id,
                          unit: p.unit,
                          min_stock: p.min_stock,
                          reorder_qty: p.reorder_qty,
                          description: p.description,
                          is_active: p.is_active,
                      }
                    : null,
            },
        };
    }
    private productSave(id: number | null, r: DemoRequest): Result {
        const d = r.data;
        const sku = str(d.sku).toUpperCase();
        const errors: Record<string, string> = {};
        if (!sku) errors.sku = 'SKU wajib diisi.';
        else if (!/^[A-Z0-9-]+$/.test(sku)) errors.sku = 'SKU hanya boleh berisi huruf, angka, dan tanda minus.';
        else if (this.db.products.some((p) => p.sku === sku && p.id !== id)) errors.sku = 'SKU sudah digunakan.';
        if (str(d.name).length < 3) errors.name = 'Nama barang minimal 3 karakter.';
        if (!num(d.category_id)) errors.category_id = 'Kategori wajib diisi.';
        if (!UNITS.includes(str(d.unit))) errors.unit = 'Satuan yang dipilih tidak valid.';
        if ((num(d.min_stock) ?? -1) < 0) errors.min_stock = 'Stok minimum minimal 0.';
        if ((num(d.reorder_qty) ?? -1) < 0) errors.reorder_qty = 'Jumlah pesan ulang minimal 0.';
        if (Object.keys(errors).length) return { errors };
        const data = {
            sku,
            name: str(d.name),
            category_id: Number(d.category_id),
            supplier_id: num(d.supplier_id),
            unit: str(d.unit),
            min_stock: Number(d.min_stock),
            reorder_qty: Number(d.reorder_qty),
            description: str(d.description) || null,
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (id) {
            Object.assign(this.find(this.db.products, id), data);
            return { redirect: `/products/${id}`, flash: { success: 'Data barang diperbarui.' } };
        }
        const p: ProductRow = { id: this.db.seq++, avg_cost: 0, ...data };
        this.db.products.push(p);
        return { redirect: `/products/${p.id}`, flash: { success: `Barang ${p.sku} ditambahkan.` } };
    }

    // ================= Pemasok =================
    private supplierIndex(r: DemoRequest): Result {
        const q = r.query.get('q') ?? '';
        const t = q.toLowerCase();
        const rows = this.db.suppliers
            .filter((s) => !t || [s.name, s.code, s.contact_person ?? ''].some((v) => v.toLowerCase().includes(t)))
            .sort(byName)
            .map((s) => ({
                ...s,
                products_count: this.db.products.filter((p) => p.supplier_id === s.id).length,
                open_po_count: this.db.purchase_orders.filter((po) => po.supplier_id === s.id && PO_OPEN.includes(po.status)).length,
            }));
        return {
            page: 'Suppliers/Index',
            props: { suppliers: this.paginate(rows, r, 15, '/suppliers'), filters: { q }, canManage: ['admin', 'purchasing'].includes(this.me()!.role) },
        };
    }
    private supplierSave(id: number | null, r: DemoRequest): Result {
        const d = r.data;
        const code = str(d.code).toUpperCase();
        const errors: Record<string, string> = {};
        if (!code) errors.code = 'Kode wajib diisi.';
        else if (this.db.suppliers.some((s) => s.code === code && s.id !== id)) errors.code = 'Kode sudah digunakan.';
        if (str(d.name).length < 3) errors.name = 'Nama pemasok minimal 3 karakter.';
        const lead = num(d.lead_time_days);
        if (lead === null || lead < 0 || lead > 90) errors.lead_time_days = 'Lama pengiriman harus antara 0 dan 90.';
        if (Object.keys(errors).length) return { errors };
        const data = {
            code,
            name: str(d.name),
            contact_person: str(d.contact_person) || null,
            phone: str(d.phone) || null,
            email: str(d.email) || null,
            address: str(d.address) || null,
            lead_time_days: lead!,
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (id) Object.assign(this.find(this.db.suppliers, id), data);
        else this.db.suppliers.push({ id: this.db.seq++, ...data });
        return { back: true, flash: { success: id ? 'Data pemasok diperbarui.' : `Pemasok ${data.name} ditambahkan.` } };
    }

    // ================= Purchase order =================
    private poSummary(po: PoRow) {
        return {
            id: po.id,
            number: po.number,
            status: po.status,
            status_label: PO_LABEL[po.status],
            supplier_name: this.sup(po.supplier_id).name,
            warehouse_code: this.wh(po.warehouse_id).code,
            creator: this.userName(po.created_by),
            order_date: po.order_date,
            expected_date: po.expected_date,
            is_overdue: !!po.expected_date && canReceive(po.status) && po.expected_date < todayWib(),
            total: po.total,
            items_count: this.db.po_items.filter((i) => i.purchase_order_id === po.id).length,
        };
    }
    private poIndex(r: DemoRequest): Result {
        const filters = { q: r.query.get('q') ?? '', status: r.query.get('status') || 'open', supplier: num(r.query.get('supplier')) };
        const t = filters.q.toLowerCase();
        const rows = this.db.purchase_orders
            .filter((po) => !t || po.number.toLowerCase().includes(t) || this.sup(po.supplier_id).name.toLowerCase().includes(t))
            .filter((po) =>
                filters.status === 'open' ? ['draft', ...PO_OPEN].includes(po.status) : filters.status === 'all' ? true : po.status === filters.status,
            )
            .filter((po) => !filters.supplier || po.supplier_id === filters.supplier)
            .sort((a, b) => b.id - a.id)
            .map((po) => this.poSummary(po));
        return {
            page: 'PurchaseOrders/Index',
            props: {
                orders: this.paginate(rows, r, 15, '/purchase-orders'),
                filters,
                statuses: (Object.keys(PO_LABEL) as PoStatus[]).map((value) => ({ value, label: PO_LABEL[value] })),
                suppliers: this.optSuppliers(),
                canCreate: ['admin', 'purchasing'].includes(this.me()!.role),
            },
        };
    }
    private canUpdatePo(u: UserRow, po: PoRow) {
        return po.status === 'draft' && (u.role === 'admin' || (u.role === 'purchasing' && po.created_by === u.id));
    }
    private poForm(id: number | null, r: DemoRequest): Result {
        const u = this.me()!;
        const po = id ? this.find(this.db.purchase_orders, id) : null;
        if (po && !this.canUpdatePo(u, po)) throw new Forbidden();
        const supplier = num(r.query.get('supplier')) ?? po?.supplier_id;
        return {
            page: 'PurchaseOrders/Form',
            props: {
                suppliers: this.optSuppliers(),
                warehouses: this.optWarehouses(),
                products: this.optProducts(),
                order: po
                    ? {
                          id: po.id,
                          number: po.number,
                          supplier_id: po.supplier_id,
                          warehouse_id: po.warehouse_id,
                          order_date: po.order_date,
                          expected_date: po.expected_date,
                          notes: po.notes,
                          items: this.db.po_items
                              .filter((i) => i.purchase_order_id === po.id)
                              .map((i) => ({ product_id: i.product_id, quantity: i.quantity, unit_cost: i.unit_cost })),
                      }
                    : null,
                // Prop opsional: hanya dikirim saat partial reload memintanya
                ...(r.partial?.includes('suggestions') && supplier ? { suggestions: this.inv.suggestionsFor(supplier) } : {}),
            },
        };
    }
    private poSave(id: number | null, r: DemoRequest): Result {
        const u = this.me()!;
        const d = r.data;
        const errors: Record<string, string> = {};
        if (!this.db.suppliers.some((s) => s.id === num(d.supplier_id) && s.is_active)) errors.supplier_id = 'Pemasok wajib diisi.';
        if (!this.db.warehouses.some((w) => w.id === num(d.warehouse_id) && w.is_active)) errors.warehouse_id = 'Gudang tujuan wajib diisi.';
        if (!str(d.order_date)) errors.order_date = 'Tanggal PO wajib diisi.';
        if (str(d.expected_date) && str(d.expected_date) < str(d.order_date))
            errors.expected_date = 'Perkiraan tiba harus tanggal setelah atau sama dengan tanggal PO.';
        let items: ReturnType<DemoServer['validItems']> = [];
        try {
            items = this.validItems(d.items, true);
        } catch (e) {
            Object.assign(errors, (e as { all: Record<string, string> }).all);
        }
        if (Object.keys(errors).length) return { errors };
        const data = {
            supplier_id: Number(d.supplier_id),
            warehouse_id: Number(d.warehouse_id),
            order_date: str(d.order_date),
            expected_date: str(d.expected_date) || null,
            notes: str(d.notes) || null,
            items,
        };

        let po: PoRow;
        if (id) {
            po = this.find(this.db.purchase_orders, id);
            if (!this.canUpdatePo(u, po)) throw new Forbidden();
            this.inv.updatePo(po, data);
        } else {
            po = this.inv.createPo(data, u);
        }
        if (bool(d.and_submit)) {
            this.inv.submitPo(po, u);
            return {
                redirect: `/purchase-orders/${po.id}`,
                flash: { success: id ? `${po.number} diajukan untuk persetujuan.` : `${po.number} dibuat dan diajukan untuk persetujuan.` },
            };
        }
        return { redirect: `/purchase-orders/${po.id}`, flash: { success: id ? 'Perubahan PO disimpan.' : `${po.number} disimpan sebagai draf.` } };
    }
    private poShow(id: number): Result {
        const u = this.me()!;
        const po = this.find(this.db.purchase_orders, id);
        const s = this.sup(po.supplier_id);
        const w = this.wh(po.warehouse_id);
        const items = this.db.po_items.filter((i) => i.purchase_order_id === po.id);
        const receipts = this.db.receipts.filter((r) => r.purchase_order_id === po.id).sort((a, b) => b.id - a.id);
        const product = (pid: number) => this.db.products.find((p) => p.id === pid)!;
        return {
            page: 'PurchaseOrders/Show',
            props: {
                order: {
                    ...this.poSummary(po),
                    notes: po.notes,
                    supplier: { id: s.id, code: s.code, name: s.name, contact_person: s.contact_person, phone: s.phone, email: s.email, address: s.address },
                    warehouse: { id: w.id, code: w.code, name: w.name },
                    approver: po.approved_by ? this.userName(po.approved_by) : null,
                    approved_at: iso(po.approved_at),
                    submitted_at: iso(po.submitted_at),
                    items: items.map((i) => {
                        const p = product(i.product_id);
                        return {
                            id: i.id,
                            product: { id: p.id, sku: p.sku, name: p.name, unit: p.unit },
                            quantity: i.quantity,
                            received_quantity: i.received_quantity,
                            remaining: Math.max(0, i.quantity - i.received_quantity),
                            unit_cost: i.unit_cost,
                            subtotal: round2(i.quantity * i.unit_cost),
                        };
                    }),
                    receipts: receipts.map((r) => ({
                        id: r.id,
                        number: r.number,
                        delivery_note: r.delivery_note,
                        notes: r.notes,
                        received_at: iso(r.received_at),
                        user: this.userName(r.user_id),
                        items: this.db.receipt_items
                            .filter((ri) => ri.goods_receipt_id === r.id)
                            .map((ri) => ({ product: product(ri.product_id).name, unit: product(ri.product_id).unit, quantity: ri.quantity })),
                    })),
                },
                can: {
                    update: this.canUpdatePo(u, po),
                    submit: this.canUpdatePo(u, po),
                    approve: u.role === 'admin' && po.status === 'submitted' && po.created_by !== u.id,
                    reject: u.role === 'admin' && po.status === 'submitted',
                    cancel: ['admin', 'purchasing'].includes(u.role) && ['draft', 'submitted', 'approved'].includes(po.status) && !receipts.length,
                    receive: ['admin', 'warehouse'].includes(u.role) && canReceive(po.status),
                },
                ownOrderPendingApproval: u.role === 'admin' && po.status === 'submitted' && po.created_by === u.id,
            },
        };
    }
    private poAction(id: number, action: string, r: DemoRequest): Result {
        const u = this.me()!;
        const po = this.find(this.db.purchase_orders, id);
        switch (action) {
            case 'submit':
                if (!this.canUpdatePo(u, po)) throw new Forbidden();
                this.inv.submitPo(po, u);
                return { back: true, flash: { success: `${po.number} diajukan untuk persetujuan.` } };
            case 'approve':
                if (!(u.role === 'admin' && po.status === 'submitted' && po.created_by !== u.id)) throw new Forbidden();
                this.inv.approvePo(po, u);
                return { back: true, flash: { success: `${po.number} disetujui.` } };
            case 'reject': {
                if (!(u.role === 'admin' && po.status === 'submitted')) throw new Forbidden();
                const reason = str(r.data.reason);
                if (reason.length < 5) return { errors: { reason: 'Alasan minimal 5 karakter.' } };
                this.inv.rejectPo(po, u, reason);
                return { back: true, flash: { success: `${po.number} dikembalikan ke pembuat.` } };
            }
            case 'cancel':
                if (!(['admin', 'purchasing'].includes(u.role) && ['draft', 'submitted', 'approved'].includes(po.status))) throw new Forbidden();
                if (this.db.receipts.some((x) => x.purchase_order_id === po.id))
                    return { back: true, flash: { error: 'PO yang sudah ada penerimaan barangnya tidak bisa dibatalkan.' } };
                this.inv.cancelPo(po);
                return { back: true, flash: { success: `${po.number} dibatalkan.` } };
            case 'receive': {
                if (!(['admin', 'warehouse'].includes(u.role) && canReceive(po.status))) throw new Forbidden();
                const raw = (r.data.quantities ?? {}) as Record<string, unknown>;
                const quantities: Record<number, number> = {};
                for (const [k, v] of Object.entries(raw)) if (num(v)) quantities[Number(k)] = Number(v);
                const receipt = this.inv.receivePo(po, quantities, str(r.data.delivery_note) || null, str(r.data.notes) || null, u);
                return { back: true, flash: { success: `${receipt.number} dicatat. Stok ${this.wh(po.warehouse_id).name} bertambah.` } };
            }
        }
        return { status: 404 };
    }

    // ================= Pengeluaran & transfer =================
    private stockForm(page: string): Result {
        return { page, props: { warehouses: this.optWarehouses(), products: this.optProducts(), stock: this.stockMap() } };
    }
    private itemsCountSum(items: { quantity: number }[]) {
        return { items_count: items.length, total_quantity: items.reduce((s, i) => s + i.quantity, 0) };
    }
    private issueIndex(r: DemoRequest): Result {
        const q = r.query.get('q') ?? '';
        const warehouse = num(r.query.get('warehouse'));
        const t = q.toLowerCase();
        const rows = this.db.issues
            .filter((i) => (!t || i.number.toLowerCase().includes(t) || i.recipient.toLowerCase().includes(t)) && (!warehouse || i.warehouse_id === warehouse))
            .sort((a, b) => b.id - a.id)
            .map((i) => ({
                id: i.id,
                number: i.number,
                warehouse: this.wh(i.warehouse_id).code,
                recipient: i.recipient,
                purpose: i.purpose,
                ...this.itemsCountSum(this.db.issue_items.filter((x) => x.stock_issue_id === i.id)),
                user: this.userName(i.user_id),
                issued_at: iso(i.issued_at),
            }));
        return {
            page: 'Issues/Index',
            props: {
                issues: this.paginate(rows, r, 15, '/issues'),
                filters: { q, warehouse },
                warehouses: this.optWarehouses(),
                canCreate: ['admin', 'warehouse'].includes(this.me()!.role),
            },
        };
    }
    private issueStore(r: DemoRequest): Result {
        const d = r.data;
        const errors: Record<string, string> = {};
        if (!this.db.warehouses.some((w) => w.id === num(d.warehouse_id) && w.is_active)) errors.warehouse_id = 'Gudang wajib diisi.';
        if (str(d.recipient).length < 2) errors.recipient = 'Penerima minimal 2 karakter.';
        let items: { product_id: number; quantity: number }[] = [];
        try {
            items = this.validItems(d.items, false);
        } catch (e) {
            Object.assign(errors, (e as { all: Record<string, string> }).all);
        }
        if (Object.keys(errors).length) return { errors };
        const issue = this.inv.createIssue(
            { warehouse_id: Number(d.warehouse_id), recipient: str(d.recipient), purpose: str(d.purpose) || null, items },
            this.me()!,
        );
        return { redirect: `/issues/${issue.id}`, flash: { success: `${issue.number} disimpan. Stok sudah dikurangi.` } };
    }
    private issueShow(id: number): Result {
        const i = this.find(this.db.issues, id);
        const w = this.wh(i.warehouse_id);
        return {
            page: 'Issues/Show',
            props: {
                issue: {
                    id: i.id,
                    number: i.number,
                    recipient: i.recipient,
                    purpose: i.purpose,
                    issued_at: iso(i.issued_at),
                    warehouse: { code: w.code, name: w.name },
                    user: this.userName(i.user_id),
                    items: this.db.issue_items
                        .filter((x) => x.stock_issue_id === i.id)
                        .map((x) => {
                            const p = this.db.products.find((pp) => pp.id === x.product_id)!;
                            return {
                                product: { id: p.id, sku: p.sku, name: p.name, unit: p.unit },
                                quantity: x.quantity,
                                unit_cost: x.unit_cost,
                                value: round2(x.quantity * x.unit_cost),
                            };
                        }),
                },
            },
        };
    }
    private transferIndex(r: DemoRequest): Result {
        const q = r.query.get('q') ?? '';
        const rows = this.db.transfers
            .filter((t) => !q || t.number.toLowerCase().includes(q.toLowerCase()))
            .sort((a, b) => b.id - a.id)
            .map((t) => ({
                id: t.id,
                number: t.number,
                from: this.wh(t.from_warehouse_id).code,
                to: this.wh(t.to_warehouse_id).code,
                notes: t.notes,
                ...this.itemsCountSum(this.db.transfer_items.filter((x) => x.stock_transfer_id === t.id)),
                user: this.userName(t.user_id),
                transferred_at: iso(t.transferred_at),
            }));
        return {
            page: 'Transfers/Index',
            props: { transfers: this.paginate(rows, r, 15, '/transfers'), filters: { q }, canCreate: ['admin', 'warehouse'].includes(this.me()!.role) },
        };
    }
    private transferStore(r: DemoRequest): Result {
        const d = r.data;
        const errors: Record<string, string> = {};
        const from = num(d.from_warehouse_id);
        const to = num(d.to_warehouse_id);
        if (!this.db.warehouses.some((w) => w.id === from && w.is_active)) errors.from_warehouse_id = 'Gudang asal wajib diisi.';
        if (!this.db.warehouses.some((w) => w.id === to && w.is_active)) errors.to_warehouse_id = 'Gudang tujuan wajib diisi.';
        else if (from === to) errors.to_warehouse_id = 'Gudang tujuan harus berbeda dengan gudang asal.';
        let items: { product_id: number; quantity: number }[] = [];
        try {
            items = this.validItems(d.items, false);
        } catch (e) {
            Object.assign(errors, (e as { all: Record<string, string> }).all);
        }
        if (Object.keys(errors).length) return { errors };
        const t = this.inv.createTransfer({ from_warehouse_id: from!, to_warehouse_id: to!, notes: str(d.notes) || null, items }, this.me()!);
        return { redirect: `/transfers/${t.id}`, flash: { success: `${t.number} disimpan.` } };
    }
    private transferShow(id: number): Result {
        const t = this.find(this.db.transfers, id);
        const from = this.wh(t.from_warehouse_id);
        const to = this.wh(t.to_warehouse_id);
        return {
            page: 'Transfers/Show',
            props: {
                transfer: {
                    id: t.id,
                    number: t.number,
                    notes: t.notes,
                    transferred_at: iso(t.transferred_at),
                    from: { code: from.code, name: from.name },
                    to: { code: to.code, name: to.name },
                    user: this.userName(t.user_id),
                    items: this.db.transfer_items
                        .filter((x) => x.stock_transfer_id === t.id)
                        .map((x) => {
                            const p = this.db.products.find((pp) => pp.id === x.product_id)!;
                            return { product: { id: p.id, sku: p.sku, name: p.name, unit: p.unit }, quantity: x.quantity };
                        }),
                },
            },
        };
    }

    // ================= Stock opname =================
    private opnameIndex(): Result {
        const rows = [...this.db.opnames]
            .sort((a, b) => b.id - a.id)
            .map((o) => {
                const items = this.db.opname_items.filter((i) => i.stock_opname_id === o.id);
                return {
                    id: o.id,
                    number: o.number,
                    warehouse: this.wh(o.warehouse_id).name,
                    status: o.status,
                    status_label: OPNAME_LABEL[o.status],
                    items_count: items.length,
                    counted_count: items.filter((i) => i.counted_quantity !== null).length,
                    creator: this.userName(o.created_by),
                    poster: o.posted_by ? this.userName(o.posted_by) : null,
                    created_at: iso(o.created_at),
                    posted_at: iso(o.posted_at),
                };
            });
        const fake = { query: new URLSearchParams() } as DemoRequest;
        return {
            page: 'Opnames/Index',
            props: {
                opnames: this.paginate(rows, fake, 50, '/opnames'),
                warehouses: this.optWarehouses(),
                categories: this.optCategories(),
                canCreate: ['admin', 'warehouse'].includes(this.me()!.role),
            },
        };
    }
    private opnameStart(r: DemoRequest): Result {
        const wid = num(r.data.warehouse_id);
        if (!this.db.warehouses.some((w) => w.id === wid && w.is_active)) return { errors: { warehouse_id: 'Gudang wajib diisi.' } };
        const o = this.inv.startOpname(wid!, num(r.data.category_id), str(r.data.notes) || null, this.me()!);
        return { redirect: `/opnames/${o.id}`, flash: { success: `${o.number} dibuat. Silakan isi hasil hitung fisik.` } };
    }
    private opnameShow(id: number): Result {
        const u = this.me()!;
        const o: OpnameRow = this.find(this.db.opnames, id);
        const w = this.wh(o.warehouse_id);
        const items = this.db.opname_items
            .filter((i) => i.stock_opname_id === o.id)
            .map((i) => {
                const p = this.db.products.find((pp) => pp.id === i.product_id)!;
                const diff = i.counted_quantity === null ? null : i.counted_quantity - i.system_quantity;
                return {
                    id: i.id,
                    product: { id: p.id, sku: p.sku, name: p.name, unit: p.unit },
                    system_quantity: i.system_quantity,
                    counted_quantity: i.counted_quantity,
                    difference: diff,
                    difference_value: diff === null ? null : round2(diff * p.avg_cost),
                };
            })
            .sort((a, b) => a.product.name.localeCompare(b.product.name, 'id'));
        return {
            page: 'Opnames/Show',
            props: {
                opname: {
                    id: o.id,
                    number: o.number,
                    notes: o.notes,
                    status: o.status,
                    status_label: OPNAME_LABEL[o.status],
                    warehouse: { code: w.code, name: w.name },
                    creator: this.userName(o.created_by),
                    poster: o.posted_by ? this.userName(o.posted_by) : null,
                    created_at: iso(o.created_at),
                    submitted_at: iso(o.submitted_at),
                    posted_at: iso(o.posted_at),
                    items,
                },
                can: {
                    count: ['admin', 'warehouse'].includes(u.role) && o.status === 'counting',
                    post: u.role === 'admin' && o.status === 'submitted',
                    cancel: (o.status === 'counting' || o.status === 'submitted') && (u.role === 'admin' || (o.status === 'counting' && o.created_by === u.id)),
                },
            },
        };
    }
    private opnameCounts(id: number, r: DemoRequest): Result {
        const counts = (r.data.counts ?? {}) as Record<number, number | null>;
        this.inv.saveCounts(id, counts);
        if (bool(r.data.and_submit)) {
            this.inv.submitOpname(id);
            return { back: true, flash: { success: 'Hasil hitung dikirim ke manajer untuk diposting.' } };
        }
        return { back: true, flash: { success: 'Hasil hitung disimpan.' } };
    }
    private opnameCancel(id: number): Result {
        const u = this.me()!;
        const o = this.find(this.db.opnames, id);
        if (!(u.role === 'admin' || (o.status === 'counting' && o.created_by === u.id))) throw new Forbidden();
        this.inv.cancelOpname(id);
        return { back: true, flash: { success: 'Stock opname dibatalkan.' } };
    }
    private opnameManage(id: number, action: string): Result {
        if (action === 'reopen') {
            this.inv.reopenOpname(id);
            return { back: true, flash: { success: 'Dikembalikan untuk dihitung ulang.' } };
        }
        const n = this.inv.postOpname(id, this.me()!);
        return { back: true, flash: { success: n > 0 ? `Diposting. ${n} barang disesuaikan.` : 'Diposting. Tidak ada selisih.' } };
    }

    // ================= Notifikasi =================
    private notifications(r: DemoRequest): Result {
        const u = this.me()!;
        const rows = this.db.notifications
            .filter((n) => n.user_id === u.id)
            .sort((a, b) => b.created_at - a.created_at)
            .map((n) => ({ id: n.id, data: n.data, read: Boolean(n.read_at), created_at: iso(n.created_at) }));
        return { page: 'Notifications/Index', props: { notifications: this.paginate(rows, r, 20, '/notifications') } };
    }
    private readAll(): Result {
        const u = this.me()!;
        this.db.notifications.filter((n) => n.user_id === u.id && !n.read_at).forEach((n) => (n.read_at = Date.now()));
        return { back: true, flash: { success: 'Semua notifikasi ditandai sudah dibaca.' } };
    }
    private openNotification(id: string): Result {
        const n = this.db.notifications.find((x) => x.id === id && x.user_id === this.me()!.id);
        if (!n) throw new NotFound();
        n.read_at = Date.now();
        const p = n.data.params ?? {};
        if (n.data.route === 'purchase-orders.show') return { redirect: `/purchase-orders/${p.purchase_order}` };
        if (n.data.route === 'products.show') return { redirect: `/products/${p.product}` };
        return { redirect: '/' };
    }

    // ================= Laporan =================
    private range(r: DemoRequest) {
        const to = r.query.get('to') || todayWib();
        const from = r.query.get('from') || addDays(to, -29);
        return { from, to };
    }
    private valuationRows(warehouse: number | null) {
        return this.db.stocks
            .filter((s) => s.quantity > 0 && (!warehouse || s.warehouse_id === warehouse))
            .map((s) => {
                const p = this.db.products.find((x) => x.id === s.product_id)!;
                return {
                    warehouse_code: this.wh(s.warehouse_id).code,
                    sku: p.sku,
                    name: p.name,
                    unit: p.unit,
                    category: this.db.categories.find((c) => c.id === p.category_id)!.name,
                    quantity: s.quantity,
                    avg_cost: p.avg_cost,
                };
            })
            .sort((a, b) => a.warehouse_code.localeCompare(b.warehouse_code) || a.name.localeCompare(b.name, 'id'));
    }
    private movementsIn(from: string, to: string, warehouse: number | null) {
        return this.db.movements.filter((m) => {
            const day = todayWib(m.created_at);
            return day >= from && day <= to && (!warehouse || m.warehouse_id === warehouse);
        });
    }
    private reports(r: DemoRequest): Result {
        const { from, to } = this.range(r);
        const warehouse = num(r.query.get('warehouse'));
        const rows = this.valuationRows(warehouse);
        const cats = new Map<string, { category: string; skus: Set<string>; quantity: number; value: number }>();
        for (const row of rows) {
            const c = cats.get(row.category) ?? { category: row.category, skus: new Set(), quantity: 0, value: 0 };
            c.skus.add(row.sku);
            c.quantity += row.quantity;
            c.value += row.quantity * row.avg_cost;
            cats.set(row.category, c);
        }
        const byCategory = [...cats.values()]
            .map((c) => ({ category: c.category, items: c.skus.size, quantity: c.quantity, value: round2(c.value) }))
            .sort((a, b) => b.value - a.value);

        const moves = this.movementsIn(from, to, warehouse);
        const movementSummary = (Object.keys(MOVEMENT_LABEL) as (keyof typeof MOVEMENT_LABEL)[]).map((type) => {
            const list = moves.filter((m) => m.type === type);
            return {
                type,
                label: MOVEMENT_LABEL[type],
                documents: new Set(list.map((m) => m.reference)).size,
                quantity: list.reduce((s, m) => s + m.quantity, 0),
                value: round2(list.reduce((s, m) => s + m.quantity * m.unit_cost, 0)),
            };
        });

        const top = new Map<number, { quantity: number; value: number }>();
        for (const m of moves.filter((x) => x.type === 'issue')) {
            const t = top.get(m.product_id) ?? { quantity: 0, value: 0 };
            t.quantity += -m.quantity;
            t.value += -m.quantity * m.unit_cost;
            top.set(m.product_id, t);
        }
        const topIssued = [...top.entries()]
            .sort((a, b) => b[1].value - a[1].value)
            .slice(0, 10)
            .map(([id, t]) => {
                const p = this.db.products.find((x) => x.id === id)!;
                return { id, sku: p.sku, name: p.name, unit: p.unit, quantity: t.quantity, value: round2(t.value) };
            });

        return {
            page: 'Reports/Index',
            props: {
                filters: { from, to, warehouse },
                warehouses: this.optWarehouses(false),
                valuation: { total: round2(byCategory.reduce((s, c) => s + c.value, 0)), byCategory },
                movementSummary,
                topIssued,
            },
        };
    }

    /** CSV untuk tombol unduh di halaman laporan (lihat ReportController). */
    exportCsv(kind: 'movements' | 'valuation', query: URLSearchParams): { filename: string; text: string } {
        // Cegah CSV/formula injection seperti ReportController::safeCell
        const safe = (v: unknown) => {
            const s = String(v ?? '');
            const guarded = typeof v === 'string' && Number.isNaN(Number(v)) && /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
            return /[",\n;]/.test(guarded) ? `"${guarded.replace(/"/g, '""')}"` : guarded;
        };
        const line = (cells: unknown[]) => cells.map(safe).join(',');
        const warehouse = num(query.get('warehouse'));
        if (kind === 'valuation') {
            const lines = [line(['Gudang', 'SKU', 'Barang', 'Kategori', 'Jumlah', 'Satuan', 'Harga Pokok Rata-rata', 'Nilai'])];
            for (const r of this.valuationRows(warehouse))
                lines.push(line([r.warehouse_code, r.sku, r.name, r.category, r.quantity, r.unit, r.avg_cost, round2(r.quantity * r.avg_cost)]));
            return { filename: `nilai-persediaan-${todayWib()}.csv`, text: '\uFEFF' + lines.join('\n') };
        }
        const { from, to } = this.range({ query } as DemoRequest);
        const lines = [line(['Tanggal', 'Dokumen', 'Jenis', 'Gudang', 'SKU', 'Barang', 'Jumlah', 'Satuan', 'Harga Pokok', 'Nilai', 'Saldo Gudang', 'Petugas'])];
        for (const m of [...this.movementsIn(from, to, warehouse)].sort((a, b) => a.id - b.id)) {
            const p = this.db.products.find((x) => x.id === m.product_id)!;
            const dt = new Date(m.created_at).toLocaleString('sv-SE', { timeZone: 'Asia/Jakarta' }).slice(0, 16);
            lines.push(
                line([
                    dt,
                    m.reference,
                    MOVEMENT_LABEL[m.type],
                    this.wh(m.warehouse_id).code,
                    p.sku,
                    p.name,
                    m.quantity,
                    p.unit,
                    m.unit_cost,
                    round2(m.quantity * m.unit_cost),
                    m.balance_after,
                    this.userName(m.user_id),
                ]),
            );
        }
        return { filename: `pergerakan-stok-${from}-sd-${to}.csv`, text: '\uFEFF' + lines.join('\n') };
    }

    // ================= Admin =================
    private users(r: DemoRequest): Result {
        const q = r.query.get('q') ?? '';
        const role = r.query.get('role') || null;
        const rows = this.db.users
            .filter((u) => (!q || u.name.toLowerCase().includes(q.toLowerCase()) || u.email.includes(q.toLowerCase())) && (!role || u.role === role))
            .sort(byName)
            .map((u) => ({
                id: u.id,
                name: u.name,
                email: u.email,
                department: u.department,
                phone: u.phone,
                is_active: u.is_active,
                role: u.role,
                role_label: ROLE_LABEL[u.role],
            }));
        return {
            page: 'Admin/Users',
            props: {
                users: this.paginate(rows, r, 15, '/admin/users'),
                filters: { q, role },
                roles: (Object.keys(ROLE_LABEL) as Role[]).map((value) => ({ value, label: ROLE_LABEL[value] })),
            },
        };
    }
    private userSave(id: number | null, r: DemoRequest): Result {
        const d = r.data;
        const me = this.me()!;
        const email = str(d.email).toLowerCase();
        const errors: Record<string, string> = {};
        if (str(d.name).length < 2) errors.name = 'Nama minimal 2 karakter.';
        if (!/^\S+@\S+\.\S+$/.test(email)) errors.email = 'Email harus berupa alamat email yang valid.';
        else if (this.db.users.some((u) => u.email === email && u.id !== id)) errors.email = 'Email sudah digunakan.';
        if (!(str(d.role) in ROLE_LABEL)) errors.role = 'Peran yang dipilih tidak valid.';
        const pw = str(d.password);
        if ((!id || pw) && (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw))) errors.password = 'Password minimal 8 karakter, berisi huruf dan angka.';
        if (id === me.id && (d.role !== 'admin' || d.is_active === false)) errors.role = 'Tidak bisa menurunkan peran atau menonaktifkan akun sendiri.';
        if (Object.keys(errors).length) return { errors };
        const data = {
            name: str(d.name),
            email,
            role: str(d.role) as Role,
            department: str(d.department) || null,
            phone: str(d.phone) || null,
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (id) Object.assign(this.find(this.db.users, id), data, pw ? { password: pw } : {});
        else this.db.users.push({ id: this.db.seq++, password: pw, ...data });
        return { back: true, flash: { success: id ? 'Pengguna diperbarui.' : 'Pengguna ditambahkan.' } };
    }
    private warehouses(): Result {
        return {
            page: 'Admin/Warehouses',
            props: {
                warehouses: [...this.db.warehouses]
                    .sort((a, b) => a.code.localeCompare(b.code))
                    .map((w) => {
                        const stocks = this.db.stocks.filter((s) => s.warehouse_id === w.id);
                        return {
                            ...w,
                            product_count: stocks.filter((s) => s.quantity > 0).length,
                            total_quantity: stocks.reduce((s, x) => s + x.quantity, 0),
                            value: this.value(w.id),
                        };
                    }),
            },
        };
    }
    private warehouseSave(id: number | null, r: DemoRequest): Result {
        const d = r.data;
        const code = str(d.code).toUpperCase();
        const errors: Record<string, string> = {};
        if (!code) errors.code = 'Kode wajib diisi.';
        else if (this.db.warehouses.some((w) => w.code === code && w.id !== id)) errors.code = 'Kode sudah digunakan.';
        if (str(d.name).length < 3) errors.name = 'Nama gudang minimal 3 karakter.';
        const active = d.is_active === undefined ? true : bool(d.is_active);
        if (id && !active && this.db.stocks.some((s) => s.warehouse_id === id && s.quantity > 0))
            errors.is_active = 'Pindahkan atau keluarkan semua barang sebelum menonaktifkan gudang.';
        if (Object.keys(errors).length) return { errors };
        const data = { code, name: str(d.name), address: str(d.address) || null, is_active: active };
        if (id) Object.assign(this.find(this.db.warehouses, id), data);
        else this.db.warehouses.push({ id: this.db.seq++, ...data });
        return { back: true, flash: { success: id ? 'Data gudang diperbarui.' : 'Gudang ditambahkan.' } };
    }
    private categories(): Result {
        return {
            page: 'Admin/Categories',
            props: {
                categories: [...this.db.categories]
                    .sort(byName)
                    .map((c) => ({ id: c.id, name: c.name, products_count: this.db.products.filter((p) => p.category_id === c.id).length })),
            },
        };
    }
    private categorySave(id: number | null, r: DemoRequest): Result {
        const name = str(r.data.name);
        if (name.length < 2) return { errors: { name: 'Nama kategori minimal 2 karakter.' } };
        if (this.db.categories.some((c) => c.name.toLowerCase() === name.toLowerCase() && c.id !== id))
            return { errors: { name: 'Nama kategori sudah digunakan.' } };
        if (id) this.find(this.db.categories, id).name = name;
        else this.db.categories.push({ id: this.db.seq++, name });
        return { back: true, flash: { success: id ? 'Kategori diperbarui.' : 'Kategori ditambahkan.' } };
    }
    private categoryDelete(id: number): Result {
        if (this.db.products.some((p) => p.category_id === id))
            return { back: true, flash: { error: 'Kategori yang masih dipakai barang tidak bisa dihapus.' } };
        this.db.categories = this.db.categories.filter((c) => c.id !== id);
        return { back: true, flash: { success: 'Kategori dihapus.' } };
    }
}
