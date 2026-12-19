<?php

namespace Tests\Feature\Payment;

use App\Enums\Role;
use App\Events\PaymentSucceeded;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentMethod;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\Gateways\FakeGateway;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use BuildsOrders;

    private User $client;

    private TicketType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.default' => 'fake']);
        $this->seed(PaymentMethodSeeder::class);

        $this->client = $this->userWithRole(Role::Client);
        $this->type = $this->eventOnSale(['price' => 2_000_00, 'quantity_total' => 10]);
    }

    private function pay(Order $order, string $method = 'ORANGE_MONEY', ?string $key = null): TestResponse
    {
        return $this->actingAs($this->client)->postJson(
            "/api/v1/orders/{$order->uuid}/payments",
            ['method' => $method],
            ['Idempotency-Key' => $key ?? (string) Str::uuid()],
        );
    }

    private function paymentOf(TestResponse $response): Payment
    {
        return Payment::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();
    }

    private function fake(): FakeGateway
    {
        return app(GatewayRegistry::class)->get('fake');
    }

    private function notify(Payment $payment, ?string $signature = null): TestResponse
    {
        return $this->postJson('/api/v1/webhooks/fake', ['transaction_id' => $payment->transaction_id], [
            'X-Fake-Signature' => $signature ?? FakeGateway::sign($payment->transaction_id),
        ]);
    }

    public function test_moyens_de_paiement_selon_la_devise(): void
    {
        $cdf = $this->getJson('/api/v1/payment-methods?currency=CDF')->assertOk();

        // CinetPay RDC n'encaisse qu'en CDF : tous les moyens débitent en CDF, sans conversion
        $this->assertSame(['ORANGE_MONEY', 'AIRTEL_MONEY', 'MPESA', 'AFRICELL', 'VISA', 'MASTERCARD'], $cdf->json('data.*.code'));
        $this->assertSame(['CDF'], array_values(array_unique($cdf->json('data.*.charge_currency'))));
        $cdf->assertJsonPath('meta.conversion', null);

        // Sans taux de change, une commande en USD ne peut pas être payée
        $this->getJson('/api/v1/payment-methods?currency=USD')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/payment-methods?currency=EUR')->assertUnprocessable();
    }

    public function test_initialisation_idempotente(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $key = (string) Str::uuid();

        $first = $this->pay($order, key: $key)
            ->assertCreated()
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.amount', 4_000_00);
        $this->assertStringContainsString('/paiement/simulateur?transaction=EVS', $first->json('data.payment_url'));

        $this->pay($order, key: $key)->assertOk()->assertJsonPath('data.uuid', $first->json('data.uuid'));
        $this->assertSame(1, Payment::query()->count());

        // Même clé pour une autre opération : refusé
        $this->pay($order, 'AIRTEL_MONEY', $key)->assertConflict();
    }

    public function test_cle_d_idempotence_obligatoire(): void
    {
        $order = $this->orderFor($this->client, $this->type);

        $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'ORANGE_MONEY'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
    }

    public function test_moyen_incompatible_avec_la_devise(): void
    {
        // Moyen limité à l'USD alors que la passerelle n'encaisse qu'en CDF : rien ne peut être débité
        config(['payments.gateways.fake.charge_currencies' => ['CDF']]);
        PaymentMethod::query()->where('code', 'VISA')->update(['currencies' => json_encode(['USD'])]);
        $order = $this->orderFor($this->client, $this->type);

        $this->pay($order, 'VISA')->assertUnprocessable()->assertJsonValidationErrors('method');
        $this->pay($order, 'MPESA')->assertCreated();
    }

    public function test_commande_expiree_non_payable(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $this->travel(16)->minutes();

        $this->pay($order)->assertConflict();
    }

    public function test_notification_a_signature_invalide_rejetee_et_journalisee(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $payment = $this->paymentOf($this->pay($order));
        $this->fake()->simulate($payment, true);

        $this->notify($payment, str_repeat('0', 64))->assertUnauthorized();

        $this->assertSame('PENDING', $payment->refresh()->status->value);
        $this->assertSame('PENDING', $order->refresh()->status->value);
        $this->assertDatabaseHas('payment_events', [
            'gateway' => 'fake',
            'signature_valid' => false,
            'processing_result' => 'invalid_signature',
        ]);
    }

    public function test_paiement_confirme_par_verification_serveur(): void
    {
        Event::fake([PaymentSucceeded::class]);
        $order = $this->orderFor($this->client, $this->type, 2);
        $payment = $this->paymentOf($this->pay($order));

        // Notification authentique mais l'agrégateur dit « en attente » : rien n'est payé
        $this->notify($payment)->assertOk();
        $this->assertSame('PENDING', $order->refresh()->status->value);

        $this->fake()->simulate($payment, true);
        $this->notify($payment)->assertOk();

        $this->assertSame('SUCCEEDED', $payment->refresh()->status->value);
        $this->assertSame('PAID', $order->refresh()->status->value);
        $this->assertNotNull($order->paid_at);
        $this->type->refresh();
        $this->assertSame([2, 0], [$this->type->quantity_sold, $this->type->quantity_reserved]);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);

        // Rejeu : aucun effet
        $this->notify($payment)->assertOk();
        $this->assertSame(2, $this->type->refresh()->quantity_sold);
        Event::assertDispatchedTimes(PaymentSucceeded::class, 1);
        $this->assertSame('already_final', PaymentEvent::query()->latest('id')->value('processing_result'));
    }

    public function test_montant_different_met_le_paiement_en_litige(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $payment = $this->paymentOf($this->pay($order));
        $this->fake()->simulate($payment, true, amount: 100);

        $this->notify($payment)->assertOk();

        $this->assertSame('DISPUTED', $payment->refresh()->status->value);
        $this->assertSame('PENDING', $order->refresh()->status->value);
        $this->assertSame(0, $this->type->refresh()->quantity_sold);
    }

    public function test_paiement_refuse_puis_nouvelle_tentative(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $first = $this->paymentOf($this->pay($order));
        $this->fake()->simulate($first, false);
        $this->notify($first)->assertOk();

        $this->assertSame('FAILED', $first->refresh()->status->value);
        $this->assertSame('PENDING', $order->refresh()->status->value);

        $second = $this->paymentOf($this->pay($order, 'AIRTEL_MONEY')->assertCreated());
        $this->fake()->simulate($second, true);
        $this->notify($second)->assertOk();

        $this->assertSame('PAID', $order->refresh()->status->value);
    }

    public function test_paiement_tardif_apres_expiration(): void
    {
        // Places encore libres : la commande est régularisée
        $order = $this->orderFor($this->client, $this->type, 2);
        $payment = $this->paymentOf($this->pay($order));
        $this->travel(30)->minutes();
        $this->artisan('orders:expire');
        $this->assertSame('EXPIRED', $order->refresh()->status->value);

        $this->fake()->simulate($payment, true);
        $this->notify($payment)->assertOk();
        $this->assertSame('PAID', $order->refresh()->status->value);
        $this->assertSame([2, 0], [$this->type->refresh()->quantity_sold, $this->type->quantity_reserved]);

        // Plus de places : litige, à rembourser
        $other = $this->eventOnSale(['quantity_total' => 2, 'max_per_order' => 2]);
        $late = $this->orderFor($this->client, $other, 2);
        $latePayment = $this->paymentOf($this->pay($late));
        $this->travel(30)->minutes();
        $this->artisan('orders:expire');
        $other->forceFill(['quantity_sold' => 2])->save();

        $this->fake()->simulate($latePayment, true);
        $this->notify($latePayment)->assertOk();
        $this->assertSame('DISPUTED', $latePayment->refresh()->status->value);
        $this->assertSame('EXPIRED', $late->refresh()->status->value);
    }

    public function test_paiement_en_cours_retarde_l_expiration(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $this->pay($order)->assertCreated();

        $this->travel(16)->minutes();
        $this->artisan('orders:expire');
        $this->assertSame('PENDING', $order->refresh()->status->value);

        $this->travel(10)->minutes();
        $this->artisan('orders:expire');
        $this->assertSame('EXPIRED', $order->refresh()->status->value);
    }

    public function test_notification_perdue_rattrapee_par_le_polling(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $payment = $this->paymentOf($this->pay($order));
        $this->fake()->simulate($payment, true);

        $this->travel(2)->minutes();
        $this->artisan('payments:poll')->assertSuccessful();

        $this->assertSame('PAID', $order->refresh()->status->value);
    }

    public function test_page_de_retour_reverifie_le_paiement(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $payment = $this->paymentOf($this->pay($order));
        $this->fake()->simulate($payment, true);

        $this->getJson("/api/v1/payments/{$payment->uuid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'SUCCEEDED')
            ->assertJsonPath('data.payment_url', null);
    }

    public function test_paiement_d_autrui_invisible(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $payment = $this->paymentOf($this->pay($order));
        $intrus = $this->userWithRole(Role::Client);

        $this->actingAs($intrus)->getJson("/api/v1/payments/{$payment->uuid}")->assertNotFound();
        $this->actingAs($intrus)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'ORANGE_MONEY'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertNotFound();
        $this->actingAs($intrus)->postJson("/api/v1/dev/fake-gateway/{$payment->transaction_id}", ['outcome' => 'accept'])
            ->assertNotFound();
    }

    public function test_simulateur_de_la_passerelle_factice(): void
    {
        $order = $this->orderFor($this->client, $this->type);
        $payment = $this->paymentOf($this->pay($order));

        $this->getJson("/api/v1/dev/fake-gateway/{$payment->transaction_id}")
            ->assertOk()
            ->assertJsonPath('data.reference', $order->reference);

        $this->postJson("/api/v1/dev/fake-gateway/{$payment->transaction_id}", ['outcome' => 'accept'])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUCCEEDED');

        $this->assertSame('PAID', $order->refresh()->status->value);
    }

    public function test_remboursement_reserve_a_l_administrateur(): void
    {
        $order = $this->orderFor($this->client, $this->type, 2);
        $payment = $this->paymentOf($this->pay($order));
        $this->fake()->simulate($payment, true);
        $this->notify($payment);

        $this->actingAs($this->client)->postJson("/api/v1/admin/payments/{$payment->uuid}/refund")->assertForbidden();

        $admin = $this->enableMfa($this->userWithRole(Role::Admin));
        $this->actingAs($admin)->postJson("/api/v1/admin/payments/{$payment->uuid}/refund")
            ->assertOk()
            ->assertJsonPath('data.status', 'REFUNDED');

        $this->assertSame('REFUNDED', $order->refresh()->status->value);
        $this->assertSame(0, $this->type->refresh()->quantity_sold);

        $this->actingAs($admin)->postJson("/api/v1/admin/payments/{$payment->uuid}/refund")->assertConflict();
    }
}
