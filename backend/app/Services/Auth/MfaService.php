<?php

namespace App\Services\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Double authentification par TOTP (RFC 6238 : 6 chiffres, pas de 30 s, SHA-1,
 * compatible Google Authenticator, Microsoft Authenticator, Aegis…).
 *
 * - Le secret est chiffré en base (cast « encrypted » du modèle User).
 * - Un code n'est accepté qu'une fois : le dernier pas de temps utilisé est mémorisé,
 *   sous verrou de ligne, pour que deux requêtes simultanées ne passent pas toutes les deux.
 * - Les codes de récupération ne sont stockés que sous forme d'empreinte HMAC.
 */
class MfaService
{
    public const RECOVERY_CODES = 8;

    /** Tolérance de ±1 pas (30 s) pour le décalage d'horloge du téléphone. */
    private const WINDOW = 1;

    /** Alphabet sans caractères ambigus (0/O, 1/I/L). */
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly Google2FA $google2fa)
    {
        $this->google2fa->setWindow(self::WINDOW);
    }

    /**
     * Prépare l'activation : nouveau secret, pas encore actif tant qu'un code n'est pas confirmé.
     *
     * @return array{secret: string, otpauth_uri: string, qr_svg: string}
     */
    public function beginSetup(User $user): array
    {
        $secret = $this->google2fa->generateSecretKey(32);

        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled' => false,
            'mfa_confirmed_at' => null,
            'mfa_last_timestep' => null,
        ])->save();

        $uri = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);

        return [
            'secret' => $secret,
            'otpauth_uri' => $uri,
            'qr_svg' => 'data:image/svg+xml;base64,'.base64_encode($this->renderQr($uri)),
        ];
    }

    /**
     * Active la MFA si le code correspond au secret en cours d'enrôlement.
     *
     * @return list<string>|null codes de récupération en clair (affichés une seule fois), null si code invalide
     */
    public function confirmSetup(User $user, string $code): ?array
    {
        return DB::transaction(function () use ($user, $code) {
            $locked = $this->lock($user);

            if ($locked->mfa_enabled || ! $locked->mfa_secret || ! $this->acceptTotp($locked, $code)) {
                return null;
            }

            $locked->forceFill(['mfa_enabled' => true, 'mfa_confirmed_at' => now()])->save();

            return $this->replaceRecoveryCodes($locked);
        });
    }

    /** Vérifie un code TOTP d'un utilisateur ayant activé la MFA (usage unique). */
    public function verifyTotp(User $user, string $code): bool
    {
        if (! $user->mfa_enabled) {
            return false;
        }

        return DB::transaction(fn () => $this->acceptTotp($this->lock($user), $code));
    }

    /**
     * Consomme un code de récupération : une seule écriture atomique,
     * deux requêtes simultanées avec le même code ne peuvent pas réussir toutes les deux.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        if (! $user->mfa_enabled) {
            return false;
        }

        return DB::table('mfa_recovery_codes')
            ->where('user_id', $user->id)
            ->where('code_hash', $this->hashRecoveryCode($code))
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return DB::table('mfa_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count();
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        return DB::transaction(fn () => $this->replaceRecoveryCodes($user));
    }

    public function disable(User $user): void
    {
        DB::transaction(function () use ($user) {
            DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();

            $user->forceFill([
                'mfa_enabled' => false,
                'mfa_secret' => null,
                'mfa_confirmed_at' => null,
                'mfa_last_timestep' => null,
            ])->save();
        });
    }

    /** Code TOTP courant (tests et démonstration uniquement). */
    public function currentCode(string $secret): string
    {
        return $this->google2fa->getCurrentOtp($secret);
    }

    /**
     * Le code doit correspondre à un pas de temps postérieur au dernier accepté (anti-rejeu).
     * Appelée sous verrou de ligne.
     */
    private function acceptTotp(User $locked, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code) || ! $locked->mfa_secret) {
            return false;
        }

        // Toujours fournir un pas de référence (0 au premier usage) : google2fa renvoie alors
        // le pas exact du code reconnu, et non « true », ce qui ferme le rejeu dans la fenêtre ±30 s.
        $timestep = $this->google2fa->verifyKeyNewer($locked->mfa_secret, $code, $locked->mfa_last_timestep ?? 0);

        if (! is_int($timestep)) {
            return false;
        }

        $locked->forceFill(['mfa_last_timestep' => $timestep])->save();

        return true;
    }

    /** @return list<string> */
    private function replaceRecoveryCodes(User $user): array
    {
        DB::table('mfa_recovery_codes')->where('user_id', $user->id)->delete();

        $codes = [];
        $rows = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $code = $this->randomRecoveryCode();
            $codes[] = $code;
            $rows[] = ['user_id' => $user->id, 'code_hash' => $this->hashRecoveryCode($code), 'created_at' => now()];
        }

        DB::table('mfa_recovery_codes')->insert($rows);

        return $codes;
    }

    /** XXXX-XXXX-XXXX : 12 caractères parmi 31, soit environ 59 bits d'entropie (CSPRNG). */
    private function randomRecoveryCode(): string
    {
        $max = strlen(self::RECOVERY_ALPHABET) - 1;
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= self::RECOVERY_ALPHABET[random_int(0, $max)];
        }

        return implode('-', str_split($chars, 4));
    }

    private function hashRecoveryCode(string $code): string
    {
        $normalized = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    private function lock(User $user): User
    {
        /** @var User */
        return User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    private function renderQr(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }
}
