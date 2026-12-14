<?php

namespace App\Services\Ticket;

use App\Models\Ticket;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Coffre des jetons émis, sur disque privé et chiffrés (clé applicative).
 * Une fuite de la base seule ne permet pas de recréer les QR ; le coffre permet
 * de réafficher et de retélécharger un billet sans le réémettre.
 */
class TicketVault
{
    public function put(Ticket $ticket, string $token): void
    {
        $this->disk()->put($this->path($ticket), Crypt::encryptString($token));
    }

    public function token(Ticket $ticket): string
    {
        $content = $this->disk()->get($this->path($ticket));
        if ($content === null) {
            throw new RuntimeException("Jeton du billet {$ticket->uuid} introuvable.");
        }

        return Crypt::decryptString($content);
    }

    public function forget(Ticket $ticket): void
    {
        $this->disk()->delete([$this->path($ticket), $this->pdfPath($ticket)]);
    }

    public function pdfPath(Ticket $ticket): string
    {
        return 'tickets/'.$ticket->uuid.'.pdf';
    }

    /** @return Filesystem */
    public function disk()
    {
        return Storage::disk((string) config('tickets.disk'));
    }

    private function path(Ticket $ticket): string
    {
        return 'tickets/'.$ticket->uuid.'.token';
    }
}
