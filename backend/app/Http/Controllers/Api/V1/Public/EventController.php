<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Http\Resources\TicketTypeResource;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Catalogue public : événements publiés, et événements terminés (consultables, billetterie fermée).
 * Un brouillon, un événement annulé ou supprimé répond 404.
 */
class EventController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            // a_venir (défaut) : en cours ou à venir ; passes : terminés, du plus récent au plus ancien
            'periode' => ['sometimes', 'nullable', 'in:a_venir,passes'],
            // Événements mis à la une (formules Premium et Abonnement)
            'a_la_une' => ['sometimes', 'boolean'],
        ]);

        $past = ($filters['periode'] ?? null) === 'passes';

        $events = Event::query()
            ->when(
                $past,
                fn (Builder $q) => $q->whereIn('status', [EventStatus::Published, EventStatus::Ended])->where('ends_at', '<=', now()),
                fn (Builder $q) => $q->publiclyVisible()->where('ends_at', '>', now()),
            )
            ->with(['venue', 'category', 'organizer', 'ticketTypes'])
            ->when((bool) ($filters['a_la_une'] ?? false), fn (Builder $q) => $q->featured())
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->where(
                'title', 'ilike', '%'.addcslashes($term, '%_\\').'%'
            ))
            ->when($filters['city'] ?? null, fn (Builder $q, string $city) => $q->whereHas(
                'venue', fn (Builder $v) => $v->where('city', 'ilike', addcslashes($city, '%_\\'))
            ))
            ->when($filters['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas(
                'category', fn (Builder $c) => $c->where('slug', $slug)
            ))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('starts_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('starts_at', '<=', $to))
            ->orderBy('starts_at', $past ? 'desc' : 'asc')
            ->orderBy('id', $past ? 'desc' : 'asc')
            ->cursorPaginate($filters['per_page'] ?? 12)
            ->withQueryString();

        return EventResource::collection($events);
    }

    public function show(Event $event): EventResource
    {
        $this->ensureVisible($event);

        return EventResource::make($event->load(['venue', 'category', 'organizer', 'ticketTypes']));
    }

    public function ticketTypes(Event $event): AnonymousResourceCollection
    {
        $this->ensureVisible($event);

        return TicketTypeResource::collection($event->ticketTypes()->orderBy('price')->get());
    }

    /** Publié ou terminé : un événement passé reste consultable (billetterie fermée). */
    private function ensureVisible(Event $event): void
    {
        abort_unless(in_array($event->status, [EventStatus::Published, EventStatus::Ended], true), 404);
    }
}
