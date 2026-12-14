<?php

namespace App\Http\Controllers\Api\V1\Organizer;

use App\Enums\Role;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\ControllerAssignment;
use App\Models\Event;
use App\Models\Ticket;
use App\Models\TicketScan;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Affectation des agents de contrôle aux événements de l'organisateur, et suivi des entrées.
 */
class ControllerAssignmentController extends Controller
{
    public function index(Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        $tickets = Ticket::query()->where('event_id', $event->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $scans = TicketScan::query()->where('event_id', $event->id)
            ->selectRaw('result, count(*) as total')->groupBy('result')->pluck('total', 'result');

        return response()->json([
            'data' => $this->assignments($event),
            'meta' => [
                'tickets' => [
                    'valid' => (int) ($tickets[TicketStatus::Valid->value] ?? 0),
                    'used' => (int) ($tickets[TicketStatus::Used->value] ?? 0),
                    'cancelled' => (int) ($tickets[TicketStatus::Cancelled->value] ?? 0),
                ],
                'scans' => collect(ScanResult::cases())
                    ->mapWithKeys(fn (ScanResult $r) => [$r->value => (int) ($scans[$r->value] ?? 0)]),
            ],
        ]);
    }

    public function store(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'gate' => ['nullable', 'string', 'max:50'],
        ]);

        $agent = User::query()->where('email', strtolower(trim($data['email'])))->first();

        if ($agent === null || ! $agent->hasRole(Role::Controller->value) || $agent->status !== UserStatus::Active) {
            throw ValidationException::withMessages([
                'email' => 'Aucun agent de contrôle actif avec cette adresse. Le compte doit avoir le rôle « agent de contrôle ».',
            ]);
        }

        $assignment = ControllerAssignment::query()->where('event_id', $event->id)->where('user_id', $agent->id)->first()
            ?? (new ControllerAssignment)->forceFill(['event_id' => $event->id, 'user_id' => $agent->id]);
        $assignment->forceFill([
            'gate' => isset($data['gate']) ? trim($data['gate']) : $assignment->gate,
            'assigned_by' => $assignment->assigned_by ?? $request->user()->id,
        ])->save();

        Log::info('Agent affecté au contrôle', ['event' => $event->uuid, 'agent' => $agent->uuid, 'by' => $request->user()->uuid]);

        return response()->json(['data' => $this->assignments($event)], 201);
    }

    public function destroy(Request $request, Event $event, User $agent): Response
    {
        Gate::authorize('view', $event);

        ControllerAssignment::query()->where('event_id', $event->id)->where('user_id', $agent->id)->delete();

        Log::info('Agent retiré du contrôle', ['event' => $event->uuid, 'agent' => $agent->uuid, 'by' => $request->user()->uuid]);

        return response()->noContent();
    }

    /** @return list<array<string, mixed>> */
    private function assignments(Event $event): array
    {
        return ControllerAssignment::query()
            ->where('event_id', $event->id)
            ->with('user:id,uuid,name,email')
            ->orderBy('id')
            ->get()
            ->map(fn (ControllerAssignment $a) => [
                'agent' => ['uuid' => $a->user->uuid, 'name' => $a->user->name, 'email' => $a->user->email],
                'gate' => $a->gate,
                'entries' => TicketScan::query()
                    ->where('event_id', $event->id)
                    ->where('controller_id', $a->user_id)
                    ->where('result', ScanResult::Accepted->value)
                    ->count(),
            ])
            ->all();
    }
}
