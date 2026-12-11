<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Orders\CreatePurchaseOrder;
use App\Actions\Orders\DeletePurchaseOrder;
use App\Actions\Orders\UpdatePurchaseOrder;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\DeletePurchaseOrderRequest;
use App\Http\Requests\Orders\OrderIndexRequest;
use App\Http\Requests\Orders\StorePurchaseOrderRequest;
use App\Http\Requests\Orders\UpdatePurchaseOrderRequest;
use App\Models\ProductOrder;
use App\Models\User;
use App\Support\OrderCarats;
use App\Support\OrderGrid;
use App\Support\ProductPhotos;
use App\Support\ReferenceData;
use Illuminate\Database\Eloquent\Builder;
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
        $salesman = $manageAll && isset($filters['salesman']) ? (int) $filters['salesman'] : null;

        $orders = ProductOrder::query()
            ->visibleTo($user)
            ->search($filters['q'] ?? null)
            ->createdBetween($filters['from'] ?? null, $filters['to'] ?? null)
            ->when($salesman !== null, fn (Builder $query) => $query->whereHas('item', fn (Builder $item) => $item->where('Salesman', $salesman)))
            ->with(ProductOrder::summaryRelations())
            ->orderByDesc('ID')
            ->paginate((int) config('salespo.order.per_page', 20))
            ->withQueryString()
            ->through(fn (ProductOrder $order): array => [
                ...$order->toSummaryArray(),
                'can_update' => $user->can('update', $order),
            ]);

        return Inertia::render('orders/Index', [
            'orders' => $orders,
            'filters' => [
                'q' => $filters['q'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'salesman' => $salesman !== null ? (string) $salesman : '',
            ],
            'carats' => OrderCarats::all(),
            'salesmen' => $manageAll ? $this->salesmanOptions() : [],
            'canCreate' => $user->can('create', ProductOrder::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', ProductOrder::class);

        // Halaman ini juga di-cache service worker untuk dipakai offline; data referensi &
        // katalog dibaca dari IndexedDB perangkat, bukan dari props.
        return Inertia::render('orders/Create', [
            'canChooseSalesman' => $request->user()->canManageAllOrders(),
        ]);
    }

    public function store(StorePurchaseOrderRequest $request, CreatePurchaseOrder $action): JsonResponse
    {
        ['orders' => $orders, 'created' => $created] = $action->handle($request->user(), $request->validated());

        $first = $orders->first();

        return response()->json([
            'data' => [
                'orders' => $orders->map(fn (ProductOrder $order): array => $order->toSummaryArray())->values(),
                'ids' => $orders->modelKeys(),
                'number' => $orders->map(fn (ProductOrder $order): string => $order->number())->implode(', '),
                'url' => $orders->count() === 1 && $first !== null
                    ? route('orders.show', $first, false)
                    : route('orders.index', absolute: false),
            ],
            'replayed' => ! $created,
        ], $created ? 201 : 200);
    }

    public function show(Request $request, ProductOrder $order): Response
    {
        $order->loadMissing(ProductOrder::summaryRelations());
        Gate::authorize('view', $order);

        $user = $request->user();
        $row = OrderGrid::row($order);

        return Inertia::render('orders/Show', [
            'order' => $this->detail($order),
            'grid' => [
                'carats' => OrderCarats::all(),
                'salesman_code' => $order->item !== null ? $order->item->salesmanLabel() : '-',
                'rows' => [$row],
                'totals' => OrderGrid::totals([$row]),
            ],
            'can' => [
                'update' => $user->can('update', $order),
                'delete' => $user->can('delete', $order),
            ],
        ]);
    }

    public function edit(ProductOrder $order): Response
    {
        $order->loadMissing(ProductOrder::summaryRelations());
        Gate::authorize('update', $order);

        return Inertia::render('orders/Edit', [
            'order' => $this->detail($order),
            'form' => [
                'version' => $order->version(),
                'qty' => $order->item !== null ? $order->item->quantities() : [],
            ],
            'carats' => OrderCarats::all(),
            'settings' => ReferenceData::settings(),
        ]);
    }

    public function update(UpdatePurchaseOrderRequest $request, ProductOrder $order, UpdatePurchaseOrder $action): JsonResponse
    {
        $order = $action->handle($request->user(), $order, $request->validated());
        $order->loadMissing(ProductOrder::summaryRelations());

        return response()->json([
            'data' => [
                ...$order->toSummaryArray(),
                'version' => $order->version(),
                'url' => route('orders.show', $order, false),
            ],
        ]);
    }

    public function destroy(DeletePurchaseOrderRequest $request, ProductOrder $order, DeletePurchaseOrder $action): JsonResponse
    {
        $number = $order->number();
        $action->handle($request->user(), $order, (string) $request->validated('version'));

        return response()->json([
            'message' => "PO {$number} dihapus.",
            'url' => route('orders.index', absolute: false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(ProductOrder $order): array
    {
        $product = $order->productRecord;

        return [
            ...$order->toSummaryArray(),
            'version' => $order->version(),
            'is_today' => $order->isCreatedToday(),
            'product' => [
                'id' => $order->Product,
                'label' => $order->productLabel(),
                'platform' => $product?->Platform,
                'photo_url' => ProductPhotos::urlFor($order->Product),
                'is_active' => $product?->isActive() ?? false,
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function salesmanOptions(): array
    {
        return array_values(User::query()
            ->withRole(UserRole::Sales)
            ->orderBy('SW')
            ->get(['ID', 'SW'])
            ->map(fn (User $salesman): array => [
                'value' => (string) $salesman->ID,
                'label' => $salesman->SW,
            ])->all());
    }
}
