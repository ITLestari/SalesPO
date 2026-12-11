<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Models\ProductOrder;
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
    public function __invoke(Request $request, ProductOrder $order): Response
    {
        $order->loadMissing(ProductOrder::summaryRelations());
        Gate::authorize('view', $order);

        $row = OrderGrid::row($order);

        return Pdf::loadView('pdf.purchase-order', [
            'order' => $order,
            'salesmanCode' => $order->item !== null ? $order->item->salesmanLabel() : '-',
            'carats' => OrderCarats::all(),
            'rows' => [$row],
            'totals' => OrderGrid::totals([$row]),
            'photo' => ProductPhotos::dataUriFor($order->Product),
            'printedAt' => now(),
            'printedBy' => $request->user()->SW,
        ])->setPaper('a4', 'portrait')->stream('PO-'.$order->number().'.pdf');
    }
}
