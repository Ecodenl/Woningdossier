<?php

namespace App\Http\Requests\Cooperation\Admin\Cooperation;

use App\Helpers\Hoomdossier;
use App\Helpers\HoomdossierSession;
use App\Http\Requests\AddressFormRequest;
use App\Models\Cooperation;
use App\Models\Role;
use App\Rules\PhoneNumber;
use App\Rules\UniqueAccountEmail;
use App\Services\CooperationScanService;
use App\Services\SmartTwin\RegistrationQuestions;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UserFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Logic is in middleware on the routes
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        /** @var Cooperation $cooperationToCheckFor */
        $cooperationToCheckFor = $this->route('cooperationToManage') instanceof Cooperation
            ? $this->route('cooperationToManage')
            : $this->route('cooperation');

        $rules = array_merge([
            'accounts.email' => ['required', 'email', new UniqueAccountEmail($cooperationToCheckFor)],
            'users.first_name' => 'required|string|max:255',
            'users.last_name' => 'required|string|max:255',
            'users.phone_number' => ['nullable', new PhoneNumber('nl')],
            'users.extra.contact_id' => ['nullable', 'numeric', 'integer', 'gt:0'],
            'roles' => ['required', 'array'],
            'roles.*' => [
                'bail',
                Rule::exists('roles', 'id'),
                function (string $attribute, mixed $value, Closure $fail) {
                    $role = Role::find($value);
                    $currentRole = HoomdossierSession::getRole(true);

                    if (! $currentRole instanceof Role || Gate::denies('assign', [$role, Hoomdossier::user(), $currentRole])) {
                        $fail(__('validation.custom-rules.roles.cannot-assign'));
                    }
                },
            ],
            'coach_id' => ['nullable', Rule::exists('users', 'id')],
            'scans.type' => ['required', Rule::in(array_keys(CooperationScanService::translationMap()))],
            'scans.small_measures_enabled' => ['nullable', 'array'],
            'scans.small_measures_enabled.*' => ['nullable'],
        ], (new AddressFormRequest())->setCountry($cooperationToCheckFor->country)->rules());

        // Required as on the registration page: in a cooperation with SmartTwin the tool no longer asks them.
        if (RegistrationQuestions::askedFor($cooperationToCheckFor)) {
            $rules = array_merge($rules, RegistrationQuestions::rules(true));
        }

        return $rules;
    }
}
