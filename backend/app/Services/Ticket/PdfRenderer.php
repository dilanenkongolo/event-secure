<?php

namespace App\Services\Ticket;

use App\Models\Ticket;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;

/**
 * PDF des billets (une page par billet). Rendu sans accès réseau ni PHP embarqué,
 * à partir de données échappées par Blade.
 */
class PdfRenderer
{
    public function __construct(
        private readonly TicketVault $vault,
        private readonly QrRenderer $qr,
    ) {}

    /**
     * @param  Collection<int, Ticket>  $tickets  billets avec event.venue, orderItem.ticketType et order chargés
     */
    public function render(Collection $tickets): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(resource_path('views'));

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('tickets.pdf', [
            'tickets' => $tickets->map(fn (Ticket $ticket) => [
                'ticket' => $ticket,
                'qr' => $this->qr->pngDataUri($this->vault->token($ticket)),
            ]),
        ])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** PDF d'un billet, mis en cache sur le disque privé. */
    public function forTicket(Ticket $ticket): string
    {
        $path = $this->vault->pdfPath($ticket);
        $disk = $this->vault->disk();

        if (! $disk->exists($path)) {
            $disk->put($path, $this->render(collect([$ticket])));
        }

        return (string) $disk->get($path);
    }
}
