<?php

namespace Tests\Feature\Catalog;

use App\Models\Event;
use App\Models\TicketType;
use App\Models\Venue;
use Tests\TestCase;

class PublicEventTest extends TestCase
{
    public function test_le_catalogue_ne_montre_que_les_evenements_publies(): void
    {
        $published = Event::factory()->published()->create();
        TicketType::factory()->for($published)->create();
        Event::factory()->create();              // brouillon
        Event::factory()->cancelled()->create(); // annulé

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $published->uuid)
            ->assertJsonMissingPath('data.0.id')
            // Le stock interne n'est pas exposé au public
            ->assertJsonMissingPath('data.0.ticket_types.0.quantity_sold');
    }

    public function test_filtre_par_ville_et_recherche(): void
    {
        $goma = Venue::factory()->create(['city' => 'Goma']);
        $match = Event::factory()->published()->for($goma)->create(['title' => 'Festival Amani']);
        // Ville fixée : la factory tire au hasard une ville qui peut être Goma
        Event::factory()->published()->for(Venue::factory()->create(['city' => 'Kinshasa']))->create(['title' => 'Festival Amani bis']);

        $this->getJson('/api/v1/events?city=goma&q=amani')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $match->uuid);
    }

    public function test_les_caracteres_joker_sql_sont_echappes(): void
    {
        Event::factory()->published()->create(['title' => 'Concert']);

        $this->getJson('/api/v1/events?q=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_un_brouillon_repond_404(): void
    {
        $draft = Event::factory()->create();

        $this->getJson("/api/v1/events/{$draft->uuid}")->assertNotFound();
        $this->getJson("/api/v1/events/{$draft->uuid}/ticket-types")->assertNotFound();
    }

    public function test_detail_et_types_de_billets_d_un_evenement_publie(): void
    {
        $event = Event::factory()->published()->create();
        TicketType::factory()->for($event)->sold(30)->create(['name' => 'Standard', 'quantity_total' => 100]);

        $this->getJson("/api/v1/events/{$event->uuid}")
            ->assertOk()
            ->assertJsonPath('data.ticket_types.0.available', 70);

        $this->getJson("/api/v1/events/{$event->uuid}/ticket-types")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Standard')
            ->assertJsonPath('data.0.currency', 'CDF');
    }
}
