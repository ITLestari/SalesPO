<?php

namespace App\Http\Requests\Admin;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validasi form akun (buat & ubah) oleh Admin, sesuai kolom tabel `user`:
 * ID (int, opsional saat buat → MAX(ID) + 1), SW (username, maks 10), Password (teks biasa,
 * maks 20), Permission (permission.ID).
 *
 * ID & username tidak dapat diubah: SW dipakai sebagai productorder.CreateBy.
 */
class UserFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User
            ? ($this->user()?->can('update', $target) ?? false)
            : ($this->user()?->can('create', User::class) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('username')) {
            $this->merge(['username' => trim((string) $this->input('username'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = ! $this->route('user') instanceof User;

        return [
            'user_id' => $creating
                ? ['nullable', 'integer', 'min:1', 'max:2147483647', Rule::unique(User::class, 'ID')]
                : ['prohibited'],
            'username' => $creating
                ? ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique(User::class, 'SW')]
                : ['prohibited'],
            'password' => [$creating ? 'required' : 'nullable', 'string', Password::default(), 'confirmed'],
            'permission_id' => ['required', 'integer', Rule::exists(Permission::class, 'ID')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'user_id' => 'ID pengguna',
            'username' => 'username (SW)',
            'password' => 'kata sandi',
            'permission_id' => 'hak akses (permission)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh huruf, angka, titik, garis bawah, atau tanda hubung.',
            'username.unique' => 'Username sudah dipakai.',
            'username.prohibited' => 'Username tidak dapat diubah.',
            'user_id.unique' => 'ID pengguna sudah dipakai.',
            'user_id.prohibited' => 'ID pengguna tidak dapat diubah.',
        ];
    }
}
