<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/**
 * « Envoi » de SMS dans le journal applicatif (développement). Le numéro est masqué.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        Log::info('sms.sent', [
            'to' => substr($phone, 0, 4).'•••••'.substr($phone, -2),
            'message' => $message,
        ]);
    }
}
