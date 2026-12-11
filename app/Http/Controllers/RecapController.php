<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductOrder;
use App\Support\OrderCarats;
use App\Support\OrderGrid;
use App\Support\ProductPhotos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Rekap per produk untuk MPC: menggabungkan PO semua salesman menjadi satu lembar seperti
 * formulir kertas (ADMIN → CUSTOMER × kadar, TOTAL), berdasarkan tanggal order (CreateDate).
 *
 * @phpstan-type RecapFilters array{q: string, from: string, to: string, product: int|null}
 */
class RecapController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewRecap', ProductOrder::class);

        $filters = $this->filters($request);
        $qtySum = 'SUM(productorderitem.Carat6K + productorderitem.Carat8K + productorderitem.Carat16K + COALESCE(productorderitem.Carat17K, 0))';

        $products = $this->baseQuery($filters)
            ->leftJoin('product', 'product.ID', '=', 'productorder.Product')
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where('product.Description', 'like', '%'.addcslashes($filters['q'], '%_\\').'%'))
            ->groupBy('productorder.Product')
            ->selectRaw("productorder.Product as product_id, MAX(product.Description) as product_label, COUNT(*) as orders_count, {$qtySum} as total_qty")
            ->orderByDesc('total_qty')
            ->orderBy('productorder.Product')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (stdClass $row): array => [
                'product_id' => (int) $row->product_id,
                'label' => $row->product_label !== null ? (string) $row->product_label : 'Produk #'.$row->product_id,
                'orders_count' => (int) $row->orders_count,
                'total_qty' => (int) $row->total_qty,
            ]);

        return Inertia::render('recap/Index', [
            'filters' => [...$filters, 'product' => $filters['product'] !== null ? (string) $filters['product'] : ''],
            'products' => $products,
            'selected' => $filters['product'] !== null ? $this->sheet($filters) : null,
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        Gate::authorize('viewRecap', ProductOrder::class);

        $filters = $this->filters($request);
        $sheet = $filters['product'] !== null ? $this->sheet($filters) : null;

        abort_if($sheet === null, 404, 'Tidak ada PO untuk produk dan periode ini.');

        return Pdf::loadView('pdf.recap', [
            'sheet' => $sheet,
            'filters' => $filters,
            'photo' => ProductPhotos::dataUriFor($sheet['product']['id']),
            'printedAt' => now(),
            'printedBy' => $request->user()->SW,
        ])->setPaper('a4', 'portrait')->stream('rekap-produk-'.$sheet['product']['id'].'.pdf');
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
            'product' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ], attributes: ['from' => 'tanggal awal', 'to' => 'tanggal akhir', 'product' => 'produk']);

        return [
            'q' => (string) ($validated['q'] ?? ''),
            'from' => (string) ($validated['from'] ?? today()->startOfMonth()->toDateString()),
            'to' => (string) ($validated['to'] ?? today()->toDateString()),
            'product' => isset($validated['product']) ? (int) $validated['product'] : null,
        ];
    }

    /**
     * @param  RecapFilters  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        return DB::table('productorder')
            ->join('productorderitem', 'productorderitem.IDM', '=', 'productorder.ID')
            ->where('productorder.CreateDate', '>=', $filters['from'].' 00:00:00')
            ->where('productorder.CreateDate', '<=', $filters['to'].' 23:59:59');
    }

    /**
     * @param  RecapFilters  $filters
     * @return array{product: array{id: int, label: string, platform: int|null, photo_url: string|null}, carats: list<array{id: int, code: string, color: string, column: string}>, groups: list<array<string, mixed>>, totals: array<int, int>, total: int, orders: list<array{id: int, number: string, salesman_code: string, customer_label: string}>}|null
     */
    private function sheet(array $filters): ?array
    {
        $productId = (int) $filters['product'];

        $orders = ProductOrder::query()
            ->where('Product', $productId)
            ->createdBetween($filters['from'], $filters['to'])
            ->with(['item.customerRecord', 'item.salesmanUser'])
            ->orderBy('ID')
            ->get();

        if ($orders->isEmpty()) {
            return null;
        }

        $groups = OrderGrid::recap($orders);
        $rows = [];

        foreach ($groups as $group) {
            array_push($rows, ...$group['rows']);
        }

        $product = Product::query()->find($productId);

        return [
            'product' => [
                'id' => $productId,
                'label' => $product !== null ? $product->Description : 'Produk #'.$productId,
                'platform' => $product?->Platform,
                'photo_url' => ProductPhotos::urlFor($productId),
            ],
            'carats' => OrderCarats::all(),
            'groups' => $groups,
            'totals' => OrderGrid::totals($rows),
            'total' => array_sum(array_column($groups, 'total')),
            'orders' => array_values($orders->map(fn (ProductOrder $order): array => [
                'id' => $order->ID,
                'number' => $order->number(),
                'salesman_code' => $order->item !== null ? $order->item->salesmanLabel() : '-',
                'customer_label' => $order->item !== null ? $order->item->customerLabel() : '-',
            ])->all()),
        ];
    }
}
