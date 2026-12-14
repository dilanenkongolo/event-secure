<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\Ticket\TicketIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Correction du nom d'un participant : réservée aux administrateurs, tracée,
 * et toujours par réémission d'un nouveau billet (l'ancien QR est annulé).
 */
class TicketController extends Controller
{
    public function __construct(private readonly TicketIssuer $issuer) {}

    public function reissue(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'attendee_name' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\pL\pM\s\'’.-]+$/u'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $new = $this->issuer->reissue(
            $ticket,
            preg_replace('/\s+/u', ' ', trim($data['attendee_name'])),
            $data['reason'],
            $request->user(),
        );

        return TicketResource::make($new->load(['event.venue', 'orderItem.ticketType', 'order']))
            ->response()
            ->setStatusCode(201);
    }
}
