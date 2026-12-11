<?php

namespace App\Http\Requests\Orders;

use App\Models\ProductOrder;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Kiriman form PO: satu produk, satu salesman, beberapa baris customer × kadar.
 * Setiap baris dengan qty > 0 disimpan sebagai satu productorder + productorderitem.
 */
class StorePurchaseOrderRequest extends FormRequest
{
    use OrderFormRules;

    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('create', ProductOrder::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->user();

        return [
            'client_key' => ['required', 'uuid'],
            'salesman_id' => [
                Rule::requiredIf($user instanceof User && $user->canManageAllOrders()),
                'nullable', 'integer', 'min:1',
            ],
            'product_id' => ['required', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:'.(int) config('salespo.order.max_lines', 200)],
            'lines.*' => ['required', 'array:customer_id,qty'],
            'lines.*.customer_id' => ['required', 'integer', 'min:0', 'distinct'],
            ...$this->quantityRules('lines.*.qty'),
        ];
    }
}
