<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Orders\CreatePurchaseOrder;
use App\Actions\Orders\UpdatePurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\OrderIndexRequest;
use App\Http\Requests\Orders\StorePurchaseOrderRequest;
use App\Http\Requests\Orders\UpdatePurchaseOrderRequest;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Erp\Customer;
use App\Models\Erp\Employee;
use App\Models\Erp\ShortText;
use App\Models\PurchaseOrder;
use App\Support\OrderCarats;
use App\Support\OrderGrid;
use App\Support\ProductPhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function index(OrderIndexRequest $request): Response
    {
        $user = $request->user();
        $filters = $request->validated();
        $manageAll = $user->canManageAllOrders();

        $orders = PurchaseOrder::query()
            ->visibleTo($user)
            ->search($filters['q'] ?? null)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['erp'] ?? null, fn ($query, $erp) => $query->where('erp_status', $erp))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('trans_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('trans_date', '<=', $to))
            ->when($manageAll && isset($filters['salesman']), fn ($query) => $query->where('salesman_id', $filters['salesman']))
            ->orderByDesc('id')
            ->paginate((int) config('salespo.order.per_page', 20))
            ->withQueryString()
            ->through(fn (PurchaseOrder $order): array => $order->toSummaryArray());

        return Inertia::render('orders/Index', [
            'orders' => $orders,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'status' => $filters['status'] ?? '',
                'erp' => $filters['erp'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'salesman' => isset($filters['salesman']) ? (string) $filters['salesman'] : '',
            ],
            'statuses' => PurchaseOrderStatus::options(),
            'salesmen' => $manageAll ? $this->salesmanOptions() : [],
            'canCreate' => $user->can('create', PurchaseOrder::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', PurchaseOrder::class);

        // Halaman ini juga di-cache service worker untuk dipakai offline; data referensi &
        // katalog dibaca dari IndexedDB perangkat, bukan dari props.
        return Inertia::render('orders/Create', [
            'canChooseSalesman' => $request->user()->canManageAllOrders(),
        ]);
    }

    public function store(StorePurchaseOrderRequest $request, CreatePurchaseOrder $action): JsonResponse
    {
        ['order' => $order, 'created' => $created] = $action->handle($request->user(), $request->validated());

        return response()->json([
            'data' => [...$order->toSummaryArray(), 'url' => route('orders.show', $order, false)],
            'replayed' => ! $created,
        ], $created ? 201 : 200);
    }

    public function show(Request $request, PurchaseOrder $order): Response
    {
        Gate::authorize('view', $order);

        $user = $request->user();
        $order->load(['items', 'creator', 'updater', 'approver', 'canceller']);
        $rows = OrderGrid::rows($order->items);

        $history = $order->auditLogs()->with('user')->limit(30)->get()
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'user' => $log->user !== null ? $log->user->name : 'Sistem (ERP)',
                'at' => $log->created_at->toIso8601String(),
                'old' => $log->old_values,
                'new' => $log->new_values,
            ])->all();

        return Inertia::render('orders/Show', [
            'order' => $this->detail($order),
            'grid' => [
                'carats' => $this->caratsFor($order),
                'rows' => $rows,
                'totals' => OrderGrid::totals($rows),
            ],
            'history' => $history,
            'can' => [
                'update' => $user->can('update', $order),
                'cancel' => $user->can('cancel', $order),
                'approve' => $user->can('approve', $order),
                'requeue' => $user->can('requeue', $order),
            ],
        ]);
    }

    public function edit(PurchaseOrder $order): Response
    {
        Gate::authorize('update', $order);

        $order->load(['items', 'creator', 'updater', 'approver', 'canceller', 'salesman']);
        $catalog = CatalogItem::query()->where('key', $this->catalogKey($order))->first();
        $rows = OrderGrid::rows($order->items);

        return Inertia::render('orders/Edit', [
            'order' => $this->detail($order),
            'form' => [
                'version' => $order->version,
                'trans_date' => $order->trans_date->toDateString(),
                'require_date' => $order->require_date->toDateString(),
                'is_urgent' => $order->is_urgent,
                'note' => $order->note ?? '',
                'lines' => array_map(fn (array $row): array => [
                    'customer_id' => $row['customer_id'],
                    'sepuh_id' => $row['sepuh_id'],
                    'note' => $row['note'] ?? '',
                    'qty' => $row['qty'],
                ], $rows),
            ],
            'product' => $catalog !== null ? $catalog->toCatalogArray() : $this->snapshotProduct($order),
            'reference' => $this->editReference($order),
        ]);
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $order, UpdatePurchaseOrder $action): JsonResponse
    {
        $order = $action->handle($request->user(), $order, $request->validated());

        return response()->json([
            'data' => [...$order->toSummaryArray(), 'version' => $order->version, 'url' => route('orders.show', $order, false)],
        ]);
    }

    private function catalogKey(PurchaseOrder $order): string
    {
        return CatalogItem::makeKey($order->product_model, $order->product_serial_no, $order->product_var_size);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(PurchaseOrder $order): array
    {
        return [
            ...$order->toSummaryArray(),
            'version' => $order->version,
            'salesman_id' => $order->salesman_id,
            'note' => $order->note,
            'catalog_key' => $this->catalogKey($order),
            'product' => $this->snapshotProduct($order),
            'created_by' => $order->creator->name,
            'updated_by' => $order->updater?->name,
            'updated_at' => $order->updated_at?->toIso8601String(),
            'approved_by' => $order->approver?->name,
            'approved_at' => $order->approved_at?->toIso8601String(),
            'cancelled_by' => $order->canceller?->name,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'cancel_reason' => $order->cancel_reason,
            'erp_reference' => $order->erp_reference,
            'erp_message' => $order->erp_message,
            'erp_synced_at' => $order->erp_synced_at?->toIso8601String(),
        ];
    }

    /**
     * Data produk dari snapshot PO (tetap benar walau master berubah).
     *
     * @return array<string, mixed>
     */
    private function snapshotProduct(PurchaseOrder $order): array
    {
        return [
            'key' => $this->catalogKey($order),
            'label' => $order->product_label,
            'photo_url' => ProductPhotos::url($order->product_photo),
            'weight_min' => $order->product_weight_min !== null ? (float) $order->product_weight_min : null,
            'weight_max' => $order->product_weight_max !== null ? (float) $order->product_weight_max : null,
            'is_dc' => $order->product_is_dc,
            'platform_tray' => $order->platform_tray,
            'min_order' => $order->min_order,
            'carat_ids' => array_values(array_unique($order->items->pluck('carat_id')->all())),
            'is_active' => true,
        ];
    }

    /**
     * Referensi form ubah: customer milik salesman PO, kadar, warna sepuh, pengaturan.
     *
     * @return array<string, mixed>
     */
    private function editReference(PurchaseOrder $order): array
    {
        return [
            'salesmen' => [[
                'id' => $order->salesman_id,
                'code' => $order->salesman_code,
                'name' => $order->salesman !== null ? $order->salesman->Description : $order->salesman_code,
            ]],
            'customers' => Customer::query()->active()
                ->where('Salesman', $order->salesman_id)
                ->orderBy('SW')
                ->get(['ID', 'SW', 'Description', 'Salesman'])
                ->map(fn (Customer $customer): array => [
                    'id' => $customer->ID,
                    'code' => $customer->SW,
                    'name' => $customer->Description,
                    'salesman_id' => $customer->Salesman,
                ])->all(),
            'carats' => OrderCarats::all(),
            'sepuh' => ShortText::query()->sepuh()->active()
                ->orderBy('Description')
                ->get(['ID', 'SW', 'Description'])
                ->map(fn (ShortText $text): array => ['id' => $text->ID, 'code' => $text->SW, 'label' => $text->Description])
                ->all(),
            'settings' => [
                'require_date_months' => (int) config('salespo.order.require_date_months'),
                'max_backdate_days' => (int) config('salespo.order.max_backdate_days'),
                'max_qty_per_cell' => (int) config('salespo.order.max_qty_per_cell'),
                'max_lines' => (int) config('salespo.order.max_lines'),
                'stock_code' => (string) config('salespo.order.stock_code'),
            ],
        ];
    }

    /**
     * Kolom kadar standar + kadar lain yang kebetulan ada di PO (bila konfigurasi berubah).
     *
     * @return list<array{id: int, code: string, color: string}>
     */
    private function caratsFor(PurchaseOrder $order): array
    {
        $carats = OrderCarats::all();
        $known = array_column($carats, 'id');

        foreach ($order->items as $item) {
            if (! in_array($item->carat_id, $known, true)) {
                $carats[] = ['id' => $item->carat_id, 'code' => $item->carat_code, 'color' => OrderCarats::color($item->carat_id)];
                $known[] = $item->carat_id;
            }
        }

        return $carats;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function salesmanOptions(): array
    {
        return array_values(Employee::query()->orderBy('SW')->get(['ID', 'SW', 'Description'])
            ->map(fn (Employee $employee): array => [
                'value' => (string) $employee->ID,
                'label' => $employee->SW.' — '.$employee->Description,
            ])->all());
    }
}
