<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte organisateur : série de QR non reconnus présentés à une porte (tentative de fraude probable).
 */
class SuspiciousScanActivity extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Event $event,
        public readonly User $agent,
        public readonly int $count,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Alerte contrôle — '.$this->event->title)
            ->greeting('Bonjour,')
            ->line("{$this->count} billets non reconnus ont été présentés en quelques minutes à l’agent {$this->agent->name}.")
            ->line('Il peut s’agir de faux billets en circulation. Renforcez la vérification des pièces d’identité à cette porte.')
            ->line('Le détail des tentatives est disponible dans le journal des scans.');
    }
}
