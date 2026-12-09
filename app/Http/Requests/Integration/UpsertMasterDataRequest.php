<?php

namespace App\Http\Requests\Integration;

use App\Actions\MasterData\MasterEntities;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Batch master data dari konektor ERP. Aturan per kolom diambil dari model cermin entitas.
 */
class UpsertMasterDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Sudah diautentikasi oleh VerifyIntegrationSignature.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $class = MasterEntities::modelFor((string) $this->route('entity'));
        $primaryKey = (new $class)->getKeyName();
        $limit = (int) config('integration.master_batch_limit', 1000);

        $rules = [
            'batch_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'items' => ['present', 'array', 'max:'.$limit],
            'items.*' => ['array'],
            'deleted_ids' => ['sometimes', 'array', 'max:'.$limit],
            'deleted_ids.*' => ['integer', 'min:0'],
        ];

        foreach ($class::syncRules() as $column => $columnRules) {
            $rules["items.*.$column"] = $columnRules;
        }

        $rules["items.*.$primaryKey"] = [...(array) $rules["items.*.$primaryKey"], 'distinct'];

        return $rules;
    }
}
