<?php

namespace App\Http\Controllers;

use App\Models\ProductOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        /** @return Builder<ProductOrder> */
        $visible = fn (): Builder => ProductOrder::query()->visibleTo($user);

        return Inertia::render('Dashboard', [
            'stats' => [
                'today' => $visible()->where('CreateDate', '>=', today())->count(),
                'month' => $visible()->where('CreateDate', '>=', today()->startOfMonth())->count(),
                'total' => $visible()->count(),
            ],
            'recent' => $visible()
                ->with(ProductOrder::summaryRelations())
                ->orderByDesc('ID')
                ->limit(5)
                ->get()
                ->map(fn (ProductOrder $order): array => $order->toSummaryArray())
                ->all(),
        ]);
    }
}
