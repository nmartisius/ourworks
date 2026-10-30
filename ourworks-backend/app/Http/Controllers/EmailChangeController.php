<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChanged;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changing the account's email. The new address only takes over once
 * confirmed from its own inbox, and the old address is told afterwards.
 */
class EmailChangeController extends Controller
{
    private const LINK_MINUTES = 60;

    /**
     * Ask to change the email address. A confirmation link goes to the new address.
     */
    public function store(Request $request): UserResource
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $user = $request->user();
        $validated = $request->validate([
            'email' => ['required', 'string', 'max:254', 'email:rfc,strict,spoof', Rule::notIn([$user->email]), Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'current_password:web'],
        ], [
            'email.not_in' => 'That is already your email address.',
            'email.unique' => 'That email address is already in use.',
        ]);

        $user->forceFill(['pending_email' => $validated['email']])->save();

        $signedPath = URL::temporarySignedRoute(
            'user.email.confirm',
            now()->addMinutes(self::LINK_MINUTES),
            ['id' => $user->id, 'hash' => sha1($validated['email'])],
            absolute: false,
        );
        parse_str((string) parse_url($signedPath, PHP_URL_QUERY), $signature);

        Notification::route('mail', $validated['email'])->notify(new ConfirmEmailChange(
            config('app.frontend_url').'/confirm-email?'.http_build_query([
                'id' => $user->id,
                'hash' => sha1($validated['email']),
                ...$signature,
            ]),
        ));

        return UserResource::make($user->load('pseudonyms'));
    }

    /**
     * Confirm the new address from the link sent to it, while signed in to the
     * same account. The address counts as verified, since the link reached it.
     */
    public function confirm(Request $request, string $id, string $hash): UserResource
    {
        $user = $request->user();

        if ((string) $user->id !== $id || $user->pending_email === null || ! hash_equals(sha1($user->pending_email), $hash)) {
            abort(403, 'This link is for a different address or account, or the change was cancelled.');
        }

        $oldEmail = $user->email;
        $newEmail = $user->pending_email;

        try {
            DB::transaction(function () use ($user, $newEmail, $oldEmail): void {
                $user->forceFill([
                    'email' => $newEmail,
                    'email_verified_at' => now(),
                    'pending_email' => null,
                ])->save();

                DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'That email address is now used by another account.']);
        }

        Notification::route('mail', $oldEmail)->notify(new EmailChanged(self::mask($newEmail)));

        return UserResource::make($user->load('pseudonyms'));
    }

    /**
     * Cancel a pending change.
     */
    public function destroy(Request $request): UserResource
    {
        $request->user()->forceFill(['pending_email' => null])->save();

        return UserResource::make($request->user()->load('pseudonyms'));
    }

    /**
     * "reader@example.com" becomes "r****r@example.com", enough for the owner to recognise.
     */
    private static function mask(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2);

        return Str::substr($local, 0, 1).str_repeat('*', max(1, Str::length($local) - 2)).Str::substr($local, -1).'@'.$domain;
    }
}
