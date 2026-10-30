<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Authenticator-app (TOTP) two-factor authentication. A secret becomes
 * active only once a code from it is confirmed, so a half-finished setup
 * never locks anyone out.
 */
class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    /** Accept codes one 30-second step either side, for clock drift. */
    private const WINDOW = 1;

    public function __construct(private Google2FA $google2fa) {}

    /**
     * Start (or restart) setting up two-factor authentication with a new secret.
     */
    public function begin(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => $this->google2fa->generateSecretKey(),
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * What the authenticator app needs: the secret, as text and as a QR code.
     *
     * @return array{secret: string, otpauth_url: string, qr_svg: string}
     */
    public function setupDetails(User $user): array
    {
        $url = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $user->two_factor_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($url);

        return [
            'secret' => $user->two_factor_secret,
            'otpauth_url' => $url,
            'qr_svg' => (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $svg),
        ];
    }

    /**
     * Turn two-factor authentication on once the user proves their app works.
     * Returns the recovery codes, which are shown only this once.
     *
     * @return list<string>|null Null when the code is wrong.
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->hasTwoFactorEnabled() || ! $this->verifyTotp($user, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /**
     * Check a code at sign-in or before a sensitive change: a current app code
     * (each usable once), or one of the recovery codes (which is then used up).
     */
    public function verify(User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }

        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $verified = $this->verifyTotp($locked, $code) || $this->useRecoveryCode($locked, $code);
            $user->setRawAttributes($locked->getAttributes(), sync: true);

            return $verified;
        });
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * Replace the recovery codes. Only their hashes are stored.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = array_map(fn (): string => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, self::RECOVERY_CODE_COUNT));

        $user->forceFill([
            'two_factor_recovery_codes' => array_map($this->hashRecoveryCode(...), $codes),
        ])->save();

        return $codes;
    }

    private function verifyTotp(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $step = $this->google2fa->verifyKeyNewer($user->two_factor_secret, $code, $user->two_factor_last_step, self::WINDOW);

        if ($step === false) {
            return false;
        }

        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hashRecoveryCode($code);
        $remaining = $user->two_factor_recovery_codes ?? [];

        foreach ($remaining as $index => $stored) {
            if (hash_equals($stored, $hash)) {
                unset($remaining[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($remaining)])->save();

                return true;
            }
        }

        return false;
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::lower(trim($code)));
    }
}
