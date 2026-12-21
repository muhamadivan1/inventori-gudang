/** Tipe data yang dikirim controller Laravel ke halaman Vue. */
export type Role = 'admin' | 'purchasing' | 'warehouse';
export type PoStatus = 'draft' | 'submitted' | 'approved' | 'partially_received' | 'received' | 'cancelled';
export type OpnameStatus = 'counting' | 'submitted' | 'posted' | 'cancelled';
export type MovementType = 'receipt' | 'issue' | 'transfer_in' | 'transfer_out' | 'adjustment';

export interface Option<T = string> {
    value: T;
    label: string;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: Role;
    role_label: string;
    department: string | null;
}

export interface SharedProps {
    app: { name: string };
    auth: { user: AuthUser | null };
    unreadNotifications: number;
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

/** Hasil ->paginate() Laravel (tanpa API Resource). */
export interface Paginated<T> {
    data: T[];
    links: PageLink[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface PageLink {
    url: string | null;
    label: string;
    active: boolean;
}

// ---- Pilihan dropdown (lihat app/Support/Options.php) ----
export interface WarehouseOption {
    id: number;
    code: string;
    name: string;
}

export interface NamedOption {
    id: number;
    name: string;
}

export interface SupplierOption {
    id: number;
    code: string;
    name: string;
    lead_time_days: number;
}

export interface ProductOption {
    id: number;
    sku: string;
    name: string;
    unit: string;
    avg_cost: number;
    supplier_id: number | null;
}

/** [warehouse_id][product_id] = jumlah stok */
export type StockMap = Record<number, Record<number, number>>;

/** Satu baris barang di form dokumen. */
export interface LineItem {
    product_id: number | null;
    quantity: number | null;
    unit_cost?: number | null;
}

export interface Movement {
    id: number;
    created_at: string;
    type: MovementType;
    type_label: string;
    warehouse: string;
    quantity: number;
    unit_cost: number;
    balance_after: number;
    reference: string;
    user: string;
}
