<?php

namespace App\Notifications;

use App\Models\Event;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Concerns\ReliableDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Rappel la veille de l'événement (J-1), aux détenteurs de billets valides.
 */
class EventReminder extends Notification implements ShouldQueue
{
    use Queueable, ReliableDelivery;

    public function __construct(
        public readonly Event $event,
        public readonly int $ticketCount,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', SmsChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $venue = $this->event->venue;

        return (new MailMessage)
            ->subject('C’est demain : '.$this->event->title)
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Rappel : « '.$this->event->title.' » a lieu '.$this->when().'.')
            ->lineIf($venue !== null, 'Lieu : '.$venue?->name.', '.$venue?->address.' '.$venue?->city)
            ->lineIf($this->event->doors_open_at !== null, 'Ouverture des portes : '.$this->event->doors_open_at?->timezone('Africa/Kinshasa')->format('H\hi').'.')
            ->line("Vous avez {$this->ticketCount} billet(s). Présentez le QR Code de chaque participant à l’entrée, avec une pièce d’identité.")
            ->action('Afficher mes billets', $this->frontendUrl('/billets'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->inApp(
            'event_reminder',
            'C’est demain : '.$this->event->title,
            "Rendez-vous {$this->when()}. Vous avez {$this->ticketCount} billet(s).",
            '/billets',
        );
    }

    public function toSms(object $notifiable): string
    {
        return 'EVENT SECURE : rappel, '.$this->event->title.' '.$this->when().'. Vos billets : '.$this->frontendUrl('/billets');
    }

    private function when(): string
    {
        return $this->event->starts_at->timezone('Africa/Kinshasa')->locale('fr')->isoFormat('dddd D MMMM [à] HH[h]mm');
    }
}
