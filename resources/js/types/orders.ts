export type OrderStatus = 'A' | 'P' | 'C';

export type ErpStatus = 'queued' | 'delivered' | 'accepted' | 'rejected';

export type Option = {
    value: string;
    label: string;
};

export type OrderSummary = {
    ulid: string;
    number: string;
    salesman_code: string;
    product_label: string;
    trans_date: string;
    require_date: string;
    is_urgent: boolean;
    status: OrderStatus;
    status_label: string;
    total_qty: number;
    erp_status: ErpStatus | null;
    erp_status_label: string | null;
    submitted_at: string | null;
};

export type CatalogProduct = {
    key: string;
    label: string;
    sub_category_code?: string;
    serial_no?: number;
    size_code?: string | null;
    description?: string | null;
    photo_url: string | null;
    weight_min: number | null;
    weight_max: number | null;
    is_dc: boolean;
    platform_tray: number | null;
    min_order: number | null;
    carat_ids: number[];
    search_text?: string;
    is_active: boolean;
    updated_at?: string | null;
};

export type OrderDetail = OrderSummary & {
    version: number;
    salesman_id: number;
    note: string | null;
    catalog_key: string;
    product: CatalogProduct;
    created_by: string;
    updated_by: string | null;
    updated_at: string | null;
    approved_by: string | null;
    approved_at: string | null;
    cancelled_by: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    erp_reference: string | null;
    erp_message: string | null;
    erp_synced_at: string | null;
};

export type Carat = {
    id: number;
    code: string;
    color: string;
};

export type GridRow = {
    customer_id: number;
    customer_code: string;
    purpose: string;
    sepuh_id: number | null;
    sepuh_label: string | null;
    note: string | null;
    qty: Record<string, number>;
    total: number;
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

export type Sepuh = {
    id: number;
    code: string | null;
    label: string;
};

export type OrderSettings = {
    require_date_months: number;
    max_backdate_days: number;
    max_qty_per_cell: number;
    max_lines: number;
    stock_code: string;
};

export type ReferenceData = {
    user?: string;
    salesmen: Salesman[];
    customers: Customer[];
    carats: Carat[];
    sepuh: Sepuh[];
    settings: OrderSettings;
    generated_at?: string;
};

/** Baris form grid: satu customer (0 = STOK) dengan qty per kadar. */
export type OrderLine = {
    customer_id: number;
    sepuh_id: number | null;
    note: string;
    qty: Record<string, number | null>;
};

export type OrderPayload = {
    client_key?: string;
    salesman_id?: number | null;
    catalog_key?: string;
    trans_date: string;
    require_date: string;
    is_urgent: boolean;
    note: string;
    lines: OrderLine[];
    version?: number;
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

export type HistoryEntry = {
    id: number;
    event: string;
    user: string;
    at: string;
    old: Record<string, unknown> | null;
    new: Record<string, unknown> | null;
};

export type AppNotification = {
    id: string;
    data: {
        kind: string;
        title: string;
        message: string;
        url: string;
        number?: string;
    };
    read_at: string | null;
    created_at: string | null;
};
