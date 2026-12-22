<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() && $this->user()->hasRole(UserRole::MANAGER);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $allowedFileTypes = ['pdf', 'jpg', 'jpeg', 'png'];

        $rules = [
            'settings' => ['required', 'array', 'min:1', 'max:50'],
            'settings.*.key' => ['required', 'string', 'distinct', 'exists:system_settings,key'],
            'settings.*.value' => ['required', 'string', 'max:500'],
        ];

        foreach ((array) $this->input('settings', []) as $index => $setting) {
            if (! is_array($setting)) {
                continue;
            }

            $key = $setting['key'] ?? null;

            if ($key === 'max_upload_size_mb') {
                $rules["settings.{$index}.value"] = ['required', 'integer', 'min:1', 'max:100'];
            } elseif ($key === 'allowed_file_types') {
                $rules["settings.{$index}.value"] = [
                    'required',
                    'string',
                    'max:100',
                    function (string $attribute, mixed $value, \Closure $fail) use ($allowedFileTypes): void {
                        if (! is_string($value)) {
                            $fail('Format tipe file tidak valid.');

                            return;
                        }

                        $tokens = array_map(fn (string $token) => strtolower(trim($token)), explode(',', $value));

                        if ($tokens === [] || in_array('', $tokens, true)) {
                            $fail('Minimal satu tipe file harus diizinkan dan tidak boleh ada token kosong.');

                            return;
                        }

                        if (count($tokens) !== count(array_unique($tokens))) {
                            $fail('Tipe file tidak boleh duplikat.');

                            return;
                        }

                        foreach ($tokens as $token) {
                            if (! in_array($token, $allowedFileTypes, true)) {
                                $fail("Tipe file '{$token}' tidak diizinkan.");

                                return;
                            }
                        }
                    },
                ];
            } elseif ($key === 'app_name') {
                $rules["settings.{$index}.value"] = ['required', 'string', 'min:1', 'max:100'];
            } elseif ($key === 'notification_email_enabled') {
                $rules["settings.{$index}.value"] = ['required', 'string', 'in:true,false,1,0'];
            } else {
                $rules["settings.{$index}.value"] = ['required', 'string', 'max:500'];
            }
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages(): array
    {
        return [
            'settings.required' => 'Pengaturan sistem wajib dikirim.',
            'settings.array' => 'Format pengaturan harus berupa array.',
            'settings.min' => 'Minimal satu pengaturan harus dikirim.',
            'settings.max' => 'Maksimal 50 pengaturan dapat diubah sekaligus.',
            'settings.*.key.required' => 'Key pengaturan wajib diisi.',
            'settings.*.key.distinct' => 'Key pengaturan tidak boleh duplikat.',
            'settings.*.key.exists' => 'Kunci pengaturan tidak valid atau tidak ditemukan dalam sistem.',
            'settings.*.value.required' => 'Nilai pengaturan wajib diisi.',
            'settings.*.value.integer' => 'Ukuran maksimal upload harus berupa angka bulat.',
            'settings.*.value.min' => 'Nilai pengaturan terlalu kecil.',
            'settings.*.value.max' => 'Nilai pengaturan terlalu besar atau terlalu panjang.',
        ];
    }
}
