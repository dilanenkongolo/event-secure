<?php

namespace App\Http\Controllers\Api\V1\Controller;

use App\Enums\EventStatus;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\ControllerAssignment;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketScan;
use App\Services\Access\ScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Espace agent de contrôle (rôle controller + MFA, voir routes/api.php).
 */
class AccessController extends Controller
{
    public function __construct(private readonly ScanService $scans) {}

    /** Événements auxquels l'agent est affecté, avec fenêtre de contrôle et compteurs d'entrées. */
    public function events(Request $request): JsonResponse
    {
        $assignments = ControllerAssignment::query()
            ->where('user_id', $request->user()->id)
            ->whereHas('event', fn ($q) => $q
                ->where('status', EventStatus::Published)
                ->where('ends_at', '>=', now()->subDay()))
            ->with('event.venue')
            ->get()
            ->sortBy(fn (ControllerAssignment $a) => $a->event->starts_at)
            ->values();

        return response()->json(['data' => $assignments->map(function (ControllerAssignment $assignment) {
            $event = $assignment->event;
            [$opens, $closes] = $this->scans->window($event);
            $counts = Ticket::query()->where('event_id', $event->id)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

            return [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at->toIso8601String(),
                'venue' => $event->venue ? ['name' => $event->venue->name, 'city' => $event->venue->city] : null,
                'gate' => $assignment->gate,
                'scan_opens_at' => $opens->toIso8601String(),
                'scan_closes_at' => $closes->toIso8601String(),
                'scan_open' => $this->scans->isOpen($event),
                'entries' => (int) ($counts[TicketStatus::Used->value] ?? 0),
                'expected' => (int) ($counts[TicketStatus::Used->value] ?? 0) + (int) ($counts[TicketStatus::Valid->value] ?? 0),
            ];
        })]);
    }

    public function scan(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:1024'],
            'gate' => ['nullable', 'string', 'max:50'],
        ]);

        $gate = $data['gate'] ?? ControllerAssignment::query()
            ->where('event_id', $event->id)
            ->where('user_id', $request->user()->id)
            ->value('gate');

        $verdict = $this->scans->scan(
            $request->user(),
            $event,
            trim((string) ($gate ?: 'Principale')),
            $data['token'],
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => $verdict], $verdict['result'] === ScanResult::NotAssigned->value ? 403 : 200);
    }

    /** Derniers scans de l'agent (tous verdicts), pour l'historique de l'écran de contrôle. */
    public function history(Request $request): JsonResponse
    {
        $data = $request->validate(['event' => ['nullable', 'uuid']]);

        $scans = TicketScan::query()
            ->where('controller_id', $request->user()->id)
            ->when($data['event'] ?? null, fn ($q, $uuid) => $q->whereHas('event', fn ($e) => $e->where('uuid', $uuid)))
            ->with(['ticket:id,reference,attendee_name', 'event:id,uuid,title'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $scans->map(fn (TicketScan $scan) => [
            'uuid' => $scan->uuid,
            'result' => $scan->result->value,
            'gate' => $scan->gate,
            'scanned_at' => $scan->scanned_at->toIso8601String(),
            'event' => $scan->event?->title,
            'ticket' => $scan->ticket ? [
                'reference' => $scan->ticket->reference,
                'attendee_name' => $scan->ticket->attendee_name,
            ] : null,
        ])]);
    }
}
