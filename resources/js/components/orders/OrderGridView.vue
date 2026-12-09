<script setup lang="ts">
import { computed } from 'vue';
import { formatNumber } from '@/lib/format';
import type { Carat, GridRow } from '@/types';

/**
 * Tampilan grid (baca saja) seperti formulir kertas:
 * ADMIN (rowspan) | CUSTOMER | kadar… | WARNA SEPUH | KETERANGAN | TOTAL, baris TOTAL di bawah.
 * Dipakai di detail PO (satu salesman) dan rekap MPC (banyak salesman).
 */
const props = defineProps<{
    carats: Carat[];
    groups: Array<{
        salesman_code: string;
        rows: GridRow[];
        total: number;
    }>;
    totals: Record<string, number> | number[];
    total: number;
}>();

function qty(row: GridRow, caratId: number): number | null {
    const value = row.qty[String(caratId)];

    return value !== undefined && value > 0 ? value : null;
}

function totalFor(caratId: number): number {
    const value = (props.totals as Record<string, number>)[String(caratId)];

    return typeof value === 'number' ? value : 0;
}

const isEmpty = computed(() =>
    props.groups.every((group) => group.rows.length === 0),
);
</script>

<template>
    <div class="overflow-x-auto rounded-lg border">
        <table class="w-full min-w-[720px] border-collapse text-sm">
            <caption class="sr-only">
                Rincian jumlah order per salesman, customer, dan kadar
            </caption>
            <thead class="bg-muted/60 text-xs font-semibold uppercase">
                <tr>
                    <th scope="col" class="w-24 px-3 py-2 text-left">Admin</th>
                    <th scope="col" class="w-28 px-3 py-2 text-left">
                        Customer
                    </th>
                    <th
                        v-for="carat in carats"
                        :key="carat.id"
                        scope="col"
                        class="w-14 border-b-4 px-1 py-2 text-center"
                        :style="{ borderBottomColor: carat.color }"
                    >
                        {{ carat.code }}
                    </th>
                    <th scope="col" class="w-36 px-2 py-2 text-left">
                        Warna Sepuh
                    </th>
                    <th scope="col" class="px-2 py-2 text-left">Keterangan</th>
                    <th scope="col" class="w-16 px-2 py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="group in groups" :key="group.salesman_code">
                    <tr
                        v-for="(row, index) in group.rows"
                        :key="`${group.salesman_code}-${row.customer_id}`"
                        class="border-t"
                    >
                        <th
                            v-if="index === 0"
                            scope="rowgroup"
                            :rowspan="group.rows.length"
                            class="border-r px-3 py-2 text-left align-middle font-semibold"
                        >
                            {{ group.salesman_code }}
                        </th>
                        <td class="px-3 py-2 font-medium">
                            {{ row.customer_code }}
                        </td>
                        <td
                            v-for="carat in carats"
                            :key="carat.id"
                            class="px-1 py-2 text-center tabular-nums"
                        >
                            {{ qty(row, carat.id) ?? '' }}
                        </td>
                        <td class="px-2 py-2">{{ row.sepuh_label ?? '' }}</td>
                        <td class="px-2 py-2 text-muted-foreground">
                            {{ row.note ?? '' }}
                        </td>
                        <td
                            class="px-2 py-2 text-right font-semibold tabular-nums"
                        >
                            {{ formatNumber(row.total) }}
                        </td>
                    </tr>
                </template>
                <tr v-if="isEmpty">
                    <td
                        :colspan="carats.length + 5"
                        class="px-3 py-6 text-center text-muted-foreground"
                    >
                        Belum ada baris order.
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="border-t-2 bg-muted/60 font-semibold">
                    <th
                        scope="row"
                        colspan="2"
                        class="px-3 py-2 text-left uppercase"
                    >
                        Total
                    </th>
                    <td
                        v-for="carat in carats"
                        :key="carat.id"
                        class="px-1 py-2 text-center tabular-nums"
                    >
                        {{ totalFor(carat.id) || '' }}
                    </td>
                    <td colspan="2"></td>
                    <td class="px-2 py-2 text-right tabular-nums">
                        {{ formatNumber(total) }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
