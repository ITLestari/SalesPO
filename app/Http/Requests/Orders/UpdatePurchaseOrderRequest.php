<?php

namespace App\Http\Requests\Orders;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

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
            'version' => ['required', 'integer', 'min:1'],
            ...$this->orderRules(),
        ];
    }
}
