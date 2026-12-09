/**
 * Format tampilan berbahasa Indonesia (tanggal, angka, berat).
 * Tanggal "YYYY-MM-DD" diperlakukan sebagai tanggal lokal (tanpa geser zona waktu).
 */

const dateFormatter = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
});

const dateTimeFormatter = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const numberFormatter = new Intl.NumberFormat('id-ID');

const weightFormatter = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 3,
    maximumFractionDigits: 3,
});

const relativeFormatter = new Intl.RelativeTimeFormat('id-ID', {
    numeric: 'auto',
});

const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;

function toDate(value: string | number | Date): Date {
    if (value instanceof Date) {
        return value;
    }

    if (typeof value === 'string') {
        const match = DATE_ONLY.exec(value);

        if (match) {
            return new Date(
                Number(match[1]),
                Number(match[2]) - 1,
                Number(match[3]),
            );
        }
    }

    return new Date(value);
}

export function formatDate(value?: string | number | Date | null): string {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    const date = toDate(value);

    return Number.isNaN(date.getTime()) ? '-' : dateFormatter.format(date);
}

export function formatDateTime(value?: string | number | Date | null): string {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    const date = toDate(value);

    return Number.isNaN(date.getTime()) ? '-' : dateTimeFormatter.format(date);
}

export function formatNumber(value?: number | null): string {
    return value === null || value === undefined
        ? '-'
        : numberFormatter.format(value);
}

export function formatWeight(
    min?: number | null,
    max?: number | null,
): string | null {
    if (min === null || min === undefined) {
        return null;
    }

    if (max === null || max === undefined || max === min) {
        return `${weightFormatter.format(min)} GR`;
    }

    return `${weightFormatter.format(min)} – ${weightFormatter.format(max)} GR`;
}

export function formatRelative(value?: string | number | Date | null): string {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    const date = toDate(value);

    if (Number.isNaN(date.getTime())) {
        return '-';
    }

    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const abs = Math.abs(seconds);

    if (abs < 45) {
        return 'baru saja';
    }

    if (abs < 3600) {
        return relativeFormatter.format(Math.round(seconds / 60), 'minute');
    }

    if (abs < 86400) {
        return relativeFormatter.format(Math.round(seconds / 3600), 'hour');
    }

    if (abs < 86400 * 7) {
        return relativeFormatter.format(Math.round(seconds / 86400), 'day');
    }

    return formatDateTime(date);
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

export function toIsoDate(date: Date): string {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function todayIso(): string {
    return toIsoDate(new Date());
}

export function addDaysIso(iso: string, days: number): string {
    const date = toDate(iso);
    date.setDate(date.getDate() + days);

    return toIsoDate(date);
}

/** Tambah N bulan; tanggal 31 dipotong ke akhir bulan tujuan (selaras Carbon addMonthNoOverflow). */
export function addMonthsIso(iso: string, months: number): string {
    const date = toDate(iso);
    const day = date.getDate();
    date.setDate(1);
    date.setMonth(date.getMonth() + months);
    const lastDay = new Date(
        date.getFullYear(),
        date.getMonth() + 1,
        0,
    ).getDate();
    date.setDate(Math.min(day, lastDay));

    return toIsoDate(date);
}

/** Pisahkan label produk "GRKT - 10417 (P175)" menjadi bagian utama & ukuran (ukuran tampil merah). */
export function splitProductLabel(label: string): {
    main: string;
    size: string;
} {
    const index = label.lastIndexOf(' (');

    if (index <= 0 || !label.endsWith(')')) {
        return { main: label, size: '' };
    }

    return { main: label.slice(0, index), size: label.slice(index + 1) };
}

/** Normalisasi teks pencarian: huruf kecil, tanpa tanda baca berlebih. */
export function normalizeSearch(value: string): string {
    return value
        .toLowerCase()
        .replace(/[^\p{L}\p{N}]+/gu, ' ')
        .trim();
}
