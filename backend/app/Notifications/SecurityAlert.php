<?php

namespace App\Notifications;

use App\Notifications\Concerns\ReliableDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Alerte de sécurité du compte : nouvel appareil, mot de passe changé, MFA modifiée.
 * Le message permet de réagir (« ce n'était pas vous ? ») sans jamais contenir de secret.
 */
class SecurityAlert extends Notification implements ShouldQueue
{
    use Queueable, ReliableDelivery;

    public const NEW_DEVICE = 'new_device';

    public const PASSWORD_CHANGED = 'password_changed';

    public const MFA_ENABLED = 'mfa_enabled';

    public const MFA_DISABLED = 'mfa_disabled';

    public const RECOVERY_CODES_REGENERATED = 'recovery_codes_regenerated';

    private const TEXTS = [
        self::NEW_DEVICE => ['Nouvelle connexion à votre compte', 'Une connexion a eu lieu depuis un appareil ou un réseau inhabituel.'],
        self::PASSWORD_CHANGED => ['Mot de passe modifié', 'Le mot de passe de votre compte a été changé ; vos autres sessions ont été fermées.'],
        self::MFA_ENABLED => ['Double authentification activée', 'La double authentification protège désormais votre compte.'],
        self::MFA_DISABLED => ['Double authentification désactivée', 'La double authentification a été désactivée sur votre compte.'],
        self::RECOVERY_CODES_REGENERATED => ['Nouveaux codes de secours', 'De nouveaux codes de secours ont été générés ; les anciens ne fonctionnent plus.'],
    ];

    /**
     * @param  array{ip?: ?string, device?: ?string}  $context
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $context = [],
        public readonly ?string $occurredAt = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$title, $body] = self::TEXTS[$this->kind];

        return (new MailMessage)
            ->subject('Sécurité — '.$title)
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line($body)
            ->line('Date : '.$this->when().'.')
            ->lineIf(! empty($this->context['device']), 'Appareil : '.($this->context['device'] ?? '').'.')
            ->lineIf(! empty($this->context['ip']), 'Adresse réseau : '.($this->context['ip'] ?? '').'.')
            ->line('Si ce n’était pas vous, changez immédiatement votre mot de passe et vérifiez la double authentification.')
            ->action('Sécurité du compte', $this->frontendUrl('/compte/securite'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        [$title, $body] = self::TEXTS[$this->kind];
        $device = $this->context['device'] ?? null;

        return $this->inApp(
            'security_'.$this->kind,
            $title,
            $body.($device ? " ({$device})" : ''),
            '/compte/securite',
            in_array($this->kind, [self::NEW_DEVICE, self::MFA_DISABLED], true) ? 'warning' : 'info',
        );
    }

    private function when(): string
    {
        return Carbon::parse($this->occurredAt ?? 'now')->timezone('Africa/Kinshasa')->locale('fr')->isoFormat('D MMMM YYYY [à] HH[h]mm');
    }
}
