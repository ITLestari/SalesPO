<?php

use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

// Profil (nama/email) tidak ada: tabel user hanya punya ID, SW, Password, Permission (ADR-0007).
// Hapus akun mandiri dimatikan: akses dicabut Admin lewat hak akses (permission).
Route::middleware(['auth', 'auth.session', 'active'])->group(function () {
    Route::redirect('settings', '/settings/security');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
