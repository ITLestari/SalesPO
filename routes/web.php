<?php

use App\Http\Controllers\Admin\SyncController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Data\CatalogSyncController;
use App\Http\Controllers\Data\ReferenceDataController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Orders\OrderActionController;
use App\Http\Controllers\Orders\PurchaseOrderController;
use App\Http\Controllers\Orders\PurchaseOrderPdfController;
use App\Http\Controllers\ProductPhotoController;
use App\Http\Controllers\RecapController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'active', 'two-factor.enrolled'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Purchase Order
    Route::get('orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
    Route::get('orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
    Route::inertia('orders/drafts', 'orders/Drafts')->name('orders.drafts');
    Route::post('orders', [PurchaseOrderController::class, 'store'])->middleware('throttle:order-submit')->name('orders.store');
    Route::get('orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
    Route::get('orders/{order}/edit', [PurchaseOrderController::class, 'edit'])->name('orders.edit');
    Route::put('orders/{order}', [PurchaseOrderController::class, 'update'])->middleware('throttle:order-submit')->name('orders.update');
    Route::post('orders/{order}/approve', [OrderActionController::class, 'approve'])->middleware('throttle:order-submit')->name('orders.approve');
    Route::post('orders/{order}/cancel', [OrderActionController::class, 'cancel'])->middleware('throttle:order-submit')->name('orders.cancel');
    Route::get('orders/{order}/pdf', PurchaseOrderPdfController::class)->name('orders.pdf');

    // Rekap per produk (MPC/Admin)
    Route::get('recap', [RecapController::class, 'index'])->name('recap.index');
    Route::get('recap/pdf', [RecapController::class, 'pdf'])->name('recap.pdf');

    // Notifikasi
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

    // Data untuk mode offline (IndexedDB) & foto produk privat
    Route::get('data/reference', ReferenceDataController::class)->name('data.reference');
    Route::get('data/catalog', CatalogSyncController::class)->name('data.catalog');
    Route::get('product-photos/{photo}', ProductPhotoController::class)
        ->where('photo', '[A-Za-z0-9][A-Za-z0-9._-]{0,119}')
        ->name('product-photos.show');

    // Admin
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('users/{user}/reset-two-factor', [UserController::class, 'resetTwoFactor'])->name('users.reset-two-factor');

        Route::get('sync', [SyncController::class, 'index'])->name('sync.index');
        Route::post('sync/rebuild-catalog', [SyncController::class, 'rebuildCatalog'])->name('sync.rebuild-catalog');
        Route::post('orders/{order}/requeue', [OrderActionController::class, 'requeue'])->name('orders.requeue');
    });
});

require __DIR__.'/settings.php';
