<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Support\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengaturan keamanan akun: ganti kata sandi. 2FA & passkey ditunda karena tabel user
 * tidak punya kolom untuk menyimpannya (ADR-0007).
 */
class SecurityController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/Security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'passwordMax' => (int) config('salespo.password.max', 20),
        ]);
    }

    /**
     * Kata sandi disimpan teks biasa di user.Password (keputusan pemilik, ADR-0007).
     * Sesi lain akun ini berakhir pada request berikutnya (middleware auth.session).
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->Password = (string) $request->validated('password');
        $user->save();

        AuditTrail::record('auth.password_changed', $user, user: $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kata sandi diperbarui.']);

        return back();
    }
}
