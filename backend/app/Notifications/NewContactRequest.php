<?php

namespace App\Notifications;

use App\Models\ContactRequest;
use App\Notifications\Concerns\ReliableDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Alerte aux administrateurs : nouvelle demande de contrat sur mesure ou demande spéciale.
 * Le message de l'organisateur est du texte brut, échappé par le gabarit de l'e-mail.
 */
class NewContactRequest extends Notification implements ShouldQueue
{
    use Queueable, ReliableDelivery;

    public function __construct(
        public readonly ContactRequest $request,
        public readonly string $requesterName,
        public readonly string $requesterEmail,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->request;

        $mail = (new MailMessage)
            ->subject('Nouvelle demande : '.$r->topicLabel())
            ->greeting('Nouvelle demande d’un organisateur')
            ->line("De : {$this->requesterName} ({$this->requesterEmail})")
            ->line('Objet : '.$r->topicLabel());

        if ($r->company) {
            $mail->line("Structure : {$r->company}");
        }
        if ($r->phone) {
            $mail->line("Téléphone : {$r->phone}");
        }
        if ($r->expected_tickets) {
            $mail->line("Billets prévus : {$r->expected_tickets}");
        }

        return $mail->line('Message :')->line($r->message)->line('Répondez directement à l’organisateur par e-mail ou par téléphone.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->inApp(
            'contact_request',
            'Demande : '.$this->request->topicLabel(),
            $this->requesterName.' : '.Str::limit($this->request->message, 140),
            null,
            'info',
        );
    }
}
