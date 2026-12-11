<?php

namespace App\Http\Controllers;

use App\Models\ProductOrder;
use App\Support\OrderCarats;
use App\Support\OrderNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notifikasi "PO baru" untuk MPC/Admin, diturunkan dari data productorder (tanpa tabel
 * notifikasi; ADR-0007). PO baru = ID lebih besar dari penanda "terakhir dilihat".
 */
class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $lastSeen = OrderNotifications::lastSeen($user) ?? 0;

        $items = ProductOrder::query()
            ->with(ProductOrder::summaryRelations())
            ->orderByDesc('ID')
            ->paginate(20)
            ->through(fn (ProductOrder $order): array => [
                ...$order->toSummaryArray(),
                'is_new' => $order->ID > $lastSeen && $order->CreateBy !== $user->SW,
                'url' => route('orders.show', $order, false),
            ]);

        // Prop halaman sengaja bukan `notifications`: nama itu dipakai shared prop
        // `notifications.unread` (lonceng di header) dan akan tertimpa.
        return Inertia::render('notifications/Index', [
            'items' => $items,
            'carats' => OrderCarats::all(),
        ]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        OrderNotifications::markAllRead($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Semua PO baru ditandai sudah dilihat.']);

        return back();
    }
}
