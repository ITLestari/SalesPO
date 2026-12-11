<?php

namespace App\Http\Requests\Integration;

use App\Actions\MasterData\MasterEntities;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Batch master data dari konektor ERP. Aturan per kolom mengikuti struktur tabel pengguna
 * (MasterEntities::rules()).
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
        $entity = (string) $this->route('entity');
        $limit = (int) config('integration.master_batch_limit', 1000);

        $rules = [
            'batch_id' => ['required', 'string', 'min:8', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'items' => ['present', 'array', 'max:'.$limit],
            'items.*' => ['array:'.implode(',', MasterEntities::columns($entity))],
            'deleted_ids' => ['sometimes', 'array', 'max:'.$limit],
            'deleted_ids.*' => ['integer', 'min:1', 'max:2147483647'],
        ];

        foreach (MasterEntities::rules($entity) as $column => $columnRules) {
            $rules["items.*.$column"] = $columnRules;
        }

        $rules['items.*.ID'] = [...(array) $rules['items.*.ID'], 'distinct'];

        return $rules;
    }
}
