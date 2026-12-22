<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BulkActionRequest',
    required: ['ids'],
    properties: [
        new OA\Property(
            property: 'ids',
            type: 'array',
            items: new OA\Items(type: 'integer'),
            example: [1, 2, 3],
            description: 'Array of resource IDs (1-50 item, unik)'
        ),
    ]
)]
class BulkActionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization is handled by policies in the controller
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public const MAX_IDS = 50;

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_IDS],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Daftar ID harus diisi.',
            'ids.array' => 'Daftar ID harus berupa array.',
            'ids.min' => 'Daftar ID minimal berisi 1 item.',
            'ids.max' => 'Daftar ID maksimal berisi '.self::MAX_IDS.' item.',
            'ids.*.required' => 'Setiap ID wajib diisi.',
            'ids.*.integer' => 'Setiap ID harus berupa angka.',
            'ids.*.distinct' => 'Daftar ID tidak boleh berisi duplikat.',
            'ids.*.min' => 'Setiap ID harus berupa angka positif.',
        ];
    }
}
