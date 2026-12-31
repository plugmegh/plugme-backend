<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Str;

/**
 * Accounts are stored with a lowercase email, so input is lowered before it is checked.
 */
trait LowercasesEmail
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => Str::lower($this->email)]);
        }
    }
}
