<?php

namespace Tests\Feature\Billing;

use App\Enums\Currency;
use App\Enums\Role;
use App\Models\Event;
use App\Models\ExchangeRate;
use App\Models\PaymentEvent;
use App\Models\Plan;
use App\Models\PlanCharge;
use App\Models\PlanChargePayment;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Billing\PlanService;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\Gateways\FakeGateway;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlanChargePaymentTest extends TestCase
{
    private User $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        // Comme CinetPay RDC : encaissement en CDF uniquement, frais en USD convertis
        config(['payments.default' => 'fake', 'payments.gateways.fake.charge_currencies' => ['CDF']]);
        $this->seed(PaymentMethodSeeder::class);
        (new ExchangeRate)->forceFill([
            'base' => Currency::USD, 'quote' => Currency::CDF,
            'rate_scaled' => ExchangeRate::parse('2850'), 'source' => 'seed', 'effective_at' => now(),
        ])->save();

        $this->organizer = $this->approvedOrganizer();
    }

    /** Brouillon Premium avec son frais de 50 $ en attente. */
    private function premiumCharge(): PlanCharge
    {
        $event = Event::factory()->for($this->organizer->organizerProfile, 'organizer')->create();
        TicketType::factory()->for($event)->create();
        app(PlanService::class)->assign($event, Plan::PREMIUM);

        return PlanCharge::query()->where('event_id', $event->id)->firstOrFail();
    }

    private function pay(PlanCharge $charge, ?string $key = null, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->organizer)->postJson(
            "/api/v1/organizer/billing/charges/{$charge->uuid}/payments",
            ['method' => 'ORANGE_MONEY'],
            ['Idempotency-Key' => $key ?? (string) Str::uuid()],
        );
    }

    private function paymentOf(TestResponse $response): PlanChargePayment
    {
        return PlanChargePayment::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
    }

    private function fake(): FakeGateway
    {
        return app(GatewayRegistry::class)->get('fake');
    }

    private function notify(PlanChargePayment $payment): TestResponse
    {
        return $this->postJson('/api/v1/webhooks/fake', ['transaction_id' => $payment->transaction_id], [
            'X-Fake-Signature' => FakeGateway::sign($payment->transaction_id),
        ]);
    }

    public function test_frais_premium_paye_en_ligne_converti_en_cdf_puis_publication(): void
    {
        $charge = $this->premiumCharge();
        $key = (string) Str::uuid();

        $response = $this->pay($charge, $key)->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.currency', 'CDF')
            ->assertJsonPath('data.amount', 142_500_00)       // 50 $ × 2 850
            ->assertJsonPath('data.charge_amount', 50_00)
            ->assertJsonPath('data.charge_currency', 'USD');
        $this->assertStringContainsString('transaction=EVF', $response->json('data.payment_url'));

        // Double clic : même tentative
        $this->pay($charge, $key)->assertOk()->assertJsonPath('data.uuid', $response->json('data.uuid'));

        $payment = $this->paymentOf($response);
        $this->notify($payment)->assertOk();
        $this->assertSame(PlanCharge::PENDING, $charge->refresh()->status);

        $this->fake()->simulate($payment, true);
        $this->notify($payment)->assertOk();

        $this->assertSame('SUCCEEDED', $payment->refresh()->status->value);
        $charge->refresh();
        $this->assertSame(PlanCharge::PAID, $charge->status);
        $this->assertSame("fake {$payment->transaction_id}", $charge->payment_reference);
        $this->assertNull($charge->marked_paid_by);
        $this->assertSame($payment->id, PaymentEvent::query()->latest('id')->value('plan_charge_payment_id'));

        $this->postJson("/api/v1/organizer/events/{$charge->event->uuid}/publish")->assertOk()->assertJsonPath('data.is_featured', true);

        // Frais réglé : plus de nouvelle tentative
        $this->pay($charge)->assertConflict();
    }

    public function test_abonnement_paye_en_ligne_active_le_mois(): void
    {
        $uuid = $this->actingAs($this->organizer)->postJson('/api/v1/organizer/billing/subscription')->assertCreated()->json('data.uuid');
        $charge = PlanCharge::query()->where('uuid', $uuid)->firstOrFail();

        $payment = $this->paymentOf($this->pay($charge)->assertCreated()->assertJsonPath('data.amount', 570_000_00));
        $this->fake()->simulate($payment, true);
        $this->notify($payment)->assertOk();

        $this->actingAs($this->organizer)->getJson('/api/v1/organizer/billing')->assertOk()
            ->assertJsonPath('data.subscription.active_until', fn ($until) => $until !== null);
    }

    public function test_frais_d_un_autre_organisateur_inaccessible(): void
    {
        $charge = $this->premiumCharge();
        $payment = $this->paymentOf($this->pay($charge)->assertCreated());
        $intrus = $this->approvedOrganizer();

        $this->pay($charge, as: $intrus)->assertNotFound();
        $this->actingAs($intrus)->getJson("/api/v1/organizer/billing/payments/{$payment->uuid}")->assertNotFound();
        $this->actingAs($intrus)->postJson("/api/v1/dev/fake-gateway/{$payment->transaction_id}", ['outcome' => 'accept'])->assertNotFound();
        $this->assertSame(PlanCharge::PENDING, $charge->refresh()->status);
    }

    public function test_montant_different_en_litige_sans_activation(): void
    {
        $charge = $this->premiumCharge();
        $payment = $this->paymentOf($this->pay($charge));

        $this->fake()->simulate($payment, true, amount: 1_000_00);
        $this->notify($payment)->assertOk();

        $this->assertSame('DISPUTED', $payment->refresh()->status->value);
        $this->assertSame(PlanCharge::PENDING, $charge->refresh()->status);
    }

    public function test_frais_deja_valide_par_l_administrateur_paiement_en_litige(): void
    {
        $charge = $this->premiumCharge();
        $payment = $this->paymentOf($this->pay($charge));

        // Entre-temps, l'administrateur a validé un paiement en espèces
        app(PlanService::class)->markPaid($charge, $this->enableMfa($this->userWithRole(Role::Admin)), 'ESPECES');

        $this->fake()->simulate($payment, true);
        $this->notify($payment)->assertOk();

        $this->assertSame('DISPUTED', $payment->refresh()->status->value);
        $this->assertSame('ESPECES', $charge->refresh()->payment_reference);
    }

    public function test_page_de_retour_et_polling_rattrapent_une_notification_perdue(): void
    {
        $charge = $this->premiumCharge();
        $payment = $this->paymentOf($this->pay($charge));

        $this->fake()->simulate($payment, true);

        // Retour du navigateur : revérification serveur à serveur, sans attendre la notification
        $this->actingAs($this->organizer)->getJson("/api/v1/organizer/billing/payments/{$payment->uuid}")->assertOk()
            ->assertJsonPath('data.status', 'SUCCEEDED')
            ->assertJsonPath('data.charge.status', 'PAID')
            ->assertJsonPath('data.payment_url', null);

        // Polling : une autre tentative abandonnée est revérifiée puis close
        $other = $this->premiumCharge();
        $stale = $this->paymentOf($this->pay($other));
        $this->travel(25)->hours();
        $this->artisan('payments:poll')->assertSuccessful();
        $this->assertSame('FAILED', $stale->refresh()->status->value);
        $this->assertSame(PlanCharge::PENDING, $other->refresh()->status);
    }

    public function test_simulateur_de_paiement_des_frais(): void
    {
        $charge = $this->premiumCharge();
        $payment = $this->paymentOf($this->pay($charge));

        $this->getJson("/api/v1/dev/fake-gateway/{$payment->transaction_id}")->assertOk()
            ->assertJsonPath('data.order', null)
            ->assertJsonPath('data.reference', 'Formule Premium')
            ->assertJsonPath('data.return_path', "/organizer?paiement_frais={$payment->uuid}");

        $this->postJson("/api/v1/dev/fake-gateway/{$payment->transaction_id}", ['outcome' => 'accept'])->assertOk()
            ->assertJsonPath('data.status', 'SUCCEEDED');
        $this->assertSame(PlanCharge::PAID, $charge->refresh()->status);
    }
}
