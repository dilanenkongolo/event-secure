<?php

namespace App\Services\Sms;

/**
 * Fournisseur SMS. En développement, LogSmsSender écrit dans le journal ;
 * un fournisseur réel (agrégateur local RDC) implémentera cette interface.
 */
interface SmsSender
{
    public function send(string $phone, string $message): void;
}
