<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\Ticket\PdfRenderer;
use App\Services\Ticket\QrRenderer;
use App\Services\Ticket\TicketVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class TicketController extends Controller
{
    private const RELATIONS = ['event.venue', 'orderItem.ticketType', 'order'];

    public function __construct(
        private readonly TicketVault $vault,
        private readonly QrRenderer $qr,
        private readonly PdfRenderer $pdf,
    ) {}

    /** Billets en circulation du client (les billets annulés restent visibles dans la commande). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $tickets = Ticket::query()
            ->whereHas('order', fn ($q) => $q->where('user_id', $request->user()->id))
            ->whereIn('status', [TicketStatus::Valid->value, TicketStatus::Used->value])
            ->with(self::RELATIONS)
            ->orderByDesc('id')
            ->cursorPaginate(50);

        return TicketResource::collection($tickets);
    }

    public function show(Ticket $ticket): TicketResource
    {
        Gate::authorize('view', $ticket);

        return TicketResource::make($ticket->load(self::RELATIONS));
    }

    /** QR Code (SVG) d'un billet valide. Jamais mis en cache par le navigateur ni un proxy. */
    public function qr(Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);
        abort_unless($ticket->status === TicketStatus::Valid, 410, 'Ce billet n’est plus valable.');

        return response($this->qr->svg($this->vault->token($ticket)), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** Lien de téléchargement du PDF, signé et valable quelques minutes. */
    public function download(Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($ticket->status === TicketStatus::Valid, 410, 'Ce billet n’est plus valable.');

        $ttl = (int) config('tickets.download_ttl_minutes');

        return response()->json(['data' => [
            // Chemin relatif : utilisable sur le domaine du frontend (même origine que l'API)
            'url' => URL::temporarySignedRoute('tickets.pdf', now()->addMinutes($ttl), ['ticket' => $ticket->uuid], absolute: false),
            'expires_in' => $ttl * 60,
        ]]);
    }

    /** PDF servi via l'URL signée (middleware signed:relative) ; la signature vaut autorisation. */
    public function pdf(Ticket $ticket): Response
    {
        abort_unless($ticket->status === TicketStatus::Valid, 410, 'Ce billet n’est plus valable.');

        return response($this->pdf->forTicket($ticket->load(self::RELATIONS)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="billet-'.$ticket->reference.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
