<?php

namespace App\Services\Ticket;

/**
 * Jeton du QR Code : EVS1.<payload base64url>.<signature base64url>
 * payload = {"v":1,"kid":…,"tid":uuid billet,"eid":uuid événement,"n":nonce 256 bits,"iat":…}
 *
 * Signature Ed25519 (libsodium). Aucune donnée personnelle dans le jeton.
 * Sans la clé privée, impossible de fabriquer un jeton valide ; le nonce rend
 * chaque jeton imprévisible et seule son empreinte SHA-256 est conservée en base.
 */
class TicketTokenSigner
{
    public const PREFIX = 'EVS1';

    public function __construct(private readonly SigningKeyStore $keys) {}

    /**
     * @return array{token: string, nonce_hash: string, kid: string}
     */
    public function issue(string $ticketUuid, string $eventUuid): array
    {
        [$key, $secret] = $this->keys->active();
        $nonce = random_bytes(32);

        $payload = self::b64(json_encode([
            'v' => 1,
            'kid' => $key->kid,
            'tid' => $ticketUuid,
            'eid' => $eventUuid,
            'n' => self::b64($nonce),
            'iat' => now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        $signed = self::PREFIX.'.'.$payload;
        $signature = sodium_crypto_sign_detached($signed, $secret);
        sodium_memzero($secret);

        return [
            'token' => $signed.'.'.self::b64($signature),
            'nonce_hash' => hash('sha256', $nonce),
            'kid' => $key->kid,
        ];
    }

    /**
     * Vérifie un jeton scanné. Renvoie son contenu, ou null s'il est mal formé,
     * signé par une clé inconnue ou révoquée, ou altéré.
     *
     * @return array{kid: string, tid: string, eid: string, nonce_hash: string, iat: int}|null
     */
    public function verify(string $token): ?array
    {
        if (strlen($token) > 1024) {
            return null;
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            return null;
        }

        $json = self::unb64($parts[1]);
        $signature = self::unb64($parts[2]);
        if ($json === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }

        $data = json_decode($json, true);
        if (! is_array($data) || ($data['v'] ?? null) !== 1 || ! is_string($data['kid'] ?? null)
            || ! is_string($data['tid'] ?? null) || ! is_string($data['eid'] ?? null)
            || ! is_string($data['n'] ?? null) || ! is_int($data['iat'] ?? null)) {
            return null;
        }

        $publicKey = $this->keys->publicKey($data['kid']);
        if ($publicKey === null || ! sodium_crypto_sign_verify_detached($signature, $parts[0].'.'.$parts[1], $publicKey)) {
            return null;
        }

        $nonce = self::unb64($data['n']);
        if ($nonce === null || strlen($nonce) !== 32) {
            return null;
        }

        return [
            'kid' => $data['kid'],
            'tid' => $data['tid'],
            'eid' => $data['eid'],
            'nonce_hash' => hash('sha256', $nonce),
            'iat' => $data['iat'],
        ];
    }

    private static function b64(string $raw): string
    {
        return sodium_bin2base64($raw, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    private static function unb64(string $encoded): ?string
    {
        try {
            return sodium_base642bin($encoded, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }
    }
}
