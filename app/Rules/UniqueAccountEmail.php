<?php

namespace App\Rules;

use App\Models\Account;
use App\Models\Cooperation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An e-mail address that no account has yet. Adding a user (admin form, API and the registration page) no
 * longer links an existing account to another cooperation, so the message tells in which environment it is.
 */
class UniqueAccountEmail implements ValidationRule
{
    public function __construct(private readonly Cooperation $cooperation)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $account = Account::where('email', $value)->first();

        if (! $account instanceof Account) {
            return;
        }

        $message = $account->isAssociatedWith($this->cooperation)
            ? 'validation.custom-rules.account-email.own-cooperation'
            : 'validation.custom-rules.account-email.other-cooperation';

        $fail($message)->translate();
    }
}
