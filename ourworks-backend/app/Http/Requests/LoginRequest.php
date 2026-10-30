<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:128'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Check the email and password without signing in, since the account may
     * still need a two-factor code. Failures share one message so the
     * response never reveals whether the email belongs to an account.
     *
     * @throws ValidationException
     */
    public function validatedUser(): User
    {
        $guard = Auth::guard('web');
        $credentials = [
            'email' => Str::lower(trim($this->string('email')->toString())),
            'password' => $this->string('password')->toString(),
        ];

        if (! $guard->validate($credentials)) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        return $guard->getLastAttempted();
    }
}
