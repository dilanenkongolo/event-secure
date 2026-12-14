<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Notifications\Notification;

/**
 * Canal SMS. Le texte vient de la méthode toSms() de la notification ;
 * aucun envoi si l'utilisateur n'a pas de numéro.
 */
class SmsChannel
{
    public function __construct(private readonly SmsSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable instanceof User ? $notifiable->phone : null;

        if (! is_string($phone) || $phone === '' || ! method_exists($notification, 'toSms')) {
            return;
        }

        $this->sender->send($phone, mb_substr((string) $notification->toSms($notifiable), 0, 320));
    }
}
