<?php

namespace App\Http\Controllers\Api\V1\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreEventRequest;
use App\Http\Requests\Organizer\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\Catalog\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    private const RELATIONS = ['venue', 'category', 'ticketTypes', 'plan', 'planCharge'];

    public function __construct(private readonly EventService $events) {}

    /** Les événements de l'organisateur connecté uniquement. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Event::class);

        $profile = $request->user()->organizerProfile;

        $events = Event::query()
            ->where('organizer_id', $profile?->id ?? 0)
            ->with(self::RELATIONS)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->cursorPaginate(20);

        return EventResource::collection(
            $events->through(fn (Event $event) => EventResource::make($event)->forOwner())
        );
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $event = $this->events->create($request->user()->organizerProfile, $request->validated());

        return EventResource::make($event->load(self::RELATIONS))->forOwner()
            ->response()
            ->setStatusCode(201);
    }

    public function show(Event $event): EventResource
    {
        Gate::authorize('view', $event);

        return EventResource::make($event->load(self::RELATIONS))->forOwner();
    }

    public function update(UpdateEventRequest $request, Event $event): EventResource
    {
        $event = $this->events->update($event, $request->validated());

        return EventResource::make($event->load(self::RELATIONS))->forOwner();
    }

    public function destroy(Event $event): Response
    {
        Gate::authorize('delete', $event);

        $this->events->delete($event);

        return response()->noContent();
    }

    public function publish(Event $event): EventResource
    {
        Gate::authorize('publish', $event);

        return EventResource::make($this->events->publish($event)->load(self::RELATIONS))->forOwner();
    }

    public function cancel(Event $event): EventResource
    {
        Gate::authorize('cancel', $event);

        return EventResource::make($this->events->cancel($event)->load(self::RELATIONS))->forOwner();
    }
}
