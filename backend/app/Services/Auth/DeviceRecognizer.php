<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\SecurityAlert;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reconnaît les appareils d'un utilisateur. Une connexion depuis un appareil inconnu
 * (navigateur + réseau /24) déclenche une alerte, sauf pour le tout premier appareil du compte.
 */
class DeviceRecognizer
{
    public function remember(User $user, Request $request): void
    {
        $fingerprint = hash_hmac('sha256', $this->network($request->ip()).'|'.$this->device($request->userAgent()), (string) config('app.key'));

        $updated = DB::table('known_devices')
            ->where('user_id', $user->id)
            ->where('fingerprint', $fingerprint)
            ->update(['last_seen_at' => now(), 'ip' => $request->ip()]);

        if ($updated > 0) {
            return;
        }

        $isFirst = ! DB::table('known_devices')->where('user_id', $user->id)->exists();

        try {
            DB::table('known_devices')->insert([
                'user_id' => $user->id,
                'fingerprint' => $fingerprint,
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return; // connexion simultanée depuis le même appareil
        }

        if (! $isFirst) {
            $user->notify(new SecurityAlert(SecurityAlert::NEW_DEVICE, [
                'ip' => $this->maskIp($request->ip()),
                'device' => $this->device($request->userAgent()),
            ], now()->toIso8601String()));
        }
    }

    /** Libellé lisible et grossier de l'appareil (navigateur, système). */
    public function device(?string $userAgent): string
    {
        $ua = (string) $userAgent;

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navigateur inconnu',
        };

        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'système inconnu',
        };

        return "{$browser} sur {$os}";
    }

    /** Réseau approximatif : /24 en IPv4, /48 en IPv6 (une IP mobile change souvent dans le même réseau). */
    private function network(?string $ip): string
    {
        if ($ip === null) {
            return '';
        }
        if (str_contains($ip, ':')) {
            return implode(':', array_slice(explode(':', $ip), 0, 3));
        }

        return implode('.', array_slice(explode('.', $ip), 0, 3));
    }

    private function maskIp(?string $ip): ?string
    {
        return $ip === null ? null : $this->network($ip).(str_contains($ip, ':') ? ':…' : '.x');
    }
}
