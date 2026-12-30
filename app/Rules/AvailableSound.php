<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A sound the web app would offer for this domain: one of its recordings or an installed sound. */
class AvailableSound implements ValidationRule
{
    public function __construct(private string $domainUuid) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $sounds = array_merge(...array_column(getSoundsCollectionGrouped($this->domainUuid), 'items'));

        if (! is_string($value) || ! in_array($value, array_column($sounds, 'value'), true)) {
            $fail('The :attribute must be a recording in this domain or an installed sound.');
        }
    }
}
