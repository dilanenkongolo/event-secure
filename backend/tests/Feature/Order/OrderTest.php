<?php

namespace Tests\Feature\Order;

use App\Enums\Role;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use BuildsOrders;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = $this->userWithRole(Role::Client);
    }

    public function test_reservation_calcule_le_total_cote_serveur_et_reserve_les_places(): void
    {
        $type = $this->eventOnSale(['price' => 2_500_00, 'quantity_total' => 50]);

        $this->placeOrder($this->client, $type->event, [$type->uuid => 3])
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.currency', 'CDF')
            ->assertJsonPath('data.total_amount', 7_500_00)
            ->assertJsonPath('data.payable', true)
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.attendee_name', 'Participant A');

        $this->assertSame(3, $type->refresh()->quantity_reserved);
        $this->assertSame(47, $type->available());
    }

    public function test_un_prix_envoye_par_le_navigateur_est_refuse(): void
    {
        $type = $this->eventOnSale();

        $this->actingAs($this->client)->postJson('/api/v1/orders', [
            'event' => $type->event->uuid,
            'items' => [['ticket_type' => $type->uuid, 'attendee_name' => 'Jean Mukendi', 'unit_price' => 1]],
            'total_amount' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0');

        $this->assertSame(0, $type->refresh()->quantity_reserved);
    }

    public function test_stock_insuffisant(): void
    {
        $type = $this->eventOnSale(['quantity_total' => 5, 'max_per_order' => 5]);
        $type->forceFill(['quantity_sold' => 4])->save();

        $this->placeOrder($this->client, $type->event, [$type->uuid => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertSame(0, $type->refresh()->quantity_reserved);
    }

    public function test_plafond_par_type_de_billet_et_par_compte(): void
    {
        $type = $this->eventOnSale(['max_per_order' => 2]);

        $this->placeOrder($this->client, $type->event, [$type->uuid => 3])->assertUnprocessable();

        config(['payments.orders.max_tickets_per_account_per_event' => 3]);
        $this->placeOrder($this->client, $type->event, [$type->uuid => 2])->assertCreated();
        $this->placeOrder($this->client, $type->event, [$type->uuid => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_une_seule_devise_par_commande(): void
    {
        $cdf = $this->eventOnSale();
        $usd = TicketType::factory()->usd()->for($cdf->event)->create(['name' => 'VIP USD']);

        $this->placeOrder($this->client, $cdf->event, [$cdf->uuid => 1, $usd->uuid => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_type_de_billet_d_un_autre_evenement_refuse(): void
    {
        $type = $this->eventOnSale();
        $other = $this->eventOnSale();

        $this->placeOrder($this->client, $type->event, [$other->uuid => 1])->assertUnprocessable();
    }

    public function test_evenement_non_publie_refuse(): void
    {
        $event = Event::factory()->create();
        $type = TicketType::factory()->for($event)->create();

        $this->placeOrder($this->client, $event, [$type->uuid => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event');
    }

    public function test_annulation_libere_les_places_une_seule_fois(): void
    {
        $type = $this->eventOnSale();
        $order = $this->orderFor($this->client, $type, 2);

        $this->postJson("/api/v1/orders/{$order->uuid}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'CANCELLED');
        $this->assertSame(0, $type->refresh()->quantity_reserved);

        $this->postJson("/api/v1/orders/{$order->uuid}/cancel")->assertConflict();
        $this->assertSame(0, $type->refresh()->quantity_reserved);
    }

    public function test_expiration_apres_15_minutes(): void
    {
        $type = $this->eventOnSale();
        $order = $this->orderFor($this->client, $type, 2);

        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('PENDING', $order->refresh()->status->value);

        $this->travel(16)->minutes();
        $this->artisan('orders:expire')->assertSuccessful();

        $this->assertSame('EXPIRED', $order->refresh()->status->value);
        $this->assertSame(0, $type->refresh()->quantity_reserved);
    }

    public function test_commande_d_autrui_invisible(): void
    {
        $type = $this->eventOnSale();
        $order = $this->orderFor($this->client, $type, 1);
        $intrus = $this->userWithRole(Role::Client);

        $this->actingAs($intrus)->getJson("/api/v1/orders/{$order->uuid}")->assertNotFound();
        $this->actingAs($intrus)->postJson("/api/v1/orders/{$order->uuid}/cancel")->assertNotFound();
        $this->actingAs($intrus)->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($this->client)->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tickets_count', 1);
    }

    public function test_invite_non_authentifie(): void
    {
        $type = $this->eventOnSale();

        $this->postJson('/api/v1/orders', ['event' => $type->event->uuid, 'items' => []])->assertUnauthorized();
    }
}
