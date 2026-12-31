<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Refuses passwords on the bundled list of widely used ones, ignoring capitals.
 */
class NotCommonPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $list = File::get(resource_path('passwords/common.txt'));

        if (is_string($value) && str_contains("\n{$list}", "\n".Str::lower($value)."\n")) {
            $fail('This password is too common. Choose one that is harder to guess.');
        }
    }
}
