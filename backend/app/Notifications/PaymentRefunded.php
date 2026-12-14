<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\Payment;
use App\Notifications\Concerns\ReliableDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Remboursement effectué : les billets de la commande sont annulés.
 */
class PaymentRefunded extends Notification implements ShouldQueue
{
    use Queueable, ReliableDelivery;

    public function __construct(
        public readonly Order $order,
        public readonly Payment $payment,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Remboursement de la commande '.$this->order->reference)
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Nous avons remboursé '.$this->amount().' pour la commande '.$this->order->reference.'.')
            ->line('Selon votre opérateur, le montant apparaît sous quelques jours. Les billets de cette commande sont annulés.')
            ->action('Voir la commande', $this->frontendUrl('/commandes/'.$this->order->uuid));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->inApp(
            'payment_refunded',
            'Commande '.$this->order->reference.' remboursée',
            $this->amount().' remboursés ; les billets de cette commande sont annulés.',
            '/commandes/'.$this->order->uuid,
        );
    }

    private function amount(): string
    {
        return number_format($this->payment->amount / 100, 2, ',', ' ').' '.$this->payment->currency->value;
    }
}
