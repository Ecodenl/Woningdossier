<?php

namespace App\Http\Requests\Api\V1\Cooperation;

use App\Helpers\RoleHelper;
use App\Helpers\ScanAvailabilityHelper;
use App\Helpers\ToolQuestionHelper;
use App\Http\Requests\Api\ApiRequest;
use App\Models\Cooperation;
use App\Models\Scan;
use App\Models\ToolQuestion;
use App\Rules\HouseNumber;
use App\Rules\HouseNumberExtension;
use App\Rules\PhoneNumber;
use App\Rules\PostalCode;
use App\Rules\UniqueAccountEmail;
use App\Services\CooperationScanService;
use App\Services\SmartTwin\RegistrationQuestions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterFormRequest extends ApiRequest
{
    private ?Cooperation $cooperation = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * so fields can be modified or added before validation.
     */
    public function prepareForValidation(): void
    {
        $this->cooperation = $this->route('cooperation');

        // Add new data field before it gets sent to the validator
        $this->merge([
            'house_number_extension' => strtolower(preg_replace("/[\s-]+/", '', $this->get('house_number_extension', ''))),
        ]);

        // The phone number is optional. An invalid phone number must never prevent a resident from getting an
        // account, so we drop it instead of failing the whole registration.
        $phoneNumber = $this->input('phone_number');
        $isValid = (new PhoneNumber())->passes('phone_number', $phoneNumber)
            // The users.phone_number column is a varchar(255); formatting characters do not count towards the digits.
            && mb_strlen((string) $phoneNumber) <= 255;
        if (! blank($phoneNumber) && ! $isValid) {
            Log::channel('api')->warning('Invalid phone number dropped from registration', [
                'cooperation' => $this->route('cooperation')?->slug,
                'contact_id' => $this->input('extra.contact_id'),
            ]);

            $this->merge(['phone_number' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $country = $this->cooperation->country;

        $rules = [
            'email' => ['required', 'string', 'email', 'max:255', new UniqueAccountEmail($this->cooperation)],
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'postal_code' => ['required', new PostalCode($country)],
            'number' => ['required', 'integer', new HouseNumber($country)],
            // TODO: API behaviour is apparently different from the main application....
            'house_number_extension' => ['nullable', 'string', new HouseNumberExtension($country)],
            'street' => 'required|string|max:255',
            'city' => 'required|string|max:255',
            'phone_number' => ['nullable', new PhoneNumber($country)],
            'extra.contact_id' => ['nullable', 'numeric', 'integer', 'gt:0'],

            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::in([RoleHelper::ROLE_RESIDENT, RoleHelper::ROLE_COACH])],

            'scans' => ['nullable', 'array'],
            'scans.type' => ['nullable', 'string', Rule::in(array_keys(CooperationScanService::translationMap()))],
            'scans.small_measures_enabled' => ['nullable', 'boolean'],
        ];

        // Optional here, also in a cooperation with SmartTwin: requiring them would break existing calls. Their
        // own validation would let the short of any question's option through, so they get their options instead.
        $registrationRules = RegistrationQuestions::rules(false);

        $toolQuestionAnswers = $this->input('tool_questions', []);
        foreach ($toolQuestionAnswers as $toolQuestionShort => $toolQuestionAnswer) {
            if (in_array($toolQuestionShort, ToolQuestionHelper::SUPPORTED_API_SHORTS)) {
                $toolQuestion = ToolQuestion::findByShort($toolQuestionShort);
                if ($toolQuestion instanceof ToolQuestion) {
                    $rules["tool_questions.{$toolQuestionShort}"] = $registrationRules["tool_questions.{$toolQuestionShort}"]
                        ?? $toolQuestion->validation;
                }
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator)
    {
        $validator->after(function (Validator $validator) {
            $contactId = $this->input('extra.contact_id');
            // If contact_id is set we want to ensure it's unique PER cooperation
            if (! empty($contactId)) {
                $query = DB::table('users')->where('extra->contact_id', $contactId)
                    ->where('cooperation_id', $this->cooperation->id);

                // We found a user, so one exists with this contact ID
                if ($query->first() instanceof \stdClass) {
                    $validator->errors()->add('extra.contact_id', __(
                        'validation.custom-rules.api.contact-id-unique',
                        ['attribute' => __('validation.attributes')['users.extra.contact_id']]
                    ));
                }
            }

            // Small measures can only be toggled for the quick scan, so the building must end up with one: either
            // through the given scan type or, without one, through the cooperation's scans.
            $smallMeasuresEnabled = $this->input('scans.small_measures_enabled');
            if (! is_null($smallMeasuresEnabled)
                && ! $validator->errors()->hasAny(['scans', 'scans.type', 'scans.small_measures_enabled'])
            ) {
                $scanType = $this->input('scans.type');
                $scanShorts = is_null($scanType)
                    ? $this->cooperation->scans->pluck('short')->all()
                    : ScanAvailabilityHelper::scanShortsForType($scanType);

                if (! in_array(Scan::QUICK, $scanShorts)) {
                    $validator->errors()->add('scans.small_measures_enabled', __(
                        'validation.custom-rules.api.small-measures-requires-quick-scan',
                        ['attribute' => __('validation.attributes')['scans.small_measures_enabled']]
                    ));
                }
            }
        });
    }
}
