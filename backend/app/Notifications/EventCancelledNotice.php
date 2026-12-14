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
 * Annulation d'un événement par l'organisateur, envoyée aux acheteurs.
 */
class EventCancelledNotice extends Notification implements ShouldQueue
{
    use Queueable, ReliableDelivery;

    public function __construct(public readonly Event $event) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', SmsChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Événement annulé : '.$this->event->title)
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('L’organisateur a annulé « '.$this->event->title.' », prévu '.$this->when().'.')
            ->line('Vos billets ne sont plus valables. Le remboursement de votre commande sera traité par nos équipes ; vous serez prévenu dès qu’il sera effectué.')
            ->action('Voir mes commandes', $this->frontendUrl('/commandes'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->inApp(
            'event_cancelled',
            'Événement annulé : '.$this->event->title,
            'Vos billets ne sont plus valables ; le remboursement sera traité par nos équipes.',
            '/commandes',
            'danger',
        );
    }

    public function toSms(object $notifiable): string
    {
        return 'EVENT SECURE : '.$this->event->title.' ('.$this->when().') est annule. Remboursement en cours de traitement.';
    }

    private function when(): string
    {
        return $this->event->starts_at->timezone('Africa/Kinshasa')->locale('fr')->isoFormat('D MMMM YYYY');
    }
}
