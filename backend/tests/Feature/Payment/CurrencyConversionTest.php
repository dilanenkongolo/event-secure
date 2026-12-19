<?php

namespace Tests\Feature\Payment;

use App\Enums\Currency;
use App\Enums\Role;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\Payment;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Payment\CurrencyConverter;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\Gateways\FakeGateway;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * CinetPay RDC n'encaisse qu'en CDF : une commande en USD est débitée en CDF au taux du jour.
 */
class CurrencyConversionTest extends TestCase
{
    use BuildsOrders;

    private User $client;

    private TicketType $usd;

    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.default' => 'fake', 'payments.gateways.fake.charge_currencies' => ['CDF']]);
        $this->seed(PaymentMethodSeeder::class);

        $this->client = $this->userWithRole(Role::Client);
        $this->usd = TicketType::factory()->usd(25_00)
            ->for($this->eventOnSale()->event)
            ->create(['name' => 'VIP', 'quantity_total' => 50]);
    }

    private function rate(string $value, ?string $at = null): ExchangeRate
    {
        $rate = (new ExchangeRate)->forceFill([
            'base' => Currency::USD,
            'quote' => Currency::CDF,
            'rate_scaled' => ExchangeRate::parse($value),
            'source' => 'seed',
            'effective_at' => $at ?? now(),
        ]);
        $rate->save();

        return $rate;
    }

    private function pay(Order $order, string $method = 'ORANGE_MONEY'): TestResponse
    {
        return $this->actingAs($this->client)->postJson(
            "/api/v1/orders/{$order->uuid}/payments",
            ['method' => $method],
            ['Idempotency-Key' => (string) Str::uuid()],
        );
    }

    private function fake(): FakeGateway
    {
        return app(GatewayRegistry::class)->get('fake');
    }

    private function notify(Payment $payment): void
    {
        $this->postJson('/api/v1/webhooks/fake', ['transaction_id' => $payment->transaction_id], [
            'X-Fake-Signature' => FakeGateway::sign($payment->transaction_id),
        ])->assertOk();
    }

    public function test_conversion_en_entiers_arrondie_au_dessus_au_multiple_de_5_cdf(): void
    {
        $converter = app(CurrencyConverter::class);

        // 25,00 USD × 2850 = 71 250 CDF, déjà multiple de 5
        $this->assertSame(71_250_00, $converter->convert(25_00, ExchangeRate::parse('2850'), Currency::CDF));
        // 10,01 USD × 2850,5 = 28 533,505 CDF → 28 535 CDF (jamais en dessous du prix)
        $this->assertSame(28_535_00, $converter->convert(10_01, ExchangeRate::parse('2850,5'), Currency::CDF));

        $this->assertSame(28_505_000, ExchangeRate::parse('2850.5'));
        $this->assertSame('2850.5', ExchangeRate::format(28_505_000));
        $this->assertNull(ExchangeRate::parse('2.85e3'));
        $this->assertNull(ExchangeRate::parse('-2850'));
    }

    public function test_commande_en_usd_debitee_en_cdf_au_taux_fige(): void
    {
        $this->rate('2850');
        $order = $this->orderFor($this->client, $this->usd, 2); // 50,00 USD

        $this->getJson('/api/v1/payment-methods?currency=USD&amount=5000')
            ->assertOk()
            ->assertJsonPath('data.0.charge_currency', 'CDF')
            ->assertJsonPath('meta.conversion.from', 'USD')
            ->assertJsonPath('meta.conversion.to', 'CDF')
            ->assertJsonPath('meta.conversion.rate', '2850')
            ->assertJsonPath('meta.conversion.amount', 142_500_00);

        $response = $this->pay($order)
            ->assertCreated()
            ->assertJsonPath('data.amount', 142_500_00)
            ->assertJsonPath('data.currency', 'CDF')
            ->assertJsonPath('data.order_amount', 50_00)
            ->assertJsonPath('data.order_currency', 'USD')
            ->assertJsonPath('data.exchange_rate', '2850');

        $payment = Payment::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();

        // Un nouveau taux ne change pas une tentative déjà lancée
        $this->rate('2900');
        $this->fake()->simulate($payment, true);
        $this->notify($payment);

        $this->assertSame('SUCCEEDED', $payment->refresh()->status->value);
        $this->assertSame(142_500_00, $payment->amount);
        $this->assertSame('PAID', $order->refresh()->status->value);
        $this->assertSame(50_00, $order->total_amount); // la commande reste en USD
    }

    public function test_encaissement_en_usd_au_lieu_du_montant_converti_mis_en_litige(): void
    {
        $this->rate('2850');
        $order = $this->orderFor($this->client, $this->usd, 1);
        $payment = Payment::query()->where('uuid', $this->pay($order)->json('data.uuid'))->firstOrFail();

        // L'agrégateur confirme 25 USD au lieu de 71 250 CDF : aucun billet
        $this->fake()->simulate($payment, true, 25_00, 'USD');
        $this->notify($payment);

        $this->assertSame('DISPUTED', $payment->refresh()->status->value);
        $this->assertSame('PENDING', $order->refresh()->status->value);
    }

    public function test_sans_taux_ou_taux_perime_paiement_usd_refuse(): void
    {
        $order = $this->orderFor($this->client, $this->usd, 1);
        $this->pay($order)->assertUnprocessable()->assertJsonValidationErrors('method');

        $this->rate('2850', now()->subHours(49)->toIso8601String());
        $this->pay($order)->assertUnprocessable();
        $this->getJson('/api/v1/payment-methods?currency=USD')->assertJsonCount(0, 'data');

        $this->rate('2850');
        $this->pay($order)->assertCreated();
    }

    public function test_commande_en_cdf_sans_conversion(): void
    {
        $order = $this->orderFor($this->client, $this->eventOnSale(['price' => 5_000_00]), 1);

        $this->pay($order)
            ->assertCreated()
            ->assertJsonPath('data.amount', 5_000_00)
            ->assertJsonPath('data.currency', 'CDF')
            ->assertJsonPath('data.exchange_rate', null);
    }

    public function test_la_base_refuse_un_paiement_converti_sans_taux(): void
    {
        $this->rate('2850');
        $order = $this->orderFor($this->client, $this->usd, 1);
        $payment = Payment::query()->where('uuid', $this->pay($order)->json('data.uuid'))->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('payments')->where('id', $payment->id)->update(['exchange_rate_id' => null, 'exchange_rate_scaled' => null]);
    }

    public function test_administration_du_taux(): void
    {
        $url = '/api/v1/admin/exchange-rates';
        $this->actingAs($this->client)->postJson($url, ['rate' => '2850'])->assertForbidden();

        $admin = $this->enableMfa($this->userWithRole(Role::Admin));
        $this->actingAs($admin);

        $this->postJson($url, ['rate' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('rate');
        $this->postJson($url, ['rate' => '28'])->assertUnprocessable()->assertJsonValidationErrors('rate');

        $this->postJson($url, ['rate' => '2850,25'])
            ->assertCreated()
            ->assertJsonPath('data.rate', '2850.25')
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.author', $admin->name);

        // Écart > 10 % : confirmation exigée (erreur de frappe 28 500 au lieu de 2 850)
        $this->postJson($url, ['rate' => '28500'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson($url, ['rate' => '3300', 'confirm' => true])->assertCreated();

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('meta.current.rate', '3300')
            ->assertJsonCount(2, 'data');
    }

    public function test_commande_artisan(): void
    {
        $this->artisan('rates:set', ['rate' => '2850'])->assertSuccessful();
        $this->artisan('rates:set', ['rate' => '5000'])->assertFailed();
        $this->artisan('rates:set', ['rate' => '5000', '--force' => true])->assertSuccessful();

        $this->assertSame('5000', app(CurrencyConverter::class)->current(Currency::USD, Currency::CDF)?->display());
    }
}
