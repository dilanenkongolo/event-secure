<?php

namespace App\Http\Controllers\Api\V1\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreTicketTypeRequest;
use App\Http\Requests\Organizer\UpdateTicketTypeRequest;
use App\Http\Resources\TicketTypeResource;
use App\Models\Event;
use App\Models\TicketType;
use App\Services\Catalog\TicketTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Les routes utilisent scopeBindings() : un type de billet n'est trouvé
 * que s'il appartient à l'événement de l'URL (pas d'IDOR par mélange d'identifiants).
 */
class TicketTypeController extends Controller
{
    public function __construct(private readonly TicketTypeService $ticketTypes) {}

    public function index(Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        return TicketTypeResource::collection(
            $event->ticketTypes()->orderBy('price')->get()
                ->map(fn (TicketType $type) => TicketTypeResource::make($type)->withStock())
        );
    }

    public function store(StoreTicketTypeRequest $request, Event $event): JsonResponse
    {
        $ticketType = $this->ticketTypes->create($event, $request->validated());

        return TicketTypeResource::make($ticketType->refresh())->withStock()
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateTicketTypeRequest $request, Event $event, TicketType $ticketType): TicketTypeResource
    {
        return TicketTypeResource::make($this->ticketTypes->update($ticketType, $request->validated()))->withStock();
    }

    public function destroy(Event $event, TicketType $ticketType): Response
    {
        Gate::authorize('manageTicketTypes', $event);

        $this->ticketTypes->delete($ticketType);

        return response()->noContent();
    }
}
