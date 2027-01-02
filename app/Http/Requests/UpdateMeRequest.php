<?php

namespace App\Http\Requests;

use App\Rules\ValidGhanaPhoneNumber;
use App\Support\GhanaPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Fields that are not sent stay unchanged. An empty phone removes the number.
 */
class UpdateMeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->phone)) {
            $this->merge(['phone' => GhanaPhoneNumber::toInternational($this->phone) ?? $this->phone]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', new ValidGhanaPhoneNumber],
        ];
    }
}
