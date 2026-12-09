import type { Carat, Customer, OrderLine } from '@/types';

/**
 * Logika form grid PO (customer × kadar) yang dipakai halaman Buat & Ubah PO.
 * Baris disimpan sebagai map per customer_id (0 = STOK) agar urutan tampilan
 * mengikuti daftar customer salesman, seperti formulir kertas.
 */

export const STOCK_CUSTOMER_ID = 0;

export type LineMap = Record<string, OrderLine>;

export type RowErrors = {
    row?: string;
    sepuh?: string;
    note?: string;
    qty: Record<string, string>;
};

export type MappedErrors = {
    fields: Record<string, string>;
    rows: Record<string, RowErrors>;
    general: string[];
};

export type GridRowDef = {
    customerId: number;
    code: string;
    name: string;
    isStock: boolean;
};

export function emptyLine(customerId: number): OrderLine {
    return { customer_id: customerId, sepuh_id: null, note: '', qty: {} };
}

export function lineTotal(line: OrderLine | undefined): number {
    if (line === undefined) {
        return 0;
    }

    return Object.values(line.qty).reduce<number>(
        (sum, value) => sum + (value !== null && value > 0 ? value : 0),
        0,
    );
}

export function hasQty(line: OrderLine | undefined): boolean {
    return lineTotal(line) > 0;
}

export function hasContent(line: OrderLine | undefined): boolean {
    return (
        line !== undefined &&
        (hasQty(line) || line.sepuh_id !== null || line.note.trim() !== '')
    );
}

/** Baris grid: customer milik salesman (urut kode) lalu baris STOK di akhir. */
export function gridRows(
    customers: Customer[],
    salesmanId: number | null,
    stockCode: string,
): GridRowDef[] {
    const rows = customers
        .filter(
            (customer) =>
                salesmanId === null || customer.salesman_id === salesmanId,
        )
        .map((customer) => ({
            customerId: customer.id,
            code: customer.code,
            name: customer.name,
            isStock: false,
        }))
        .sort((a, b) => a.code.localeCompare(b.code, 'id'));

    rows.push({
        customerId: STOCK_CUSTOMER_ID,
        code: stockCode,
        name: 'Stok (tanpa customer)',
        isStock: true,
    });

    return rows;
}

function cleanLine(line: OrderLine): OrderLine {
    const qty: Record<string, number> = {};

    for (const [caratId, value] of Object.entries(line.qty)) {
        if (value !== null && Number.isInteger(value) && value > 0) {
            qty[caratId] = value;
        }
    }

    return {
        customer_id: line.customer_id,
        sepuh_id: line.sepuh_id,
        note: line.note.trim(),
        qty,
    };
}

/**
 * Ubah map baris menjadi array payload.
 * - onlyWithQty: untuk dikirim ke server (baris tanpa qty dibuang).
 * - tanpa opsi: untuk autosave draf (catatan/sepuh tanpa qty tetap disimpan).
 */
export function toPayloadLines(
    lines: LineMap,
    order: GridRowDef[],
    options: { onlyWithQty?: boolean } = {},
): OrderLine[] {
    const result: OrderLine[] = [];

    for (const row of order) {
        const line = lines[String(row.customerId)];

        if (line === undefined) {
            continue;
        }

        if (options.onlyWithQty ? hasQty(line) : hasContent(line)) {
            result.push(cleanLine(line));
        }
    }

    return result;
}

export function fromPayloadLines(lines: OrderLine[]): LineMap {
    const map: LineMap = {};

    for (const line of lines) {
        map[String(line.customer_id)] = {
            customer_id: line.customer_id,
            sepuh_id: line.sepuh_id ?? null,
            note: line.note ?? '',
            qty: { ...line.qty },
        };
    }

    return map;
}

export function caratTotals(
    lines: LineMap,
    carats: Carat[],
): { byCarat: Record<string, number>; total: number } {
    const byCarat: Record<string, number> = {};
    let total = 0;

    for (const carat of carats) {
        byCarat[String(carat.id)] = 0;
    }

    for (const line of Object.values(lines)) {
        for (const [caratId, value] of Object.entries(line.qty)) {
            if (value !== null && value > 0) {
                byCarat[caratId] = (byCarat[caratId] ?? 0) + value;
                total += value;
            }
        }
    }

    return { byCarat, total };
}

/**
 * Ubah kunci galat "lines.{indeks}…" menjadi "lines.c{customer_id}…" agar tetap
 * menunjuk customer yang benar walau draf diubah setelah ditolak server.
 */
export function rekeyLineErrors(
    errors: Record<string, string>,
    submitted: OrderLine[],
): Record<string, string> {
    const result: Record<string, string> = {};

    for (const [key, message] of Object.entries(errors)) {
        const match = /^lines\.(\d+)(\..*)?$/.exec(key);
        const line = match !== null ? submitted[Number(match[1])] : undefined;

        result[
            match !== null && line !== undefined
                ? `lines.c${line.customer_id}${match[2] ?? ''}`
                : key
        ] = message;
    }

    return result;
}

/**
 * Petakan galat server ke baris customer: "lines.{i}.qty.{kadar}" (indeks baris yang
 * dikirim) atau "lines.c{customer_id}.qty.{kadar}" (hasil rekeyLineErrors).
 */
export function mapServerErrors(
    errors: Record<string, string>,
    submitted: OrderLine[] = [],
): MappedErrors {
    const result: MappedErrors = { fields: {}, rows: {}, general: [] };

    for (const [key, message] of Object.entries(errors)) {
        const match = /^lines\.(c?)(\d+)(?:\.(\w+)(?:\.(\d+))?)?$/.exec(key);

        if (match === null) {
            if (key === 'lines') {
                result.general.push(message);
            } else {
                result.fields[key] = message;
            }

            continue;
        }

        const customerId =
            match[1] === 'c'
                ? Number(match[2])
                : submitted[Number(match[2])]?.customer_id;

        if (customerId === undefined) {
            result.general.push(message);

            continue;
        }

        const rowKey = String(customerId);
        const row = (result.rows[rowKey] ??= { qty: {} });

        switch (match[3]) {
            case 'qty':
                if (match[4] !== undefined) {
                    row.qty[match[4]] = message;
                } else {
                    row.row = message;
                }

                break;
            case 'sepuh_id':
                row.sepuh = message;
                break;
            case 'note':
                row.note = message;
                break;
            default:
                row.row = message;
        }
    }

    return result;
}

export function hasMappedErrors(errors: MappedErrors): boolean {
    return (
        errors.general.length > 0 ||
        Object.keys(errors.fields).length > 0 ||
        Object.keys(errors.rows).length > 0
    );
}

export function emptyErrors(): MappedErrors {
    return { fields: {}, rows: {}, general: [] };
}

/** Normalisasi input qty: hanya digit, batas maksimum per sel. */
export function parseQty(raw: string, max: number): number | null {
    const digits = raw.replace(/\D+/g, '').slice(0, String(max).length);

    if (digits === '') {
        return null;
    }

    return Math.min(Number(digits), max);
}
