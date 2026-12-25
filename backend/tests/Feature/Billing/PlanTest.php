<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Models\Event;
use App\Models\EventCategory;
use App\Models\Payment;
use App\Models\PaymentSplit;
use App\Models\Plan;
use App\Models\PlanCharge;
use App\Models\User;
use App\Models\Venue;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\Gateways\FakeGateway;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use BuildsOrders;

    private User $organizer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.default' => 'fake']);
        $this->seed(PaymentMethodSeeder::class);

        $this->organizer = $this->approvedOrganizer();
        $this->admin = $this->enableMfa($this->userWithRole(Role::Admin));
    }

    /** Brouillon créé par l'API avec la formule demandée, et un type de billet. */
    private function draft(string $plan, int $tickets = 20, int $days = 30): Event
    {
        $startsAt = now()->addDays($days)->setTime(18, 0);

        $uuid = $this->actingAs($this->organizer)->postJson('/api/v1/organizer/events', [
            'title' => 'Concert '.$plan,
            'venue' => Venue::factory()->create()->uuid,
            'category' => EventCategory::factory()->create()->slug,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $startsAt->copy()->addHours(5)->toIso8601String(),
            'plan' => $plan,
        ])->assertCreated()->assertJsonPath('data.plan.code', $plan)->json('data.uuid');

        $this->postJson("/api/v1/organizer/events/{$uuid}/ticket-types", [
            'name' => 'Standard', 'price' => 10_000_00, 'currency' => 'CDF', 'quantity_total' => $tickets,
        ])->assertCreated();

        return Event::query()->where('uuid', $uuid)->firstOrFail();
    }

    private function publish(Event $event)
    {
        return $this->actingAs($this->organizer)->postJson("/api/v1/organizer/events/{$event->uuid}/publish");
    }

    private function markPaid(PlanCharge $charge)
    {
        return $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/plan-charges/{$charge->uuid}/mark-paid", ['reference' => 'ESPECES-001']);
    }

    /** Achat de billets payé par la passerelle factice, jusqu'à la confirmation. */
    private function buyAndPay(Event $event, string $method = 'ORANGE_MONEY'): Payment
    {
        $client = $this->userWithRole(Role::Client);
        $order = $this->orderFor($client, $event->ticketTypes()->firstOrFail(), 2);

        $uuid = $this->actingAs($client)->postJson(
            "/api/v1/orders/{$order->uuid}/payments", ['method' => $method], ['Idempotency-Key' => (string) Str::uuid()],
        )->assertCreated()->json('data.uuid');

        $payment = Payment::query()->where('uuid', $uuid)->firstOrFail();
        /** @var FakeGateway $fake */
        $fake = app(GatewayRegistry::class)->get('fake');
        $fake->simulate($payment, true);
        $this->postJson('/api/v1/webhooks/fake', ['transaction_id' => $payment->transaction_id], [
            'X-Fake-Signature' => FakeGateway::sign($payment->transaction_id),
        ])->assertOk();

        return $payment->refresh();
    }

    public function test_offres_publiques_et_modifiables_par_l_administrateur_seul(): void
    {
        $this->getJson('/api/v1/plans')->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.3.code', 'SUBSCRIPTION')
            ->assertJsonPath('data.3.fee_amount', 200_00)
            ->assertJsonPath('data.3.commission_label', '5 %')
            ->assertJsonPath('data.3.featured', 'SALE')
            ->assertJsonPath('data.2.code', 'PREMIUM')
            ->assertJsonPath('data.2.fee_amount', 50_00)
            ->assertJsonPath('data.2.featured_days', 7);

        // Un organisateur ne modifie pas les offres
        $this->actingAs($this->organizer)->patchJson('/api/v1/admin/plans/SUBSCRIPTION', ['fee_amount' => 1_00])->assertForbidden();

        $this->actingAs($this->admin)->patchJson('/api/v1/admin/plans/SUBSCRIPTION', [
            'fee_amount' => 250_00,
            'commission_bps' => 450,
            'features' => ['<b>Événements illimités</b>', 'À la une'],
        ])->assertOk()
            ->assertJsonPath('data.fee_amount', 250_00)
            ->assertJsonPath('data.commission_label', '4,5 %')
            ->assertJsonPath('data.features.0', 'Événements illimités');

        // Structure protégée : pas de frais sur Standard, durée à la une seulement en jours, Standard toujours proposée
        $this->patchJson('/api/v1/admin/plans/STANDARD', ['fee_amount' => 10_00])->assertUnprocessable()->assertJsonValidationErrors('fee_amount');
        $this->patchJson('/api/v1/admin/plans/SUBSCRIPTION', ['featured_days' => 3])->assertUnprocessable()->assertJsonValidationErrors('featured_days');
        $this->patchJson('/api/v1/admin/plans/STANDARD', ['is_active' => false])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->patchJson('/api/v1/admin/plans/STANDARD', ['commission_bps' => 6000])->assertUnprocessable();

        // Offre désactivée : retirée de l'accueil et plus choisissable
        $this->patchJson('/api/v1/admin/plans/DISCOVERY', ['is_active' => false])->assertOk();
        $this->getJson('/api/v1/plans')->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/admin/plans')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_premium_frais_payes_avant_publication_puis_a_la_une_sept_jours(): void
    {
        $event = $this->draft(Plan::PREMIUM);

        $charge = PlanCharge::query()->where('event_id', $event->id)->firstOrFail();
        $this->assertSame([PlanCharge::PENDING, 50_00, 'USD'], [$charge->status, $charge->amount, $charge->currency->value]);

        $this->publish($event)->assertUnprocessable()->assertJsonValidationErrors('plan');

        $this->markPaid($charge)->assertOk()->assertJsonPath('data.status', 'PAID')->assertJsonPath('data.payment_reference', 'ESPECES-001');
        $this->markPaid($charge)->assertConflict();

        // Frais payé : la formule ne change plus
        $this->actingAs($this->organizer)->patchJson("/api/v1/organizer/events/{$event->uuid}", ['plan' => Plan::STANDARD])
            ->assertUnprocessable()->assertJsonValidationErrors('plan');

        $this->publish($event)->assertOk()
            ->assertJsonPath('data.is_featured', true)
            ->assertJsonPath('data.plan.commission_label', '5 %')
            ->assertJsonPath('data.plan_charge.status', 'PAID');

        $event->refresh();
        $this->assertSame(500, $event->commission_bps);
        $this->assertEqualsWithDelta(now()->addDays(7)->timestamp, $event->featured_until->timestamp, 5);

        $this->getJson('/api/v1/events?a_la_une=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $event->uuid);

        // Commission figée : une baisse de l'offre ne change pas un événement publié
        $this->actingAs($this->admin)->patchJson('/api/v1/admin/plans/PREMIUM', ['commission_bps' => 300])->assertOk();
        $payment = $this->buyAndPay($event);
        $split = PaymentSplit::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame([500, Plan::PREMIUM], [$split->commission_bps, $split->plan_code]);
        $this->assertSame(PaymentSplit::commission($payment->amount, 500), $split->platform_amount);
        $this->assertSame($payment->amount, $split->platform_amount + $split->organizer_amount);

        // Après 7 jours : plus à la une, toujours en vente
        $this->travel(8)->days();
        $this->getJson('/api/v1/events?a_la_une=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/events/{$event->uuid}")->assertJsonPath('data.is_featured', false)->assertJsonPath('data.sales_open', true);
    }

    public function test_quitter_premium_annule_le_frais_en_attente(): void
    {
        $event = $this->draft(Plan::PREMIUM);

        $this->actingAs($this->organizer)->patchJson("/api/v1/organizer/events/{$event->uuid}", ['plan' => Plan::STANDARD])
            ->assertOk()->assertJsonPath('data.plan.code', 'STANDARD');

        $this->assertSame(PlanCharge::CANCELLED, PlanCharge::query()->where('event_id', $event->id)->value('status'));
        $this->publish($event)->assertOk()->assertJsonPath('data.is_featured', false);
        $this->assertSame(800, $event->refresh()->commission_bps);
    }

    public function test_abonnement_mensuel_a_la_une_toute_la_vente_puis_echeance(): void
    {
        $event = $this->draft(Plan::SUBSCRIPTION, days: 50);

        // Sans abonnement actif : publication refusée
        $this->publish($event)->assertUnprocessable()->assertJsonValidationErrors('plan');

        $first = $this->actingAs($this->organizer)->postJson('/api/v1/organizer/billing/subscription')
            ->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.amount', 200_00)->json('data.uuid');
        // Une seule demande en attente à la fois
        $this->postJson('/api/v1/organizer/billing/subscription')->assertOk()->assertJsonPath('data.uuid', $first);

        $this->markPaid(PlanCharge::query()->where('uuid', $first)->firstOrFail())->assertOk();

        $this->actingAs($this->organizer)->getJson('/api/v1/organizer/billing')->assertOk()
            ->assertJsonPath('data.subscription.active_until', fn (string $until) => abs(strtotime($until) - now()->addMonthNoOverflow()->timestamp) < 5);

        $this->publish($event)->assertOk()->assertJsonPath('data.is_featured', true);
        $event->refresh();
        $this->assertTrue($event->featured_until->equalTo($event->ends_at));

        // Mois payé d'avance : il commence à la fin du mois en cours
        $second = $this->actingAs($this->organizer)->postJson('/api/v1/organizer/billing/subscription')->assertCreated()->json('data.uuid');
        $paid = $this->markPaid(PlanCharge::query()->where('uuid', $second)->firstOrFail())->assertOk();
        $this->assertEqualsWithDelta(now()->addMonthNoOverflow()->timestamp, strtotime($paid->json('data.period_starts_at')), 5);

        $payment = $this->buyAndPay($event);
        $this->assertSame(500, PaymentSplit::query()->where('payment_id', $payment->id)->value('commission_bps'));

        // Deux mois passés sans renouvellement : l'événement quitte la une, ses ventes repassent au taux Standard
        $this->travel(62)->days();
        $event->forceFill(['ends_at' => now()->addDays(10), 'starts_at' => now()->addDays(9)])->save();
        $this->artisan('plans:expire-subscriptions')->assertSuccessful();
        $this->assertNull($event->refresh()->featured_until);

        $payment = $this->buyAndPay($event);
        $split = PaymentSplit::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame([800, Plan::STANDARD], [$split->commission_bps, $split->plan_code]);
    }

    public function test_decouverte_un_evenement_cinquante_billets_mobile_money(): void
    {
        $event = $this->draft(Plan::DISCOVERY, tickets: 40);

        // Plafond de 50 billets, en création comme en modification
        $this->postJson("/api/v1/organizer/events/{$event->uuid}/ticket-types", [
            'name' => 'VIP', 'price' => 50_000_00, 'currency' => 'CDF', 'quantity_total' => 11,
        ])->assertUnprocessable()->assertJsonValidationErrors('quantity_total');
        $type = $event->ticketTypes()->firstOrFail();
        $this->patchJson("/api/v1/organizer/events/{$event->uuid}/ticket-types/{$type->uuid}", ['quantity_total' => 51])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity_total');

        $this->publish($event)->assertOk();
        $this->assertSame(0, $event->refresh()->commission_bps);

        // Mobile Money uniquement : la carte n'est ni proposée ni acceptée
        $codes = collect($this->getJson("/api/v1/payment-methods?currency=CDF&event={$event->uuid}")->assertOk()->json('data'))->pluck('code');
        $this->assertContains('ORANGE_MONEY', $codes);
        $this->assertNotContains('VISA', $codes);

        $client = $this->userWithRole(Role::Client);
        $order = $this->orderFor($client, $type, 1);
        $this->actingAs($client)->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'VISA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('method');

        $payment = $this->buyAndPay($event);
        $split = PaymentSplit::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame([0, $payment->amount], [$split->platform_amount, $split->organizer_amount]);

        // Un seul événement Découverte au total
        $second = $this->draft(Plan::DISCOVERY, tickets: 10);
        $this->publish($second)->assertUnprocessable()->assertJsonValidationErrors('plan');
    }

    public function test_standard_huit_pour_cent_et_frais_visibles_par_l_administrateur(): void
    {
        $event = $this->draft(Plan::STANDARD);
        $this->publish($event)->assertOk()->assertJsonPath('data.plan.commission_label', '8 %');

        $payment = $this->buyAndPay($event);
        $split = PaymentSplit::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame(PaymentSplit::commission($payment->amount, 800), $split->platform_amount);

        // Suivi et annulation des frais par l'administrateur
        $premium = $this->draft(Plan::PREMIUM);
        $this->actingAs($this->admin)->getJson('/api/v1/admin/plan-charges?status=PENDING')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.event.uuid', $premium->uuid)
            ->assertJsonPath('data.0.organizer.company_name', $this->organizer->organizerProfile->company_name);

        $charge = PlanCharge::query()->where('event_id', $premium->id)->firstOrFail();
        $this->postJson("/api/v1/admin/plan-charges/{$charge->uuid}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->assertSame(Plan::STANDARD, $premium->refresh()->plan->code);

        // Un organisateur n'accède pas aux frais des autres
        $this->actingAs($this->organizer)->getJson('/api/v1/admin/plan-charges')->assertForbidden();
    }

    public function test_arrondi_de_la_commission(): void
    {
        $this->assertSame(0, PaymentSplit::commission(9, 500));      // 0,45 → 0
        $this->assertSame(1, PaymentSplit::commission(10, 500));     // 0,5 → 1
        $this->assertSame(14_250_00, PaymentSplit::commission(285_000_00, 500));
    }
}
