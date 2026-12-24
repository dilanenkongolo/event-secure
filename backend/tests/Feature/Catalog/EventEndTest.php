<?php

namespace Tests\Feature\Catalog;

use App\Enums\Role;
use App\Models\Event;
use App\Models\TicketType;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Fin de vente automatique : la billetterie ferme au début de l'événement,
 * l'événement passé reste consultable avec la phase « ENDED ».
 */
class EventEndTest extends TestCase
{
    use BuildsOrders;

    /** Événement publié aux dates relatives données (en heures depuis maintenant). */
    private function eventAt(int $startsInHours, int $endsInHours): TicketType
    {
        $type = $this->eventOnSale();
        $type->event->forceFill([
            'doors_open_at' => null,
            'starts_at' => now()->addHours($startsInHours),
            'ends_at' => now()->addHours($endsInHours),
        ])->save();

        return $type;
    }

    public function test_evenement_a_venir_en_vente(): void
    {
        $event = $this->eventAt(48, 52)->event;

        $this->getJson("/api/v1/events/{$event->uuid}")
            ->assertOk()
            ->assertJsonPath('data.phase', 'UPCOMING')
            ->assertJsonPath('data.sales_open', true);
    }

    public function test_evenement_en_cours_toujours_en_vente_jusqu_a_la_fin(): void
    {
        $type = $this->eventAt(-1, 3);

        $this->getJson("/api/v1/events/{$type->event->uuid}")
            ->assertOk()
            ->assertJsonPath('data.phase', 'ONGOING')
            ->assertJsonPath('data.sales_open', true);

        $this->getJson('/api/v1/events')->assertJsonPath('data.0.uuid', $type->event->uuid);
        $this->placeOrder($this->userWithRole(Role::Client), $type->event, [$type->uuid => 1])->assertCreated();
    }

    public function test_evenement_termine_plus_aucune_commande(): void
    {
        $type = $this->eventAt(-6, -1);

        $this->placeOrder($this->userWithRole(Role::Client), $type->event, [$type->uuid => 1])->assertUnprocessable();
    }

    public function test_evenement_termine_consultable_et_dans_les_evenements_passes(): void
    {
        $ended = $this->eventAt(-6, -2)->event;
        $upcoming = $this->eventAt(48, 52)->event;

        $this->getJson("/api/v1/events/{$ended->uuid}")
            ->assertOk()
            ->assertJsonPath('data.phase', 'ENDED')
            ->assertJsonPath('data.sales_open', false);

        $this->assertSame([$upcoming->uuid], $this->getJson('/api/v1/events')->json('data.*.uuid'));
        $this->assertSame([$ended->uuid], $this->getJson('/api/v1/events?periode=passes')->json('data.*.uuid'));
        $this->getJson('/api/v1/events?periode=autre')->assertUnprocessable();
    }

    public function test_statut_termine_pose_apres_la_fermeture_du_controle(): void
    {
        $justEnded = $this->eventAt(-4, 0)->event;  // contrôle encore ouvert 60 min
        $endedLongAgo = $this->eventAt(-6, -2)->event;

        $this->artisan('events:mark-ended')->assertSuccessful();

        $this->assertSame('PUBLISHED', $justEnded->refresh()->status->value);
        $this->assertSame('ENDED', $endedLongAgo->refresh()->status->value);

        // Statut ENDED : toujours consultable et listé dans les événements passés, jamais réservable
        $this->getJson("/api/v1/events/{$endedLongAgo->uuid}")->assertOk()->assertJsonPath('data.phase', 'ENDED');
        $this->assertContains($endedLongAgo->uuid, $this->getJson('/api/v1/events?periode=passes')->json('data.*.uuid'));
    }

    public function test_un_evenement_annule_reste_introuvable(): void
    {
        $event = Event::factory()->cancelled()->create();

        $this->getJson("/api/v1/events/{$event->uuid}")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/events?periode=passes')->json('data'));
    }
}
