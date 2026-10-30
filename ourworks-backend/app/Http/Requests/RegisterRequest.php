<?php

namespace App\Http\Requests;

use App\Models\Pseudonym;
use App\Models\User;
use App\Services\TurnstileService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Normalize the email so it matches how addresses are stored.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254', 'email:rfc,strict,spoof'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'pseudonym' => Pseudonym::nameRules(),
            'turnstile_token' => [
                Rule::requiredIf(fn (): bool => app(TurnstileService::class)->enabled()),
                'nullable',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $turnstile = app(TurnstileService::class);

                    if ($turnstile->enabled() && ! $turnstile->verify($value, $this->ip())) {
                        $fail('The bot check failed. Please try again.');
                    }
                },
            ],
            'age_confirmed' => ['accepted'],
            'terms_accepted' => ['accepted'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'turnstile_token.required' => 'Please complete the bot check.',
            'age_confirmed.accepted' => 'You must be at least '.User::MINIMUM_AGE.' years old to join.',
            'terms_accepted.accepted' => 'Agree to the Terms of Service and Privacy Policy to join.',
        ];
    }
}
