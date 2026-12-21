/**
 * "Tabel" in-memory mode demo, mengikuti skema MySQL (lihat migrasi).
 * Waktu disimpan sebagai epoch ms, tanggal tanpa jam sebagai "YYYY-MM-DD".
 */
import type { MovementType, OpnameStatus, PoStatus, Role } from '@/types';

export interface UserRow {
    id: number;
    name: string;
    email: string;
    password: string;
    role: Role;
    department: string | null;
    phone: string | null;
    is_active: boolean;
}
export interface WarehouseRow {
    id: number;
    code: string;
    name: string;
    address: string | null;
    is_active: boolean;
}
export interface CategoryRow {
    id: number;
    name: string;
}
export interface SupplierRow {
    id: number;
    code: string;
    name: string;
    contact_person: string | null;
    phone: string | null;
    email: string | null;
    address: string | null;
    lead_time_days: number;
    is_active: boolean;
}
export interface ProductRow {
    id: number;
    sku: string;
    name: string;
    category_id: number;
    supplier_id: number | null;
    unit: string;
    min_stock: number;
    reorder_qty: number;
    avg_cost: number;
    description: string | null;
    is_active: boolean;
}
export interface StockRow {
    id: number;
    product_id: number;
    warehouse_id: number;
    quantity: number;
}
export interface PoRow {
    id: number;
    number: string;
    supplier_id: number;
    warehouse_id: number;
    status: PoStatus;
    order_date: string;
    expected_date: string | null;
    notes: string | null;
    total: number;
    created_by: number;
    approved_by: number | null;
    submitted_at: number | null;
    approved_at: number | null;
    created_at: number;
}
export interface PoItemRow {
    id: number;
    purchase_order_id: number;
    product_id: number;
    quantity: number;
    received_quantity: number;
    unit_cost: number;
}
export interface ReceiptRow {
    id: number;
    number: string;
    purchase_order_id: number;
    warehouse_id: number;
    delivery_note: string | null;
    notes: string | null;
    user_id: number;
    received_at: number;
}
export interface ReceiptItemRow {
    id: number;
    goods_receipt_id: number;
    purchase_order_item_id: number;
    product_id: number;
    quantity: number;
    unit_cost: number;
}
export interface IssueRow {
    id: number;
    number: string;
    warehouse_id: number;
    recipient: string;
    purpose: string | null;
    user_id: number;
    issued_at: number;
}
export interface IssueItemRow {
    id: number;
    stock_issue_id: number;
    product_id: number;
    quantity: number;
    unit_cost: number;
}
export interface TransferRow {
    id: number;
    number: string;
    from_warehouse_id: number;
    to_warehouse_id: number;
    notes: string | null;
    user_id: number;
    transferred_at: number;
}
export interface TransferItemRow {
    id: number;
    stock_transfer_id: number;
    product_id: number;
    quantity: number;
}
export interface OpnameRow {
    id: number;
    number: string;
    warehouse_id: number;
    status: OpnameStatus;
    notes: string | null;
    created_by: number;
    posted_by: number | null;
    created_at: number;
    submitted_at: number | null;
    posted_at: number | null;
}
export interface OpnameItemRow {
    id: number;
    stock_opname_id: number;
    product_id: number;
    system_quantity: number;
    counted_quantity: number | null;
}
export interface MovementRow {
    id: number;
    product_id: number;
    warehouse_id: number;
    type: MovementType;
    quantity: number;
    unit_cost: number;
    balance_after: number;
    reference: string;
    user_id: number;
    created_at: number;
}
export interface NotificationRow {
    id: string;
    user_id: number;
    data: { kind: string; title: string; message: string; route: string; params: Record<string, number> };
    read_at: number | null;
    created_at: number;
}

export interface DemoDb {
    users: UserRow[];
    warehouses: WarehouseRow[];
    categories: CategoryRow[];
    suppliers: SupplierRow[];
    products: ProductRow[];
    stocks: StockRow[];
    purchase_orders: PoRow[];
    po_items: PoItemRow[];
    receipts: ReceiptRow[];
    receipt_items: ReceiptItemRow[];
    issues: IssueRow[];
    issue_items: IssueItemRow[];
    transfers: TransferRow[];
    transfer_items: TransferItemRow[];
    opnames: OpnameRow[];
    opname_items: OpnameItemRow[];
    movements: MovementRow[];
    notifications: NotificationRow[];
    /** Penghitung id untuk baris baru (dibuat lebih besar dari semua id yang ada). */
    seq: number;
    sessionUserId: number | null;
}
