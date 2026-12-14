<?php

namespace Tests\Feature\Catalog;

use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketTypeTest extends TestCase
{
    private User $organizer;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizer = $this->approvedOrganizer();
        $this->event = Event::factory()->for($this->organizer->organizerProfile, 'organizer')->create();
        $this->actingAs($this->organizer);
    }

    private function url(?TicketType $type = null): string
    {
        return "/api/v1/organizer/events/{$this->event->uuid}/ticket-types".($type ? "/{$type->uuid}" : '');
    }

    public function test_creation_d_un_type_de_billet(): void
    {
        $this->postJson($this->url(), [
            'name' => 'VIP',
            'price' => 5000,
            'currency' => 'usd',
            'quantity_total' => 200,
            'max_per_order' => 4,
        ])
            ->assertCreated()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.available', 200)
            ->assertJsonPath('data.quantity_sold', 0);
    }

    public function test_validation_montant_devise_quantites(): void
    {
        $this->postJson($this->url(), [
            'name' => 'Standard',
            'price' => 12.5,
            'currency' => 'EUR',
            'quantity_total' => 0,
            'max_per_order' => 50,
        ])->assertUnprocessable()->assertJsonValidationErrors(['price', 'currency', 'quantity_total', 'max_per_order']);
    }

    public function test_les_compteurs_de_vente_ne_peuvent_pas_etre_envoyes(): void
    {
        $this->postJson($this->url(), [
            'name' => 'Standard',
            'price' => 1000,
            'currency' => 'CDF',
            'quantity_total' => 10,
            'quantity_sold' => 10,
        ])->assertCreated()->assertJsonPath('data.quantity_sold', 0);
    }

    public function test_nom_unique_par_evenement(): void
    {
        TicketType::factory()->for($this->event)->create(['name' => 'VIP']);

        $this->postJson($this->url(), ['name' => 'VIP', 'price' => 1000, 'currency' => 'CDF', 'quantity_total' => 10])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_la_quantite_ne_descend_pas_sous_les_ventes(): void
    {
        $type = TicketType::factory()->for($this->event)->sold(40)->create(['quantity_total' => 100]);

        $this->patchJson($this->url($type), ['quantity_total' => 39])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity_total');

        $this->patchJson($this->url($type), ['quantity_total' => 40])->assertOk()->assertJsonPath('data.available', 0);
    }

    public function test_le_prix_est_fige_apres_une_vente(): void
    {
        $type = TicketType::factory()->for($this->event)->sold(1)->create(['price' => 1000]);

        $this->patchJson($this->url($type), ['price' => 500])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('price');

        $this->patchJson($this->url($type), ['currency' => 'USD'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('currency');
    }

    public function test_un_type_d_un_autre_evenement_est_introuvable(): void
    {
        $foreign = TicketType::factory()->create();

        // Bon événement dans l'URL, type de billet d'un autre événement : scopeBindings
        $this->patchJson($this->url($foreign), ['name' => 'Piratage'])->assertNotFound();
        $this->deleteJson($this->url($foreign))->assertNotFound();
        $this->postJson("/api/v1/organizer/events/{$foreign->event->uuid}/ticket-types", [
            'name' => 'Piratage', 'price' => 1, 'currency' => 'CDF', 'quantity_total' => 1,
        ])->assertNotFound();
    }

    public function test_suppression_refusee_si_vendu(): void
    {
        $sold = TicketType::factory()->for($this->event)->sold(1)->create(['name' => 'Vendu']);
        $free = TicketType::factory()->for($this->event)->create(['name' => 'Libre']);

        $this->deleteJson($this->url($sold))->assertUnprocessable();
        $this->deleteJson($this->url($free))->assertNoContent();
        $this->assertSoftDeleted($free);
    }

    public function test_la_base_refuse_la_survente_meme_sans_l_application(): void
    {
        $type = TicketType::factory()->for($this->event)->create(['quantity_total' => 10]);

        $this->expectException(QueryException::class);

        DB::table('ticket_types')->where('id', $type->id)->update(['quantity_sold' => 8, 'quantity_reserved' => 3]);
    }
}
