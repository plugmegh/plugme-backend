<?php

namespace App\Rules;

use App\Support\GhanaPhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts a Ghana phone number in any usual way of writing it.
 */
class ValidGhanaPhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || GhanaPhoneNumber::toInternational($value) === null) {
            $fail('Enter a valid Ghana phone number');
        }
    }
}
