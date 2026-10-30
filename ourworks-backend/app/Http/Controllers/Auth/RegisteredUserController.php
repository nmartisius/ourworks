<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\LegalPage;
use App\Models\User;
use App\Notifications\RegistrationAttempted;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RegisteredUserController extends Controller
{
    /**
     * Create an account together with its first pseudonym, then sign the user
     * in. The user must confirm their age and accept the terms; both are recorded.
     */
    public function store(RegisterRequest $request): JsonResponse
    {
        $email = $request->validated('email');

        if (User::query()->where('email', $email)->exists()) {
            throw $this->emailTakenException($email);
        }

        try {
            $user = DB::transaction(function () use ($request): User {
                $user = User::create($request->safe()->only(['email', 'password']));
                $user->forceFill([
                    'age_confirmed_at' => now(),
                    'terms_accepted_at' => now(),
                    'terms_version' => LegalPage::Terms->version(),
                ])->save();
                $user->pseudonyms()->create(['name' => $request->validated('pseudonym')]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent request claimed the email or the name after validation passed.
            throw User::query()->where('email', $email)->exists()
                ? $this->emailTakenException($email)
                : ValidationException::withMessages(['pseudonym' => 'This name is taken or too similar to an existing name.']);
        }

        event(new Registered($user));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return UserResource::make($user->load('pseudonyms'))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Tell the account owner someone tried to register with their email, at
     * most once an hour so this can't be used to flood their inbox.
     */
    private function emailTakenException(string $email): ValidationException
    {
        RateLimiter::attempt(
            'registration-attempted:'.hash('sha256', $email),
            maxAttempts: 1,
            callback: fn () => User::query()->where('email', $email)->first()?->notify(new RegistrationAttempted),
            decaySeconds: 3600,
        );

        return ValidationException::withMessages([
            'email' => 'An account with this email already exists. We have sent that address an email with sign-in instructions.',
        ]);
    }
}
