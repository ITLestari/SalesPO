<?php

namespace App\Http\Requests\Orders;

use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePurchaseOrderRequest extends FormRequest
{
    use OrderFormRules;

    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('create', PurchaseOrder::class);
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
            'catalog_key' => ['required', 'string', 'max:40'],
            ...$this->orderRules(),
        ];
    }
}
