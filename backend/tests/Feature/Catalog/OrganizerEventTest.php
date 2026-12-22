<?php

namespace Tests\Feature\Catalog;

use App\Enums\Role;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\OrganizerProfile;
use App\Models\TicketType;
use App\Models\Venue;
use Tests\TestCase;

class OrganizerEventTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        $startsAt = now()->addMonth()->setTime(18, 0);

        return array_merge([
            'title' => 'Concert <script>alert(1)</script>Fally',
            'description' => '<b>Grand</b> concert',
            'venue' => Venue::factory()->create()->uuid,
            'category' => EventCategory::factory()->create()->slug,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $startsAt->copy()->addHours(4)->toIso8601String(),
            'doors_open_at' => $startsAt->copy()->subHour()->toIso8601String(),
        ], $overrides);
    }

    public function test_un_organisateur_valide_cree_un_brouillon_nettoye(): void
    {
        $organizer = $this->approvedOrganizer();

        $response = $this->actingAs($organizer)->postJson('/api/v1/organizer/events', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.status', 'DRAFT')
            ->assertJsonPath('data.title', 'Concert alert(1)Fally')
            ->assertJsonPath('data.description', 'Grand concert');

        $this->assertDatabaseHas('events', [
            'uuid' => $response->json('data.uuid'),
            'organizer_id' => $organizer->organizerProfile->id,
        ]);
    }

    public function test_un_client_ne_peut_pas_creer_d_evenement(): void
    {
        $this->actingAs($this->userWithRole(Role::Client))
            ->postJson('/api/v1/organizer/events', $this->payload())
            ->assertForbidden();
    }

    public function test_un_organisateur_non_valide_ne_peut_pas_creer_d_evenement(): void
    {
        $user = $this->userWithRole(Role::Organizer);
        OrganizerProfile::factory()->pending()->for($user)->create();

        $this->actingAs($user)->postJson('/api/v1/organizer/events', $this->payload())->assertForbidden();
    }

    public function test_sans_session_renvoie_401(): void
    {
        $this->postJson('/api/v1/organizer/events', $this->payload())->assertUnauthorized();
    }

    public function test_dates_incoherentes_refusees(): void
    {
        $this->actingAs($this->approvedOrganizer())
            ->postJson('/api/v1/organizer/events', $this->payload([
                'starts_at' => now()->subDay()->toIso8601String(),
                'ends_at' => now()->subDays(2)->toIso8601String(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['starts_at', 'ends_at']);
    }

    public function test_l_evenement_d_un_autre_organisateur_repond_404(): void
    {
        $other = Event::factory()->create();

        $this->actingAs($this->approvedOrganizer());

        $this->getJson("/api/v1/organizer/events/{$other->uuid}")->assertNotFound();
        // 404 et non 422 même avec des données invalides : l'autorisation passe avant la validation
        $this->patchJson("/api/v1/organizer/events/{$other->uuid}", ['title' => ''])->assertNotFound();
        $this->deleteJson("/api/v1/organizer/events/{$other->uuid}")->assertNotFound();
        $this->postJson("/api/v1/organizer/events/{$other->uuid}/publish")->assertNotFound();

        $this->assertSame('DRAFT', $other->refresh()->status->value);
    }

    public function test_la_liste_ne_contient_que_ses_evenements(): void
    {
        $organizer = $this->approvedOrganizer();
        $mine = Event::factory()->for($organizer->organizerProfile, 'organizer')->create();
        Event::factory()->create();

        $this->actingAs($organizer)->getJson('/api/v1/organizer/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $mine->uuid);
    }

    public function test_publication_exige_un_type_de_billet(): void
    {
        $organizer = $this->approvedOrganizer();
        $event = Event::factory()->for($organizer->organizerProfile, 'organizer')->create();

        $this->actingAs($organizer)->postJson("/api/v1/organizer/events/{$event->uuid}/publish")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ticket_types');

        TicketType::factory()->for($event)->create();

        $this->postJson("/api/v1/organizer/events/{$event->uuid}/publish")
            ->assertOk()
            ->assertJsonPath('data.status', 'PUBLISHED');

        $this->getJson("/api/v1/events/{$event->uuid}")->assertOk();
    }

    public function test_les_dates_sont_figees_apres_la_premiere_vente(): void
    {
        $organizer = $this->approvedOrganizer();
        $event = Event::factory()->published()->for($organizer->organizerProfile, 'organizer')->create();
        TicketType::factory()->for($event)->sold(1)->create();

        $this->actingAs($organizer)->patchJson("/api/v1/organizer/events/{$event->uuid}", [
            'starts_at' => now()->addMonths(2)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        // Le titre reste modifiable
        $this->patchJson("/api/v1/organizer/events/{$event->uuid}", ['title' => 'Nouveau titre'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Nouveau titre');
    }

    public function test_un_evenement_passe_ne_peut_pas_etre_redate_pour_etre_reutilise(): void
    {
        $organizer = $this->approvedOrganizer();
        $owned = fn (array $state) => Event::factory()->for($organizer->organizerProfile, 'organizer')->create($state + [
            'doors_open_at' => null,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDays(3)->addHours(4),
        ]);

        // Passé, sans aucune vente, encore « publié » (avant la tâche planifiée) ou déjà terminé
        $published = $owned(['status' => 'PUBLISHED', 'published_at' => now()->subWeek()]);
        $ended = $owned(['status' => 'ENDED', 'published_at' => now()->subWeek()]);
        $oldDraft = $owned(['status' => 'DRAFT']);
        $this->actingAs($organizer);

        $future = ['starts_at' => now()->addMonth()->toIso8601String(), 'ends_at' => now()->addMonth()->addHours(4)->toIso8601String()];
        foreach ([$published, $ended, $oldDraft] as $event) {
            $this->patchJson("/api/v1/organizer/events/{$event->uuid}", $future)->assertForbidden();
            $this->patchJson("/api/v1/organizer/events/{$event->uuid}", ['title' => 'Édition 2027'])->assertForbidden();
            $this->postJson("/api/v1/organizer/events/{$event->uuid}/ticket-types", [])->assertForbidden();
            $this->assertTrue($event->refresh()->starts_at->isPast());
        }

        $this->postJson("/api/v1/organizer/events/{$published->uuid}/cancel")->assertUnprocessable();

        // Un événement en cours est figé lui aussi
        $ongoing = $owned(['status' => 'PUBLISHED', 'published_at' => now()->subWeek(), 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(3)]);
        $this->patchJson("/api/v1/organizer/events/{$ongoing->uuid}", ['title' => 'Autre'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Cet événement a déjà eu lieu ou est en cours : il ne peut plus être modifié. Créez un nouvel événement pour une nouvelle date.');
    }

    public function test_suppression_d_un_brouillon_et_refus_pour_un_publie(): void
    {
        $organizer = $this->approvedOrganizer();
        $draft = Event::factory()->for($organizer->organizerProfile, 'organizer')->create();
        $published = Event::factory()->published()->for($organizer->organizerProfile, 'organizer')->create();

        $this->actingAs($organizer)->deleteJson("/api/v1/organizer/events/{$draft->uuid}")->assertNoContent();
        $this->assertSoftDeleted($draft);

        $this->deleteJson("/api/v1/organizer/events/{$published->uuid}")->assertForbidden();
    }

    public function test_annulation(): void
    {
        $organizer = $this->approvedOrganizer();
        $event = Event::factory()->published()->for($organizer->organizerProfile, 'organizer')->create();

        $this->actingAs($organizer)->postJson("/api/v1/organizer/events/{$event->uuid}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED');

        $this->postJson("/api/v1/organizer/events/{$event->uuid}/cancel")->assertUnprocessable();
        $this->getJson("/api/v1/events/{$event->uuid}")->assertNotFound();
    }
}
