<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Lenient phone number validation.
 *
 * Residents type phone numbers in many notations (brackets, dots, slashes, dashes, international prefixes, ...),
 * so we strip all formatting and only check that what remains looks like a phone number: an optional "+" or "00"
 * followed by 8 to 15 digits (the maximum length of E.164). The same rule applies to every country; the country
 * passed to the constructor no longer influences the format.
 */
class PhoneNumber extends LocaleBasedRule implements ValidationRule
{
    /**
     * Whitespace (including non-breaking spaces), dashes (including en/em dashes), dots, slashes and brackets.
     */
    public const string FORMATTING_REGEX = '/[\s\p{Z}\-\x{2010}-\x{2015}.\/()]+/u';

    public const string NUMBER_REGEX = '/^(\+|00)?\d{8,15}$/';

    /**
     * Determine if the validation rule passes.
     */
    public function passes(string $attribute, mixed $value): bool
    {
        if (! is_string($value) && ! is_int($value)) {
            return false;
        }

        $digits = preg_replace(self::FORMATTING_REGEX, '', (string) $value);

        // preg_replace returns null on invalid UTF-8.
        if (! is_string($digits)) {
            return false;
        }

        return (bool) preg_match(self::NUMBER_REGEX, $digits);
    }

    /**
     * Get the validation error message.
     */
    public function message(): string
    {
        return trans('validation.phone_number');
    }

    public function validate(string $attribute, mixed $value, \Closure $fail): void
    {
        if (! $this->passes($attribute, $value)) {
            $fail($this->message());
        }
    }
}
