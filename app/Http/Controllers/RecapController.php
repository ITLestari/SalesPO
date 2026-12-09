<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Models\CatalogItem;
use App\Models\PurchaseOrder;
use App\Support\OrderCarats;
use App\Support\OrderGrid;
use App\Support\ProductPhotos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Rekap per kartu produk untuk MPC: menggabungkan PO semua salesman menjadi satu lembar
 * seperti formulir kertas (ADMIN → CUSTOMER × kadar, Warna Sepuh, Keterangan, TOTAL).
 *
 * @phpstan-type RecapFilters array{q: string, from: string, to: string, status: string, product: string}
 */
class RecapController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewRecap', PurchaseOrder::class);

        $filters = $this->filters($request);

        $products = $this->baseQuery($filters)
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where('product_label', 'like', '%'.addcslashes($filters['q'], '%_\\').'%'))
            ->selectRaw('product_model, product_serial_no, product_var_size, MAX(product_label) as product_label, COUNT(*) as orders_count, SUM(total_qty) as total_qty')
            ->groupBy('product_model', 'product_serial_no', 'product_var_size')
            ->orderByDesc('total_qty')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PurchaseOrder $row): array => [
                'key' => CatalogItem::makeKey($row->product_model, $row->product_serial_no, $row->product_var_size),
                'label' => $row->product_label,
                'orders_count' => (int) $row->getAttribute('orders_count'),
                'total_qty' => (int) $row->getAttribute('total_qty'),
            ]);

        return Inertia::render('recap/Index', [
            'filters' => $filters,
            'products' => $products,
            'selected' => $filters['product'] !== '' ? $this->sheet($filters) : null,
            'statuses' => [
                ['value' => 'AP', 'label' => 'Aktif & Posting'],
                ['value' => 'A', 'label' => 'Aktif saja'],
                ['value' => 'P', 'label' => 'Posting saja'],
            ],
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        Gate::authorize('viewRecap', PurchaseOrder::class);

        $filters = $this->filters($request);
        $sheet = $filters['product'] !== '' ? $this->sheet($filters) : null;

        abort_if($sheet === null, 404, 'Tidak ada PO untuk produk dan periode ini.');

        return Pdf::loadView('pdf.recap', [
            'sheet' => $sheet,
            'filters' => $filters,
            'photo' => ProductPhotos::dataUri(is_string($sheet['photo']) ? $sheet['photo'] : null),
            'printedAt' => now(),
            'printedBy' => $request->user()->name,
        ])->setPaper('a4', 'portrait')->stream('rekap-'.$sheet['key'].'.pdf');
    }

    /**
     * @return RecapFilters
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'in:A,P,AP'],
            'product' => ['nullable', 'string', 'max:40', 'regex:/^\d+-\d+-\d+$/'],
        ], attributes: ['from' => 'tanggal awal', 'to' => 'tanggal akhir', 'product' => 'produk']);

        return [
            'q' => (string) ($validated['q'] ?? ''),
            'from' => (string) ($validated['from'] ?? today()->startOfMonth()->toDateString()),
            'to' => (string) ($validated['to'] ?? today()->toDateString()),
            'status' => (string) ($validated['status'] ?? 'AP'),
            'product' => (string) ($validated['product'] ?? ''),
        ];
    }

    /**
     * @param  RecapFilters  $filters
     * @return Builder<PurchaseOrder>
     */
    private function baseQuery(array $filters): Builder
    {
        $statuses = match ($filters['status']) {
            'A' => [PurchaseOrderStatus::Active->value],
            'P' => [PurchaseOrderStatus::Posted->value],
            default => [PurchaseOrderStatus::Active->value, PurchaseOrderStatus::Posted->value],
        };

        return PurchaseOrder::query()
            ->whereIn('status', $statuses)
            ->whereBetween('trans_date', [$filters['from'], $filters['to']]);
    }

    /**
     * @param  RecapFilters  $filters
     * @return array<string, mixed>|null
     */
    private function sheet(array $filters): ?array
    {
        [$model, $serialNo, $varSize] = array_map('intval', explode('-', $filters['product']));

        $orders = $this->baseQuery($filters)
            ->where('product_model', $model)
            ->where('product_serial_no', $serialNo)
            ->where('product_var_size', $varSize)
            ->with('items')
            ->orderBy('id')
            ->get();

        $first = $orders->first();

        if ($first === null) {
            return null;
        }

        $groups = OrderGrid::recap($orders);
        $rows = [];

        foreach ($groups as $group) {
            array_push($rows, ...$group['rows']);
        }

        $catalog = CatalogItem::query()->where('key', $filters['product'])->first();

        return [
            'key' => $filters['product'],
            'label' => $first->product_label,
            'photo' => $first->product_photo,
            'photo_url' => ProductPhotos::url($first->product_photo),
            'weight_min' => $catalog !== null ? $catalog->weight_min : $first->product_weight_min,
            'weight_max' => $catalog !== null ? $catalog->weight_max : $first->product_weight_max,
            'is_dc' => $catalog !== null ? $catalog->is_dc : $first->product_is_dc,
            'platform_tray' => $catalog !== null ? $catalog->platform_tray : $first->platform_tray,
            'min_order' => $catalog !== null ? $catalog->min_order : $first->min_order,
            'carats' => OrderCarats::all(),
            'groups' => $groups,
            'totals' => OrderGrid::totals($rows),
            'total' => array_sum(array_column($groups, 'total')),
            'orders' => $orders->map(fn (PurchaseOrder $order): array => [
                'ulid' => $order->ulid,
                'number' => $order->number,
                'salesman_code' => $order->salesman_code,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
            ])->all(),
        ];
    }
}
