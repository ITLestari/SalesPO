<?php

use App\Enums\ErpSyncStatus;
use App\Enums\OrderPurpose;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CatalogItem;

test('hanya MPC dan admin yang wajib 2FA dan dapat mengelola semua PO', function (UserRole $role, bool $privileged) {
    expect($role->requiresTwoFactor())->toBe($privileged)
        ->and($role->canManageAllOrders())->toBe($privileged);
})->with([
    'sales' => [UserRole::Sales, false],
    'mpc' => [UserRole::Mpc, true],
    'admin' => [UserRole::Admin, true],
]);

test('kode status PO selaras ERP (A/P/C) dan hanya A yang dapat diubah', function () {
    expect(PurchaseOrderStatus::Active->value)->toBe('A')
        ->and(PurchaseOrderStatus::Posted->value)->toBe('P')
        ->and(PurchaseOrderStatus::Cancelled->value)->toBe('C')
        ->and(PurchaseOrderStatus::Active->isEditable())->toBeTrue()
        ->and(PurchaseOrderStatus::Posted->isEditable())->toBeFalse()
        ->and(PurchaseOrderStatus::Cancelled->isEditable())->toBeFalse();
});

test('label status berbahasa Indonesia', function () {
    expect(PurchaseOrderStatus::Active->label())->toBe('Aktif')
        ->and(PurchaseOrderStatus::Posted->label())->toBe('Posting')
        ->and(PurchaseOrderStatus::Cancelled->label())->toBe('Batal')
        ->and(ErpSyncStatus::Rejected->label())->toBe('Ditolak ERP')
        ->and(OrderPurpose::Stock->label())->toBe('Stok');
});

test('keperluan baris selaras worksuggestion.Purpose ERP', function () {
    expect(OrderPurpose::Customer->value)->toBe('Customer')
        ->and(OrderPurpose::Stock->value)->toBe('Stock');
});

test('kunci kartu produk = model-serial-ukuran', function () {
    expect(CatalogItem::makeKey(501, 10417, 175))->toBe('501-10417-175')
        ->and(CatalogItem::makeKey(502, 2201, 0))->toBe('502-2201-0');
});
