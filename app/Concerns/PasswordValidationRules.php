<?php

namespace App\Concerns;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

trait PasswordValidationRules
{
    /**
     * Get the validation rules used to validate passwords.
     *
     * @return array<int, Password|ValidationRule|Closure|array<mixed>|string>
     */
    protected function passwordRules(): array
    {
        return ['required', 'string', Password::default(), 'confirmed'];
    }

    /**
     * Kata sandi saat ini. Aturan bawaan `current_password` memakai Hash::check sehingga tidak
     * cocok untuk kata sandi teks biasa (ADR-0007); dibandingkan lewat User::passwordMatches().
     *
     * @return array<int, Password|ValidationRule|Closure|array<mixed>|string>
     */
    protected function currentPasswordRules(): array
    {
        return [
            'required',
            'string',
            function (string $attribute, mixed $value, Closure $fail): void {
                $user = $this->user();

                if (! $user instanceof User || ! is_string($value) || ! $user->passwordMatches($value)) {
                    $fail('Kata sandi saat ini salah.');
                }
            },
        ];
    }
}
