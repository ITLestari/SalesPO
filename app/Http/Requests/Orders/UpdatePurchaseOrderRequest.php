<?php

namespace App\Http\Requests\Orders;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Ubah PO: hanya qty per kadar. Produk, salesman, dan customer tetap.
 * `version` = hash isi PO saat halaman dibuka (optimistic lock, 409 bila sudah berubah).
 */
class UpdatePurchaseOrderRequest extends FormRequest
{
    use OrderFormRules;

    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('update', $this->route('order'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'string', 'size:16', 'regex:/^[0-9a-f]+$/'],
            ...$this->quantityRules('qty'),
        ];
    }
}
