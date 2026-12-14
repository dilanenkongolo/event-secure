<?php

namespace App\Services\Ticket;

use App\Enums\SigningKeyStatus;
use App\Models\SigningKey;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Clés de signature des billets. Clé publique en base (vérification),
 * clé privée dans un fichier hors base et hors dépôt (signature), identifiées par leur kid.
 */
class SigningKeyStore
{
    /**
     * Clé active et sa clé privée. Hors production, en crée une si aucune n'existe.
     *
     * @return array{0: SigningKey, 1: string} la clé et sa clé privée brute (64 octets)
     */
    public function active(): array
    {
        $key = SigningKey::query()->where('status', SigningKeyStatus::Active)->first();

        if ($key === null) {
            if (! config('tickets.auto_generate_key')) {
                throw new RuntimeException('Aucune clé de signature active : lancer « php artisan tickets:generate-key ».');
            }
            $key = $this->generate();
        }

        return [$key, $this->secretKey($key->kid)];
    }

    /** Clé publique brute d'un kid vérifiable (actif ou retiré), null si inconnu ou révoqué. */
    public function publicKey(string $kid): ?string
    {
        $key = SigningKey::query()
            ->where('kid', $kid)
            ->whereIn('status', [SigningKeyStatus::Active, SigningKeyStatus::Retired])
            ->first();

        $raw = $key ? base64_decode($key->public_key, true) : false;

        return is_string($raw) && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ? $raw : null;
    }

    /**
     * Crée une nouvelle paire Ed25519 et la rend active ; l'ancienne clé active est retirée
     * (ses billets restent valides).
     */
    public function generate(): SigningKey
    {
        $pair = sodium_crypto_sign_keypair();
        $kid = now()->format('Y-m').'-'.bin2hex(random_bytes(3));

        $this->writeSecretKey($kid, sodium_crypto_sign_secretkey($pair));

        try {
            return DB::transaction(function () use ($kid, $pair) {
                SigningKey::query()
                    ->where('status', SigningKeyStatus::Active)
                    ->lockForUpdate()
                    ->get()
                    ->each(fn (SigningKey $old) => $old->forceFill([
                        'status' => SigningKeyStatus::Retired,
                        'retired_at' => now(),
                    ])->save());

                $key = new SigningKey;
                $key->forceFill([
                    'kid' => $kid,
                    'algorithm' => 'Ed25519',
                    'public_key' => base64_encode(sodium_crypto_sign_publickey($pair)),
                    'status' => SigningKeyStatus::Active,
                    'activated_at' => now(),
                ])->save();

                return $key;
            });
        } finally {
            sodium_memzero($pair);
        }
    }

    /** Révocation (clé compromise) : tous les billets signés par cette clé seront refusés au contrôle. */
    public function revoke(string $kid): void
    {
        SigningKey::query()->where('kid', $kid)->firstOrFail()->forceFill([
            'status' => SigningKeyStatus::Revoked,
            'retired_at' => now(),
        ])->save();
    }

    private function path(string $kid): string
    {
        if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9a-f]{6}$/', $kid)) {
            throw new RuntimeException('Identifiant de clé invalide.');
        }

        return rtrim((string) config('tickets.keys_path'), '/\\').DIRECTORY_SEPARATOR.$kid.'.key';
    }

    private function secretKey(string $kid): string
    {
        $content = @file_get_contents($this->path($kid));
        $raw = $content === false ? false : base64_decode(trim($content), true);

        if (! is_string($raw) || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException("Clé privée introuvable ou illisible pour le kid {$kid}.");
        }

        return $raw;
    }

    private function writeSecretKey(string $kid, string $secret): void
    {
        $dir = dirname($this->path($kid));
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Impossible de créer le répertoire des clés.');
        }

        $path = $this->path($kid);
        if (file_put_contents($path, base64_encode($secret), LOCK_EX) === false) {
            throw new RuntimeException('Impossible d’écrire la clé privée.');
        }
        @chmod($path, 0600);
    }
}
