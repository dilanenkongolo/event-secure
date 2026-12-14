<?php

namespace Tests\Feature\Access;

use App\Enums\Role;
use App\Models\ControllerAssignment;
use App\Models\Event;
use App\Models\OrganizerProfile;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketScan;
use App\Models\TicketType;
use App\Models\User;
use App\Notifications\SuspiciousScanActivity;
use App\Services\Ticket\TicketIssuer;
use App\Services\Ticket\TicketVault;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class ScanTest extends TestCase
{
    use BuildsOrders;

    private User $client;

    private User $agent;

    private TicketType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.default' => 'fake']);
        $this->seed(PaymentMethodSeeder::class);
        Notification::fake();

        $this->client = $this->userWithRole(Role::Client);
        $this->agent = $this->enableMfa($this->userWithRole(Role::Controller, ['name' => 'Agent Kabeya']));
        $this->type = $this->eventOnSale(['name' => 'VIP']);
        $this->openForScan($this->type->event);
        $this->assign($this->agent, $this->type->event, 'Porte A');
    }

    /** Portes ouvertes depuis une heure, événement dans une heure. */
    private function openForScan(Event $event): void
    {
        $event->forceFill([
            'doors_open_at' => now()->subHour(),
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addHours(5),
        ])->save();
    }

    private function assign(User $agent, Event $event, ?string $gate = null): void
    {
        (new ControllerAssignment)->forceFill(['event_id' => $event->id, 'user_id' => $agent->id, 'gate' => $gate])->save();
    }

    /** @return list<Ticket> billets émis pour une commande payée */
    private function tickets(int $quantity = 1, ?TicketType $type = null): array
    {
        $type ??= $this->type;
        $order = $this->orderFor($this->client, $type, $quantity);
        $uuid = $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'MPESA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->json('data.uuid');
        $transaction = Payment::query()->where('uuid', $uuid)->value('transaction_id');
        $this->postJson("/api/v1/dev/fake-gateway/{$transaction}", ['outcome' => 'accept'])->assertOk();

        return Ticket::query()->where('order_id', $order->id)->orderBy('id')->get()->all();
    }

    private function token(Ticket $ticket): string
    {
        return app(TicketVault::class)->token($ticket);
    }

    private function scan(string $token, ?Event $event = null, ?User $agent = null, ?string $gate = null): TestResponse
    {
        $event ??= $this->type->event;

        return $this->actingAs($agent ?? $this->agent)
            ->postJson("/api/v1/controller/events/{$event->uuid}/scan", array_filter(['token' => $token, 'gate' => $gate]));
    }

    public function test_billet_valide_accepte_une_seule_fois(): void
    {
        [$ticket] = $this->tickets();

        $this->scan($this->token($ticket))
            ->assertOk()
            ->assertJsonPath('data.result', 'ACCEPTED')
            ->assertJsonPath('data.ticket.attendee_name', 'Participant A')
            ->assertJsonPath('data.ticket.category', 'VIP')
            ->assertJsonPath('data.ticket.reference', $ticket->reference);

        $ticket->refresh();
        $this->assertSame('USED', $ticket->status->value);
        $this->assertNotNull($ticket->used_at);
        $this->assertDatabaseHas('ticket_scans', ['ticket_id' => $ticket->id, 'result' => 'ACCEPTED', 'gate' => 'Porte A']);

        // Deuxième passage (capture d'écran, photocopie) : refusé, avec la trace du premier
        $this->scan($this->token($ticket), gate: 'Porte B')
            ->assertOk()
            ->assertJsonPath('data.result', 'ALREADY_USED')
            ->assertJsonPath('data.first_scan.gate', 'Porte A')
            ->assertJsonPath('data.first_scan.controller', 'Agent Kabeya');

        $this->assertSame(1, TicketScan::query()->where('ticket_id', $ticket->id)->where('result', 'ACCEPTED')->count());
    }

    public function test_deux_agents_simultanes_une_seule_entree(): void
    {
        [$ticket] = $this->tickets();
        $second = $this->enableMfa($this->userWithRole(Role::Controller));
        $this->assign($second, $this->type->event, 'Porte B');
        $token = $this->token($ticket);

        $results = [
            $this->scan($token)->json('data.result'),
            $this->scan($token, agent: $second)->json('data.result'),
        ];

        $this->assertSame(['ACCEPTED', 'ALREADY_USED'], $results);
    }

    public function test_la_base_refuse_un_second_acceptation(): void
    {
        [$ticket] = $this->tickets();
        $this->scan($this->token($ticket))->assertJsonPath('data.result', 'ACCEPTED');

        // Même si l'application se trompait, l'index unique partiel bloque un second ACCEPTED
        $this->expectException(UniqueConstraintViolationException::class);
        (new TicketScan)->forceFill([
            'uuid' => (string) Str::uuid(), 'ticket_id' => $ticket->id, 'event_id' => $ticket->event_id,
            'controller_id' => $this->agent->id, 'gate' => 'X', 'result' => 'ACCEPTED', 'scanned_at' => now(),
        ])->save();
    }

    public function test_faux_billets_refuses_et_journalises(): void
    {
        [$ticket] = $this->tickets();
        [$prefix, $payload, $signature] = explode('.', $this->token($ticket));
        $forged = $prefix.'.'.$payload.'x.'.$signature;

        foreach (['n’importe quoi', 'EVS1.e30.AAAA', $forged, "{$prefix}.{$payload}"] as $bad) {
            $this->scan($bad)->assertOk()->assertJsonPath('data.result', 'INVALID')->assertJsonMissingPath('data.ticket');
        }

        $this->assertSame('VALID', $ticket->refresh()->status->value);
        $this->assertSame(4, TicketScan::query()->where('result', 'INVALID')->whereNull('ticket_id')->count());
    }

    public function test_billet_d_un_autre_evenement(): void
    {
        $other = $this->eventOnSale(['name' => 'Standard']);
        $this->openForScan($other->event);
        [$ticket] = $this->tickets(1, $other);

        $this->scan($this->token($ticket))
            ->assertOk()
            ->assertJsonPath('data.result', 'WRONG_EVENT')
            ->assertJsonPath('data.event.title', $other->event->title)
            ->assertJsonMissingPath('data.ticket');

        $this->assertSame('VALID', $ticket->refresh()->status->value);
    }

    public function test_billet_annule_ou_reemis(): void
    {
        [$ticket] = $this->tickets();
        $oldToken = $this->token($ticket);

        $admin = $this->enableMfa($this->userWithRole(Role::Admin));
        app(TicketIssuer::class)->reissue($ticket, 'Grâce Mbuyi', 'Correction du nom', $admin);

        $this->scan($oldToken)->assertOk()->assertJsonPath('data.result', 'CANCELLED');

        $new = Ticket::query()->where('order_item_id', $ticket->order_item_id)->where('status', 'VALID')->sole();
        $this->scan($this->token($new))
            ->assertJsonPath('data.result', 'ACCEPTED')
            ->assertJsonPath('data.ticket.attendee_name', 'Grâce Mbuyi');
    }

    public function test_agent_non_affecte_refuse_et_journalise(): void
    {
        [$ticket] = $this->tickets();
        $intrus = $this->enableMfa($this->userWithRole(Role::Controller));

        $this->scan($this->token($ticket), agent: $intrus)
            ->assertForbidden()
            ->assertJsonPath('data.result', 'NOT_ASSIGNED');

        $this->assertSame('VALID', $ticket->refresh()->status->value);
        $this->assertDatabaseHas('ticket_scans', ['controller_id' => $intrus->id, 'result' => 'NOT_ASSIGNED', 'ticket_id' => null]);
    }

    public function test_reserve_aux_agents_avec_mfa(): void
    {
        [$ticket] = $this->tickets();

        $this->scan($this->token($ticket), agent: $this->client)->assertForbidden();

        $sansMfa = $this->userWithRole(Role::Controller);
        $this->assign($sansMfa, $this->type->event);
        $this->scan($this->token($ticket), agent: $sansMfa)->assertForbidden()->assertJsonPath('code', 'mfa_setup_required');

        $this->assertSame('VALID', $ticket->refresh()->status->value);
    }

    public function test_hors_fenetre_de_controle(): void
    {
        [$ticket] = $this->tickets();
        $this->type->event->forceFill([
            'doors_open_at' => now()->addDay(), 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(3),
        ])->save();

        $this->scan($this->token($ticket))->assertConflict();
        $this->assertSame('VALID', $ticket->refresh()->status->value);
    }

    public function test_serie_de_faux_billets_alerte_l_organisateur_une_fois(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->scan('EVS1.faux.'.$i)->assertJsonPath('data.result', 'INVALID');
        }

        $organizer = OrganizerProfile::query()->findOrFail($this->type->event->organizer_id)->user;
        Notification::assertSentToTimes($organizer, SuspiciousScanActivity::class, 1);
    }

    public function test_evenements_et_historique_de_l_agent(): void
    {
        [$ticket] = $this->tickets(2);
        $this->eventOnSale(); // événement non affecté : absent de la liste
        $this->scan($this->token($ticket));
        $this->scan('faux');

        $this->actingAs($this->agent)->getJson('/api/v1/controller/events')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $this->type->event->uuid)
            ->assertJsonPath('data.0.gate', 'Porte A')
            ->assertJsonPath('data.0.scan_open', true)
            ->assertJsonPath('data.0.entries', 1)
            ->assertJsonPath('data.0.expected', 2);

        $history = $this->getJson('/api/v1/controller/scans?event='.$this->type->event->uuid)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.result', 'INVALID')
            ->assertJsonPath('data.1.ticket.attendee_name', 'Participant A');
        $this->assertStringNotContainsString('EVS1.', $history->getContent());

        $autre = $this->enableMfa($this->userWithRole(Role::Controller));
        $this->actingAs($autre)->getJson('/api/v1/controller/scans')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_affectation_des_agents_par_l_organisateur(): void
    {
        $organizer = $this->approvedOrganizer();
        $event = Event::factory()->published()->for($organizer->organizerProfile, 'organizer')->create();
        $url = "/api/v1/organizer/events/{$event->uuid}/controllers";
        $agent = $this->enableMfa($this->userWithRole(Role::Controller, ['email' => 'agent.porte@exemple.cd']));

        $this->actingAs($organizer)->postJson($url, ['email' => 'Agent.Porte@exemple.cd', 'gate' => 'Porte VIP'])
            ->assertCreated()
            ->assertJsonPath('data.0.agent.email', 'agent.porte@exemple.cd')
            ->assertJsonPath('data.0.gate', 'Porte VIP');

        // Un client ne peut pas être affecté au contrôle
        $this->postJson($url, ['email' => $this->client->email])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.tickets.valid', 0);

        // Événement d'un autre organisateur : invisible
        $this->postJson("/api/v1/organizer/events/{$this->type->event->uuid}/controllers", ['email' => $agent->email])->assertNotFound();

        $this->deleteJson("{$url}/{$agent->uuid}")->assertNoContent();
        $this->getJson($url)->assertJsonCount(0, 'data');
    }
}
