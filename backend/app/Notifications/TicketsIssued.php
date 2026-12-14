<?php

namespace App\Notifications;

use App\Enums\TicketStatus;
use App\Models\Order;
use App\Models\Ticket;
use App\Services\Ticket\PdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail « vos billets » avec le PDF en pièce jointe.
 * Le corps du message ne contient ni jeton ni lien d'accès direct : le client
 * retrouve ses billets dans son espace, après connexion.
 */
class TicketsIssued extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly Order $order) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tickets = Ticket::query()
            ->where('order_id', $this->order->id)
            ->where('status', TicketStatus::Valid)
            ->with(['event.venue', 'orderItem.ticketType', 'order'])
            ->orderBy('id')
            ->get();

        $event = $tickets->first()?->event;
        $url = rtrim((string) config('tickets.frontend_url'), '/').'/billets';

        return (new MailMessage)
            ->subject('Vos billets — '.($event->title ?? 'EVENT SECURE'))
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Votre paiement est confirmé (commande '.$this->order->reference.').')
            ->line($tickets->count().' billet(s) nominatif(s) sont joints à cet e-mail et disponibles dans votre espace.')
            ->action('Voir mes billets', $url)
            ->line('Chaque QR Code n’est valable que pour une seule entrée : ne le partagez pas.')
            ->attachData(
                app(PdfRenderer::class)->render($tickets),
                'billets-'.$this->order->reference.'.pdf',
                ['mime' => 'application/pdf'],
            );
    }
}
