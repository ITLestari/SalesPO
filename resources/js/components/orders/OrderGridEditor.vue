<script setup lang="ts">
import { ChevronDown, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import NativeSelect from '@/components/NativeSelect.vue';
import { Input } from '@/components/ui/input';
import { formatNumber } from '@/lib/format';
import {
    caratTotals,
    emptyLine,
    hasContent,
    lineTotal,
    parseQty,
} from '@/lib/orderForm';
import type { GridRowDef, LineMap, RowErrors } from '@/lib/orderForm';
import { cn } from '@/lib/utils';
import type { Carat, OrderLine, Sepuh } from '@/types';

/**
 * Grid isian PO seperti formulir kertas:
 * CUSTOMER × kadar (6K, 8K, 8KP, 16K, 17K, 17KP) + WARNA SEPUH + KETERANGAN + TOTAL.
 * Desktop: tabel (Enter/↑/↓ pindah baris). Ponsel: kartu per customer yang bisa dibuka-tutup.
 */
const lines = defineModel<LineMap>('lines', { required: true });

const props = defineProps<{
    rows: GridRowDef[];
    carats: Carat[];
    availableCaratIds: number[];
    sepuh: Sepuh[];
    maxQty: number;
    errors?: Record<string, RowErrors>;
    disabled?: boolean;
}>();

const filter = ref('');
const expanded = ref<Set<number>>(new Set());
const collapsed = ref<Set<number>>(new Set());

const sepuhOptions = computed(() =>
    props.sepuh.map((item) => ({ value: item.id, label: item.label })),
);

const available = computed(() => new Set(props.availableCaratIds));

const visibleRows = computed(() => {
    const term = filter.value.trim().toLowerCase();

    if (term === '') {
        return props.rows;
    }

    return props.rows.filter(
        (row) =>
            row.code.toLowerCase().includes(term) ||
            row.name.toLowerCase().includes(term) ||
            hasContent(lines.value[String(row.customerId)]),
    );
});

const totals = computed(() => caratTotals(lines.value, props.carats));

function lineOf(customerId: number): OrderLine {
    return lines.value[String(customerId)] ?? emptyLine(customerId);
}

function update(customerId: number, patch: Partial<OrderLine>): void {
    const current = lineOf(customerId);
    lines.value = {
        ...lines.value,
        [String(customerId)]: { ...current, ...patch },
    };
}

function setQty(customerId: number, caratId: number, raw: string): void {
    const current = lineOf(customerId);
    const qty = {
        ...current.qty,
        [String(caratId)]: parseQty(raw, props.maxQty),
    };
    update(customerId, { qty });
}

function qtyValue(customerId: number, caratId: number): string {
    const value = lines.value[String(customerId)]?.qty[String(caratId)];

    return value === null || value === undefined ? '' : String(value);
}

function setSepuh(
    customerId: number,
    value: string | number | null | undefined,
): void {
    update(customerId, {
        sepuh_id:
            value === '' || value === null || value === undefined
                ? null
                : Number(value),
    });
}

function rowError(customerId: number): RowErrors | undefined {
    return props.errors?.[String(customerId)];
}

/** Kartu terbuka bila dibuka pengguna, sudah berisi, ada galat, atau baris sedikit. */
function isExpanded(row: GridRowDef): boolean {
    if (collapsed.value.has(row.customerId)) {
        return false;
    }

    return (
        expanded.value.has(row.customerId) ||
        hasContent(lines.value[String(row.customerId)]) ||
        rowError(row.customerId) !== undefined ||
        props.rows.length <= 3
    );
}

function toggle(row: GridRowDef): void {
    const open = new Set(expanded.value);
    const closed = new Set(collapsed.value);

    if (isExpanded(row)) {
        open.delete(row.customerId);
        closed.add(row.customerId);
    } else {
        closed.delete(row.customerId);
        open.add(row.customerId);
    }

    expanded.value = open;
    collapsed.value = closed;
}

/** Navigasi keyboard tabel desktop: Enter/↓ ke baris berikutnya, ↑ ke sebelumnya. */
function onKeydown(
    event: KeyboardEvent,
    rowIndex: number,
    colIndex: number,
): void {
    let target = rowIndex;

    if (event.key === 'Enter' || event.key === 'ArrowDown') {
        target = rowIndex + 1;
    } else if (event.key === 'ArrowUp') {
        target = rowIndex - 1;
    } else {
        return;
    }

    event.preventDefault();
    const next = document.querySelector<HTMLInputElement>(
        `[data-grid="desktop"] [data-row="${target}"][data-col="${colIndex}"]`,
    );
    next?.focus();
    next?.select();
}

function caratStyle(carat: Carat): Record<string, string> {
    return { borderBottomColor: carat.color };
}
</script>

<template>
    <div class="space-y-3">
        <div v-if="rows.length > 8" class="relative max-w-sm">
            <Search
                class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                v-model="filter"
                type="search"
                class="pl-8"
                placeholder="Cari customer…"
                aria-label="Cari customer di grid"
            />
        </div>

        <!-- Desktop: tabel seperti formulir kertas -->
        <div
            class="hidden overflow-x-auto rounded-lg border md:block"
            data-grid="desktop"
        >
            <table class="w-full min-w-[760px] border-collapse text-sm">
                <caption class="sr-only">
                    Jumlah order per customer dan kadar
                </caption>
                <thead class="bg-muted/60 text-xs font-semibold uppercase">
                    <tr>
                        <th
                            scope="col"
                            class="sticky left-0 z-10 w-36 bg-muted px-3 py-2 text-left"
                        >
                            Customer
                        </th>
                        <th
                            v-for="carat in carats"
                            :key="carat.id"
                            scope="col"
                            class="w-16 border-b-4 px-1 py-2 text-center"
                            :style="caratStyle(carat)"
                            :title="
                                available.has(carat.id)
                                    ? undefined
                                    : `Kadar ${carat.code} belum tersedia untuk produk ini`
                            "
                        >
                            <span
                                :class="
                                    !available.has(carat.id) &&
                                    'text-muted-foreground line-through'
                                "
                                >{{ carat.code }}</span
                            >
                        </th>
                        <th scope="col" class="w-40 px-2 py-2 text-left">
                            Warna Sepuh
                        </th>
                        <th scope="col" class="px-2 py-2 text-left">
                            Keterangan
                        </th>
                        <th scope="col" class="w-16 px-2 py-2 text-right">
                            Total
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, rowIndex) in visibleRows"
                        :key="row.customerId"
                        :class="
                            cn(
                                'border-t align-top',
                                row.isStock && 'bg-muted/30',
                                rowError(row.customerId) &&
                                    'bg-red-50/60 dark:bg-red-950/30',
                            )
                        "
                    >
                        <th
                            scope="row"
                            class="sticky left-0 z-10 bg-background px-3 py-1.5 text-left font-medium"
                        >
                            <span class="block">{{ row.code }}</span>
                            <span
                                v-if="!row.isStock"
                                class="block max-w-32 truncate text-xs font-normal text-muted-foreground"
                                >{{ row.name }}</span
                            >
                            <span
                                v-if="rowError(row.customerId)?.row"
                                class="mt-1 block text-xs font-normal text-red-600 dark:text-red-400"
                                >{{ rowError(row.customerId)?.row }}</span
                            >
                        </th>
                        <td
                            v-for="(carat, colIndex) in carats"
                            :key="carat.id"
                            class="px-1 py-1.5"
                        >
                            <input
                                :value="qtyValue(row.customerId, carat.id)"
                                type="text"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                autocomplete="off"
                                :maxlength="String(maxQty).length"
                                :disabled="disabled || !available.has(carat.id)"
                                :placeholder="
                                    available.has(carat.id) ? '' : '–'
                                "
                                :aria-label="`Jumlah ${carat.code} untuk ${row.code}`"
                                :aria-invalid="
                                    rowError(row.customerId)?.qty[
                                        String(carat.id)
                                    ]
                                        ? 'true'
                                        : undefined
                                "
                                :title="
                                    rowError(row.customerId)?.qty[
                                        String(carat.id)
                                    ]
                                "
                                :data-row="rowIndex"
                                :data-col="colIndex"
                                class="h-9 w-full min-w-12 rounded-md border border-input bg-transparent px-1 text-center text-base tabular-nums shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:bg-muted/50 disabled:opacity-60 aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                                @input="
                                    setQty(
                                        row.customerId,
                                        carat.id,
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                                @keydown="onKeydown($event, rowIndex, colIndex)"
                                @focus="
                                    ($event.target as HTMLInputElement).select()
                                "
                            />
                        </td>
                        <td class="px-2 py-1.5">
                            <NativeSelect
                                :model-value="
                                    lineOf(row.customerId).sepuh_id ?? ''
                                "
                                :options="sepuhOptions"
                                placeholder="—"
                                :disabled="disabled"
                                :aria-label="`Warna sepuh untuk ${row.code}`"
                                :aria-invalid="
                                    rowError(row.customerId)?.sepuh
                                        ? 'true'
                                        : undefined
                                "
                                @update:model-value="
                                    setSepuh(row.customerId, $event)
                                "
                            />
                            <p
                                v-if="rowError(row.customerId)?.sepuh"
                                class="mt-1 text-xs text-red-600 dark:text-red-400"
                            >
                                {{ rowError(row.customerId)?.sepuh }}
                            </p>
                        </td>
                        <td class="px-2 py-1.5">
                            <Input
                                :model-value="lineOf(row.customerId).note"
                                maxlength="150"
                                :disabled="disabled"
                                :aria-label="`Keterangan untuk ${row.code}`"
                                :aria-invalid="
                                    rowError(row.customerId)?.note
                                        ? 'true'
                                        : undefined
                                "
                                @update:model-value="
                                    update(row.customerId, {
                                        note: String($event),
                                    })
                                "
                            />
                        </td>
                        <td
                            class="px-2 py-1.5 text-right font-semibold tabular-nums"
                        >
                            <span class="inline-block pt-2">{{
                                lineTotal(lines[String(row.customerId)]) || ''
                            }}</span>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t-2 bg-muted/60 font-semibold">
                        <th
                            scope="row"
                            class="sticky left-0 z-10 bg-muted px-3 py-2 text-left uppercase"
                        >
                            Total
                        </th>
                        <td
                            v-for="carat in carats"
                            :key="carat.id"
                            class="px-1 py-2 text-center tabular-nums"
                        >
                            {{ totals.byCarat[String(carat.id)] || '' }}
                        </td>
                        <td colspan="2"></td>
                        <td class="px-2 py-2 text-right tabular-nums">
                            {{ formatNumber(totals.total) }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Ponsel: kartu per customer -->
        <ul class="space-y-2 md:hidden" aria-label="Baris order per customer">
            <li
                v-for="row in visibleRows"
                :key="row.customerId"
                :class="
                    cn(
                        'rounded-lg border',
                        row.isStock && 'bg-muted/30',
                        rowError(row.customerId) &&
                            'border-red-300 dark:border-red-800',
                    )
                "
            >
                <button
                    type="button"
                    class="flex w-full items-center gap-3 px-3 py-2.5 text-left"
                    :aria-expanded="isExpanded(row)"
                    :aria-controls="`grid-row-${row.customerId}`"
                    @click="toggle(row)"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">{{ row.code }}</span>
                        <span
                            class="block truncate text-xs text-muted-foreground"
                            >{{ row.name }}</span
                        >
                    </span>
                    <span
                        v-if="lineTotal(lines[String(row.customerId)]) > 0"
                        class="rounded-full bg-primary px-2 py-0.5 text-xs font-semibold text-primary-foreground tabular-nums"
                    >
                        {{ lineTotal(lines[String(row.customerId)]) }} pcs
                    </span>
                    <ChevronDown
                        :class="
                            cn(
                                'size-4 shrink-0 text-muted-foreground transition-transform',
                                isExpanded(row) && 'rotate-180',
                            )
                        "
                        aria-hidden="true"
                    />
                </button>

                <div
                    v-show="isExpanded(row)"
                    :id="`grid-row-${row.customerId}`"
                    class="space-y-3 border-t px-3 pt-3 pb-3"
                >
                    <p
                        v-if="rowError(row.customerId)?.row"
                        class="text-xs text-red-600 dark:text-red-400"
                    >
                        {{ rowError(row.customerId)?.row }}
                    </p>
                    <div class="grid grid-cols-3 gap-2">
                        <label
                            v-for="carat in carats"
                            :key="carat.id"
                            class="flex flex-col gap-1"
                        >
                            <span
                                class="flex items-center gap-1.5 text-xs font-semibold"
                            >
                                <span
                                    class="inline-block size-2.5 rounded-full"
                                    :style="{ backgroundColor: carat.color }"
                                    aria-hidden="true"
                                />
                                <span
                                    :class="
                                        !available.has(carat.id) &&
                                        'text-muted-foreground line-through'
                                    "
                                    >{{ carat.code }}</span
                                >
                            </span>
                            <input
                                :value="qtyValue(row.customerId, carat.id)"
                                type="text"
                                inputmode="numeric"
                                pattern="[0-9]*"
                                autocomplete="off"
                                :maxlength="String(maxQty).length"
                                :disabled="disabled || !available.has(carat.id)"
                                :placeholder="
                                    available.has(carat.id) ? '0' : '–'
                                "
                                :aria-label="`Jumlah ${carat.code} untuk ${row.code}`"
                                :aria-invalid="
                                    rowError(row.customerId)?.qty[
                                        String(carat.id)
                                    ]
                                        ? 'true'
                                        : undefined
                                "
                                class="h-11 w-full rounded-md border border-input bg-transparent px-2 text-center text-base tabular-nums shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:bg-muted/50 disabled:opacity-60 aria-invalid:border-destructive dark:bg-input/30"
                                @input="
                                    setQty(
                                        row.customerId,
                                        carat.id,
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                                @focus="
                                    ($event.target as HTMLInputElement).select()
                                "
                            />
                            <span
                                v-if="
                                    rowError(row.customerId)?.qty[
                                        String(carat.id)
                                    ]
                                "
                                class="text-xs text-red-600 dark:text-red-400"
                                >{{
                                    rowError(row.customerId)?.qty[
                                        String(carat.id)
                                    ]
                                }}</span
                            >
                        </label>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            class="flex flex-col gap-1 text-xs font-semibold"
                        >
                            Warna sepuh
                            <NativeSelect
                                :model-value="
                                    lineOf(row.customerId).sepuh_id ?? ''
                                "
                                :options="sepuhOptions"
                                placeholder="— Tidak ada —"
                                :disabled="disabled"
                                class="font-normal"
                                @update:model-value="
                                    setSepuh(row.customerId, $event)
                                "
                            />
                            <span
                                v-if="rowError(row.customerId)?.sepuh"
                                class="font-normal text-red-600 dark:text-red-400"
                                >{{ rowError(row.customerId)?.sepuh }}</span
                            >
                        </label>
                        <label
                            class="flex flex-col gap-1 text-xs font-semibold"
                        >
                            Keterangan
                            <Input
                                :model-value="lineOf(row.customerId).note"
                                maxlength="150"
                                :disabled="disabled"
                                class="font-normal"
                                placeholder="Mis. FB, patas, ukuran khusus"
                                @update:model-value="
                                    update(row.customerId, {
                                        note: String($event),
                                    })
                                "
                            />
                        </label>
                    </div>
                </div>
            </li>
        </ul>

        <p
            v-if="visibleRows.length === 0"
            class="py-6 text-center text-sm text-muted-foreground"
        >
            Tidak ada customer yang cocok dengan “{{ filter }}”.
        </p>
    </div>
</template>
