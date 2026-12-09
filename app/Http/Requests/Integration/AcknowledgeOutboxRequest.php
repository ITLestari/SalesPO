<?php

namespace App\Http\Requests\Integration;

use App\Actions\Integration\AcknowledgeOutboxEvent;
use Illuminate\Foundation\Http\FormRequest;

class AcknowledgeOutboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:'.AcknowledgeOutboxEvent::ACCEPTED.','.AcknowledgeOutboxEvent::REJECTED],
            'reference' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'required_if:status,'.AcknowledgeOutboxEvent::REJECTED, 'string', 'max:255'],
        ];
    }
}
