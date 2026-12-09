<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validasi form akun (buat & ubah) oleh Admin.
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
            $this->merge(['username' => mb_strtolower(trim((string) $this->input('username')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $target = $this->route('user');
        $creating = ! $target instanceof User;

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => $creating
                ? ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9._-]+$/', Rule::unique(User::class)]
                : ['prohibited'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($target instanceof User ? $target->id : null)],
            'password' => [$creating ? 'required' : 'nullable', 'string', Password::default(), 'confirmed'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'employee_id' => [
                Rule::requiredIf($this->input('role') === UserRole::Sales->value),
                'nullable', 'integer', Rule::exists('employee', 'ID'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama',
            'username' => 'username',
            'email' => 'email',
            'password' => 'kata sandi',
            'role' => 'peran',
            'employee_id' => 'salesman ERP',
            'is_active' => 'status aktif',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh huruf kecil, angka, titik, garis bawah, atau tanda hubung.',
            'username.prohibited' => 'Username tidak dapat diubah.',
            'employee_id.required' => 'Akun sales wajib ditautkan ke salesman ERP.',
        ];
    }
}
