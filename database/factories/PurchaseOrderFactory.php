<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * PO minimal untuk pengujian (tanpa baris). Untuk alur lengkap gunakan Action CreatePurchaseOrder.
 *
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'PO-'.now()->format('ym').'-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'client_key' => (string) Str::uuid(),
            'salesman_id' => 101,
            'salesman_code' => 'DIAN',
            'product_model' => 501,
            'product_serial_no' => 10417,
            'product_var_size' => 175,
            'product_label' => 'GRKT - 10417 (P175)',
            'product_photo' => null,
            'product_weight_min' => '9.825',
            'product_weight_max' => '9.825',
            'product_is_dc' => true,
            'platform_tray' => 14,
            'min_order' => 1,
            'trans_date' => today()->toDateString(),
            'require_date' => today()->addMonth()->toDateString(),
            'is_urgent' => false,
            'note' => null,
            'status' => PurchaseOrderStatus::Active,
            'total_qty' => 0,
            'version' => 1,
            'created_by' => User::factory(),
            'submitted_at' => now(),
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseOrderStatus::Posted,
            'approved_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PurchaseOrderStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'Uji pembatalan',
        ]);
    }
}
