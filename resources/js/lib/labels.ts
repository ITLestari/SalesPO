/** Label berbahasa Indonesia untuk kejadian audit & status yang tampil di UI. */

export const auditEventLabels: Record<string, string> = {
    'purchase_order.created': 'PO dibuat',
    'purchase_order.updated': 'PO diubah',
    'purchase_order.posted': 'Disetujui MPC (Posting)',
    'purchase_order.cancelled': 'PO dibatalkan',
    'purchase_order.erp_requeued': 'Dikirim ulang ke antrean ERP',
    'purchase_order.erp_accepted': 'Diterima ERP',
    'purchase_order.erp_rejected': 'Ditolak ERP',
};

export function auditEventLabel(event: string): string {
    return auditEventLabels[event] ?? event;
}

export const draftStatusLabels = {
    draft: 'Draf',
    queued: 'Dalam antrean',
    sending: 'Mengirim…',
    invalid: 'Perlu diperbaiki',
    sent: 'Terkirim',
} as const;
