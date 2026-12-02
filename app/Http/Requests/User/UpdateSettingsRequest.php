<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isUser() === true
            && $this->user()?->isActive() === true;
    }

    public function rules(): array
    {
        return [
            'forecast_horizon' => [
                'required',
                'integer',
                'in:3,7',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'forecast_horizon.required' =>
                'Jangka waktu perkiraan wajib dipilih.',

            'forecast_horizon.integer' =>
                'Jangka waktu perkiraan tidak valid.',

            'forecast_horizon.in' =>
                'Pilih jangka waktu 3 atau 7 hari.',
        ];
    }
}