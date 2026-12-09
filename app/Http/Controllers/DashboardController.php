<?php

namespace App\Http\Controllers;

use App\Enums\ErpSyncStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $manageAll = $user->canManageAllOrders();

        /** @return Builder<PurchaseOrder> */
        $visible = fn (): Builder => PurchaseOrder::query()->visibleTo($user);

        $counts = $visible()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return Inertia::render('Dashboard', [
            'stats' => [
                'active' => (int) ($counts[PurchaseOrderStatus::Active->value] ?? 0),
                'posted' => (int) ($counts[PurchaseOrderStatus::Posted->value] ?? 0),
                'cancelled' => (int) ($counts[PurchaseOrderStatus::Cancelled->value] ?? 0),
                'today' => $visible()->where('submitted_at', '>=', today())->count(),
                'erp_rejected' => $manageAll
                    ? $visible()->where('erp_status', ErpSyncStatus::Rejected->value)->count()
                    : 0,
            ],
            'pending' => $manageAll
                ? $visible()->where('status', PurchaseOrderStatus::Active->value)->orderBy('submitted_at')->limit(5)->get()
                    ->map(fn (PurchaseOrder $order): array => $order->toSummaryArray())->all()
                : [],
            'recent' => $visible()->latest('id')->limit(5)->get()
                ->map(fn (PurchaseOrder $order): array => $order->toSummaryArray())->all(),
        ]);
    }
}
