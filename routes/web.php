<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Data\CatalogSyncController;
use App\Http\Controllers\Data\ReferenceDataController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Orders\PurchaseOrderController;
use App\Http\Controllers\Orders\PurchaseOrderPdfController;
use App\Http\Controllers\ProductPhotoController;
use App\Http\Controllers\RecapController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

// auth.session: sesi lain berakhir bila kata sandi diganti; active: sesi berakhir bila hak akses dicabut.
Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Purchase Order (productorder + productorderitem)
    Route::get('orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
    Route::get('orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
    Route::inertia('orders/drafts', 'orders/Drafts')->name('orders.drafts');
    Route::post('orders', [PurchaseOrderController::class, 'store'])->middleware('throttle:order-submit')->name('orders.store');
    Route::get('orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{order}/edit', [PurchaseOrderController::class, 'edit'])->name('orders.edit');
    Route::put('orders/{order}', [PurchaseOrderController::class, 'update'])->middleware('throttle:order-submit')->name('orders.update');
    Route::delete('orders/{order}', [PurchaseOrderController::class, 'destroy'])->middleware('throttle:order-submit')->name('orders.destroy');
    Route::get('orders/{order}/pdf', PurchaseOrderPdfController::class)->name('orders.pdf');

    // MPC & Admin: rekap per produk dan notifikasi PO baru
    Route::middleware('role:mpc,admin')->group(function () {
        Route::get('recap', [RecapController::class, 'index'])->name('recap.index');
        Route::get('recap/pdf', [RecapController::class, 'pdf'])->name('recap.pdf');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    });

    // Data untuk mode offline (IndexedDB) & foto produk privat
    Route::get('data/reference', ReferenceDataController::class)->name('data.reference');
    Route::get('data/catalog', CatalogSyncController::class)->name('data.catalog');
    Route::get('product-photos/{photo}', ProductPhotoController::class)
        ->where('photo', '[1-9][0-9]{0,9}\.(jpg|jpeg|png|webp)')
        ->name('product-photos.show');

    // Admin: akun pengguna (tabel user)
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    });
});

require __DIR__.'/settings.php';
