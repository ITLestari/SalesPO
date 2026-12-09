<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Orders\ApprovePurchaseOrder;
use App\Actions\Orders\CancelPurchaseOrder;
use App\Actions\Orders\RequeueErpSync;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\ApprovePurchaseOrderRequest;
use App\Http\Requests\Orders\CancelPurchaseOrderRequest;
use App\Models\PurchaseOrder;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Aksi status PO dari halaman detail (Inertia): setujui, batalkan, kirim ulang ke ERP.
 */
class OrderActionController extends Controller
{
    public function approve(ApprovePurchaseOrderRequest $request, PurchaseOrder $order, ApprovePurchaseOrder $action): RedirectResponse
    {
        return $this->run($order, fn () => $action->handle($request->user(), $order, (int) $request->validated('version')),
            fn (PurchaseOrder $done) => "PO {$done->number} disetujui (Posting) dan masuk antrean ERP.");
    }

    public function cancel(CancelPurchaseOrderRequest $request, PurchaseOrder $order, CancelPurchaseOrder $action): RedirectResponse
    {
        $version = $request->validated('version');

        return $this->run($order, fn () => $action->handle(
            $request->user(),
            $order,
            (string) $request->validated('reason'),
            $version !== null ? (int) $version : null,
        ), fn (PurchaseOrder $done) => "PO {$done->number} dibatalkan.");
    }

    public function requeue(Request $request, PurchaseOrder $order, RequeueErpSync $action): RedirectResponse
    {
        Gate::authorize('requeue', $order);

        return $this->run($order, fn () => $action->handle($request->user(), $order),
            fn (PurchaseOrder $done) => "PO {$done->number} dikirim ulang ke antrean ERP.");
    }

    /**
     * @param  Closure(): PurchaseOrder  $callback
     * @param  Closure(PurchaseOrder): string  $message
     */
    private function run(PurchaseOrder $order, Closure $callback, Closure $message): RedirectResponse
    {
        try {
            $order = $callback();
            Inertia::flash('toast', ['type' => 'success', 'message' => $message($order)]);
        } catch (ConflictHttpException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);
        }

        return to_route('orders.show', $order);
    }
}
