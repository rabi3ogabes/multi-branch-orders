<?php

namespace App\Http\Requests\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Every field is optional; only the ones sent change.
 *
 * The date of birth earns a birthday treat once a year, so it is set once:
 * a customer at least 13 years old picks it, and from then on only HQ can
 * change it (Users in the admin). Sending the same date again is fine;
 * changing or clearing it is refused.
 */
class UpdateProfileRequest extends FormRequest
{
    public const MIN_AGE = 13;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'locale' => ['sometimes', 'string', Rule::in((array) config('platform.locales'))],
            'push_opt_in' => ['sometimes', 'boolean'],
            'wa_opt_in' => ['sometimes', 'boolean'],
            'birthday' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.self::latestBirthday()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'birthday.before_or_equal' => __('customer.profile.birthday_too_young', ['age' => self::MIN_AGE]),
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->user();
            if (! $this->exists('birthday') || ! $user instanceof User) {
                return;
            }

            $current = Customer::for($user)->birthday?->format('Y-m-d');
            if ($current !== null && $this->input('birthday') !== $current) {
                $validator->errors()->add('birthday', __('customer.profile.birthday_locked'));
            }
        }];
    }

    /** The latest date of birth allowed today: MIN_AGE years ago. */
    public static function latestBirthday(): string
    {
        return CarbonImmutable::today()->subYears(self::MIN_AGE)->toDateString();
    }
}
