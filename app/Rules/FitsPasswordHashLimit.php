<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Bcrypt hanya memakai 72 byte pertama dari kata sandi. Kata sandi yang lebih panjang
 * ditolak saat validasi agar tidak pernah terpotong diam-diam (ASVS 5.0 V6.2.8).
 */
class FitsPasswordHashLimit implements ValidationRule
{
    public const MAX_BYTES = 72;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > self::MAX_BYTES) {
            $fail('Kata sandi terlalu panjang (maksimal '.self::MAX_BYTES.' byte; huruf beraksen/emoji dihitung lebih dari 1 byte).');
        }
    }
}
