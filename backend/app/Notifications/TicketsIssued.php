<?php

namespace App\Notifications;

use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Concerns\ReliableDelivery;
use App\Services\Ticket\PdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Paiement confirmé et billets émis : e-mail avec le PDF joint, notification in-app, SMS avec lien.
 * Ni le message ni le SMS ne contiennent de jeton : le client retrouve ses billets après connexion.
 */
class TicketsIssued extends Notification implements ShouldQueue
{
    use Queueable, ReliableDelivery;

    public function __construct(public readonly Order $order) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database', SmsChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tickets = Ticket::query()
            ->where('order_id', $this->order->id)
            ->where('status', TicketStatus::Valid)
            ->with(['event.venue', 'orderItem.ticketType', 'order'])
            ->orderBy('id')
            ->get();

        return (new MailMessage)
            ->subject('Vos billets — '.$this->eventTitle())
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Votre paiement est confirmé (commande '.$this->order->reference.').')
            ->line($tickets->count().' billet(s) nominatif(s) sont joints à cet e-mail et disponibles dans votre espace.')
            ->action('Voir mes billets', $this->frontendUrl('/billets'))
            ->line('Chaque QR Code n’est valable que pour une seule entrée : ne le partagez pas.')
            ->attachData(
                app(PdfRenderer::class)->render($tickets),
                'billets-'.$this->order->reference.'.pdf',
                ['mime' => 'application/pdf'],
            );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->inApp(
            'tickets_issued',
            'Vos billets sont prêts',
            'Paiement confirmé pour « '.$this->eventTitle().' » (commande '.$this->order->reference.').',
            '/billets',
            'success',
        );
    }

    public function toSms(object $notifiable): string
    {
        return 'EVENT SECURE : paiement confirme, vos billets pour '.$this->eventTitle()
            .' sont dans votre espace : '.$this->frontendUrl('/billets');
    }

    private function eventTitle(): string
    {
        return (string) Event::withTrashed()->whereKey($this->order->event_id)->value('title');
    }
}
