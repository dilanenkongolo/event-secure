<?php

namespace App\Services\Access;

use App\Enums\EventStatus;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Models\ControllerAssignment;
use App\Models\Event;
use App\Models\OrganizerProfile;
use App\Models\Ticket;
use App\Models\TicketScan;
use App\Models\User;
use App\Notifications\SuspiciousScanActivity;
use App\Services\Ticket\TicketTokenSigner;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Contrôle d'accès en ligne (M8).
 *
 * Ordre des vérifications : affectation de l'agent, fenêtre de contrôle, signature
 * Ed25519 et kid, billet retrouvé par l'empreinte du nonce, bon événement, statut.
 * La validation est une seule écriture atomique :
 *   UPDATE tickets SET status = 'USED' WHERE id = ? AND status = 'VALID'
 * Une ligne modifiée = entrée acceptée ; zéro = déjà utilisé. Deux agents qui scannent
 * le même billet au même instant : une seule des deux écritures réussit.
 */
class ScanService
{
    public function __construct(private readonly TicketTokenSigner $signer) {}

    public function isAssigned(User $agent, Event $event): bool
    {
        return ControllerAssignment::query()
            ->where('event_id', $event->id)
            ->where('user_id', $agent->id)
            ->exists();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} ouverture et fermeture du contrôle */
    public function window(Event $event): array
    {
        return [
            $event->doors_open_at ?? $event->starts_at->subMinutes((int) config('access.opens_before_minutes')),
            $event->ends_at->addMinutes((int) config('access.closes_after_minutes')),
        ];
    }

    public function isOpen(Event $event): bool
    {
        [$opens, $closes] = $this->window($event);

        return $event->status === EventStatus::Published && now()->between($opens, $closes);
    }

    /**
     * @return array<string, mixed> verdict à afficher à l'agent
     */
    public function scan(User $agent, Event $event, string $gate, string $token, ?string $ip, ?string $userAgent): array
    {
        $context = ['agent' => $agent, 'event' => $event, 'gate' => $gate, 'ip' => $ip, 'ua' => $userAgent];

        if (! $this->isAssigned($agent, $event)) {
            $this->log($context, ScanResult::NotAssigned);

            return $this->verdict(ScanResult::NotAssigned, 'Vous n’êtes pas affecté au contrôle de cet événement.');
        }

        if (! $this->isOpen($event)) {
            throw new ConflictHttpException('Le contrôle de cet événement n’est pas ouvert (ouverture des portes → fin de l’événement).');
        }

        $claims = $this->signer->verify(trim($token));
        $ticket = $claims === null ? null : Ticket::query()->where('token_hash', $claims['nonce_hash'])->first();

        // Signature valide mais billet introuvable ou incohérent : traité comme un faux
        if ($ticket === null || $ticket->uuid !== $claims['tid']) {
            $this->log($context, ScanResult::Invalid);
            $this->detectAnomaly($agent, $event);

            return $this->verdict(ScanResult::Invalid, 'Billet non reconnu.');
        }

        if ($ticket->event_id !== $event->id) {
            $this->log($context, ScanResult::WrongEvent, $ticket);
            $other = Event::withTrashed()->find($ticket->event_id);

            return $this->verdict(ScanResult::WrongEvent, 'Ce billet est pour un autre événement.', [
                'event' => ['title' => $other?->title, 'starts_at' => $other?->starts_at->toIso8601String()],
            ]);
        }

        if ($ticket->status === TicketStatus::Cancelled) {
            $this->log($context, ScanResult::Cancelled, $ticket);

            return $this->verdict(ScanResult::Cancelled, 'Billet annulé ou remboursé.', ['ticket' => $this->ticketInfo($ticket)]);
        }

        $accepted = DB::transaction(function () use ($ticket, $context) {
            $updated = Ticket::query()
                ->whereKey($ticket->id)
                ->where('status', TicketStatus::Valid->value)
                ->update(['status' => TicketStatus::Used->value, 'used_at' => now(), 'updated_at' => now()]);

            if ($updated !== 1) {
                return false;
            }

            try {
                // Point de sauvegarde : un échec de l'index unique n'annule que cette insertion
                DB::transaction(fn () => $this->log($context, ScanResult::Accepted, $ticket));
            } catch (UniqueConstraintViolationException) {
                // Impossible si la base est cohérente : l'index unique partiel refuse un second ACCEPTED
                throw new ConflictHttpException('Billet déjà accepté.');
            }

            return true;
        });

        if ($accepted) {
            return $this->verdict(ScanResult::Accepted, 'Entrée autorisée. Comparez le nom à la pièce d’identité.', [
                'ticket' => $this->ticketInfo($ticket),
            ]);
        }

        $this->log($context, ScanResult::AlreadyUsed, $ticket);
        $first = TicketScan::query()
            ->where('ticket_id', $ticket->id)
            ->where('result', ScanResult::Accepted->value)
            ->with('controller:id,name')
            ->first();

        return $this->verdict(ScanResult::AlreadyUsed, 'Billet déjà utilisé.', [
            'ticket' => $this->ticketInfo($ticket),
            'first_scan' => $first ? [
                'scanned_at' => $first->scanned_at->toIso8601String(),
                'gate' => $first->gate,
                'controller' => $first->controller?->name,
            ] : null,
        ]);
    }

    /**
     * @param  array{agent: User, event: Event, gate: string, ip: ?string, ua: ?string}  $context
     */
    private function log(array $context, ScanResult $result, ?Ticket $ticket = null): TicketScan
    {
        $scan = new TicketScan;
        $scan->forceFill([
            'uuid' => (string) Str::uuid7(),
            'ticket_id' => $ticket?->id,
            'event_id' => $context['event']->id,
            'controller_id' => $context['agent']->id,
            'gate' => $context['gate'],
            'result' => $result,
            'ip' => $context['ip'],
            'user_agent' => $context['ua'] !== null ? Str::limit($context['ua'], 250, '') : null,
            'scanned_at' => now(),
        ])->save();

        return $scan;
    }

    /**
     * Série de faux billets présentés à un même agent : alerte l'organisateur
     * (au plus une fois par quart d'heure et par agent).
     */
    private function detectAnomaly(User $agent, Event $event): void
    {
        $threshold = (int) config('access.invalid_alert_threshold');
        $count = TicketScan::query()
            ->where('event_id', $event->id)
            ->where('controller_id', $agent->id)
            ->where('result', ScanResult::Invalid->value)
            ->where('scanned_at', '>=', now()->subMinutes((int) config('access.invalid_alert_window_minutes')))
            ->count();

        if ($count < $threshold || ! Cache::add("scan-alert:{$event->id}:{$agent->id}", true, now()->addMinutes(15))) {
            return;
        }

        Log::warning('Série de billets non reconnus au contrôle', [
            'event' => $event->uuid, 'agent' => $agent->uuid, 'count' => $count,
        ]);

        $organizer = OrganizerProfile::query()->with('user')->find($event->organizer_id)?->user;
        $organizer?->notify(new SuspiciousScanActivity($event, $agent, $count));
    }

    /** @return array<string, string|null> */
    private function ticketInfo(Ticket $ticket): array
    {
        $ticket->loadMissing('orderItem.ticketType');

        return [
            'reference' => $ticket->reference,
            'attendee_name' => $ticket->attendee_name,
            'category' => $ticket->orderItem->ticketType->name,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function verdict(ScanResult $result, string $message, array $extra = []): array
    {
        return ['result' => $result->value, 'message' => $message, ...$extra];
    }
}
