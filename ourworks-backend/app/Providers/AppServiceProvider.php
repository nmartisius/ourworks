<?php

namespace App\Providers;

use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Models\Appeal;
use App\Models\Chapter;
use App\Models\Pseudonym;
use App\Models\Report;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurePasswords();
        $this->configureRateLimiting();
        $this->configureEmailLinks();
        $this->configureModeration();
    }

    /**
     * Roles gate the moderation tools, and reports and log entries refer to
     * their subjects by these short names rather than class names.
     */
    private function configureModeration(): void
    {
        Gate::define('moderate', fn (User $user): bool => $user->role->canModerate());
        Gate::define('administer', fn (User $user): bool => $user->role->isAdmin());

        Relation::morphMap([
            'work' => Work::class,
            'chapter' => Chapter::class,
            'pseudonym' => Pseudonym::class,
            'tag' => Tag::class,
            'user' => User::class,
            'report' => Report::class,
            'appeal' => Appeal::class,
        ]);
    }

    /**
     * Length over complexity, per NIST SP 800-63B. In production, passwords
     * found in public breach corpora are rejected (checked via k-anonymity,
     * so the password itself never leaves the server).
     */
    private function configurePasswords(): void
    {
        Password::defaults(function (): Password {
            $rule = Password::min(12)->max(128);

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * Credential endpoints are limited per account and per IP, so neither
     * guessing one account from many IPs nor many accounts from one IP works.
     */
    private function configureRateLimiting(): void
    {
        $emailKey = fn (Request $request): string => Str::transliterate(Str::lower($request->string('email')->trim()->toString()));

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by('login:'.$emailKey($request).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(10)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request): array => [
            Limit::perMinute(3)->by('reset:'.$emailKey($request).'|'.$request->ip()),
            Limit::perMinute(10)->by('reset-ip:'.$request->ip()),
        ]);

        // Endpoints that re-check the current password (password change, account deletion).
        RateLimiter::for('reauthenticate', fn (Request $request): Limit => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));

        // Tag autocomplete fires on every keystroke, so it gets a generous but finite budget.
        RateLimiter::for('suggestions', fn (Request $request): Limit => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('previews', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Six-digit codes: few tries per pending sign-in (or IP), so guessing one is hopeless.
        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(5)->by(
            'two-factor:'.($request->session()->get(TwoFactorChallengeController::SESSION_KEY)['id'] ?? $request->ip()),
        ));

        RateLimiter::for('appeals', fn (Request $request): Limit => Limit::perHour(5)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('reports', fn (Request $request): Limit => Limit::perHour(20)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
    }

    /**
     * Point emailed links at the frontend, which forwards them to the API.
     */
    private function configureEmailLinks(): void
    {
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => config('app.frontend_url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        VerifyEmail::createUrlUsing(function (User $user): string {
            $signedPath = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(config('auth.verification.expire', 60)),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
                absolute: false,
            );

            parse_str((string) parse_url($signedPath, PHP_URL_QUERY), $signature);

            return config('app.frontend_url').'/verify-email?'.http_build_query([
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
                ...$signature,
            ]);
        });
    }
}
