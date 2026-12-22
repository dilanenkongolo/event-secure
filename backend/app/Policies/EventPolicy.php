<?php

namespace App\Policies;

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Un organisateur ne voit et ne modifie que ses propres événements.
 * L'événement d'autrui répond 404, et non 403, pour ne pas confirmer son existence (A01).
 */
class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Organizer->value);
    }

    public function view(User $user, Event $event): Response
    {
        return $this->owns($user, $event);
    }

    public function create(User $user): Response
    {
        return $user->isApprovedOrganizer()
            ? Response::allow()
            : Response::deny('Votre compte organisateur doit être validé par un administrateur.');
    }

    public function update(User $user, Event $event): Response
    {
        $owns = $this->owns($user, $event);
        if ($owns->denied()) {
            return $owns;
        }

        if (! in_array($event->status, [EventStatus::Draft, EventStatus::Published], true)) {
            return Response::deny('Un événement annulé ou terminé ne peut plus être modifié.');
        }

        // Un événement commencé ou passé est figé (dates, lieu, billets) : il ne peut pas être
        // redaté pour être réutilisé. Chaque nouvelle édition est un nouvel événement (nouveau contrat).
        return $event->starts_at->isPast()
            ? Response::deny('Cet événement a déjà eu lieu ou est en cours : il ne peut plus être modifié. Créez un nouvel événement pour une nouvelle date.')
            : Response::allow();
    }

    public function delete(User $user, Event $event): Response
    {
        $owns = $this->owns($user, $event);
        if ($owns->denied()) {
            return $owns;
        }

        return $event->status === EventStatus::Draft
            ? Response::allow()
            : Response::deny('Seul un brouillon peut être supprimé ; un événement publié doit être annulé.');
    }

    public function publish(User $user, Event $event): Response
    {
        return $this->owns($user, $event);
    }

    public function cancel(User $user, Event $event): Response
    {
        return $this->owns($user, $event);
    }

    /** Gestion des types de billets d'un événement. */
    public function manageTicketTypes(User $user, Event $event): Response
    {
        return $this->update($user, $event);
    }

    private function owns(User $user, Event $event): Response
    {
        return $user->hasRole(Role::Organizer->value) && $event->isOwnedBy($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
