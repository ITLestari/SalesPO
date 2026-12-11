<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dipicu setiap kali AuditTrail mencatat event (dipakai test dan titik perluasan di masa depan).
 */
final class AuditRecorded
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $event,
        public readonly array $context,
    ) {}
}
