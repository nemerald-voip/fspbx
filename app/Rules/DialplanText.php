<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Free text that ends up in dialplan XML or a FreeSWITCH variable. Line breaks and other control
 * characters are refused, and so is ${...}, which FreeSWITCH would expand or run as an API call.
 */
class DialplanText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]|\$\{|\$\$/', $value) === 1) {
            $fail('The :attribute contains characters that are not allowed.');
        }
    }
}
