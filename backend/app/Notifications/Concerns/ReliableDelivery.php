<?php

namespace App\Notifications\Concerns;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envoi fiable (M9) : en file d'attente, reprise automatique avec délai croissant,
 * échec définitif journalisé. Une notification ne bloque jamais une requête.
 */
trait ReliableDelivery
{
    public int $tries = 5;

    /** @return list<int> secondes avant chaque nouvelle tentative */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function failed(Throwable $exception): void
    {
        Log::error('notification.failed', [
            'notification' => static::class,
            'id' => $this->id ?? null,
            'error' => $exception->getMessage(),
        ]);
    }

    /**
     * Charge utile commune du canal in-app. Jamais de mot de passe, de code ni de jeton QR.
     *
     * @return array{kind: string, title: string, body: string, url: ?string, level: string}
     */
    protected function inApp(string $kind, string $title, string $body, ?string $url = null, string $level = 'info'): array
    {
        return compact('kind', 'title', 'body', 'url', 'level');
    }

    protected function frontendUrl(string $path = ''): string
    {
        return rtrim((string) config('tickets.frontend_url'), '/').$path;
    }
}
