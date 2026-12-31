<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\LowercasesEmail;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use LowercasesEmail;

    /**
     * Only calls from the website carry a session, and signing in needs one.
     */
    public function authorize(): bool
    {
        return $this->hasSession();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }
}
