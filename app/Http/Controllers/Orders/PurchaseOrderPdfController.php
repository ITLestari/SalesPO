<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Support\OrderCarats;
use App\Support\OrderGrid;
use App\Support\ProductPhotos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cetak PO ke PDF dengan tata letak formulir kertas DokumenOrder.
 */
class PurchaseOrderPdfController extends Controller
{
    public function __invoke(Request $request, PurchaseOrder $order): Response
    {
        Gate::authorize('view', $order);

        $order->load(['items', 'creator', 'approver']);
        $rows = OrderGrid::rows($order->items);

        return Pdf::loadView('pdf.purchase-order', [
            'order' => $order,
            'carats' => OrderCarats::all(),
            'rows' => $rows,
            'totals' => OrderGrid::totals($rows),
            'photo' => ProductPhotos::dataUri($order->product_photo),
            'printedAt' => now(),
            'printedBy' => $request->user()->name,
        ])->setPaper('a4', 'portrait')->stream($order->number.'.pdf');
    }
}
