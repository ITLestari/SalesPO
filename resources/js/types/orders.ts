export type Option = {
    value: string;
    label: string;
};

/**
 * Qty per kadar dengan kunci id kadar ("6", "8", "16", "17"), mengikuti kolom
 * productorderitem (Carat6K, Carat8K, Carat16K, Carat17K).
 */
export type CaratQuantities = Record<string, number>;

/** Kolom kadar grid order (urut seperti formulir kertas). */
export type Carat = {
    id: number;
    code: string;
    color: string;
    column: string;
};

/** Satu PO = satu baris productorder + satu baris productorderitem (satu customer). */
export type OrderSummary = {
    id: number;
    number: string;
    created_at: string;
    created_by: string;
    product_id: number;
    product_label: string;
    salesman_id: number | null;
    salesman_code: string;
    customer_id: number | null;
    customer_label: string;
    qty: CaratQuantities;
    total_qty: number;
};

export type OrderListItem = OrderSummary & {
    can_update: boolean;
};

export type OrderProduct = {
    id: number;
    label: string;
    platform: number | null;
    photo_url: string | null;
    is_active: boolean;
};

export type OrderDetail = OrderSummary & {
    version: string;
    is_today: boolean;
    product: OrderProduct;
};

/** Kartu produk aktif di katalog perangkat (tabel product). */
export type CatalogProduct = {
    id: number;
    model: number;
    serial_no: number | null;
    label: string;
    platform: number | null;
    upload_date: string | null;
    photo_url: string | null;
    is_active: boolean;
};

export type GridRow = {
    customer_id: number;
    customer_label: string;
    qty: CaratQuantities;
    total: number;
    orders: number[];
};

export type Salesman = {
    id: number;
    code: string;
    name: string;
};

export type Customer = {
    id: number;
    code: string;
    name: string;
    salesman_id: number | null;
};

export type OrderSettings = {
    max_qty_per_cell: number;
    max_lines: number;
    stock_code: string;
};

export type ReferenceData = {
    user?: string;
    salesmen: Salesman[];
    customers: Customer[];
    carats: Carat[];
    settings: OrderSettings;
    generated_at?: string;
};

/** Baris form grid: satu customer (0 = STOK) dengan qty per kadar. */
export type OrderLine = {
    customer_id: number;
    qty: Record<string, number | null>;
};

export type OrderPayload = {
    client_key?: string;
    salesman_id?: number | null;
    product_id: number | null;
    lines: OrderLine[];
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** Item halaman "PO baru" (MPC/Admin), diturunkan dari productorder. */
export type NotificationItem = OrderSummary & {
    is_new: boolean;
    url: string;
};
