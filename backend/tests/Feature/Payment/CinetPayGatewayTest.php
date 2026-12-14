<?php

namespace Tests\Feature\Payment;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Adaptateur CinetPay contre une API simulée (Http::fake) : aucun appel réseau réel.
 */
class CinetPayGatewayTest extends TestCase
{
    use BuildsOrders;

    private const SECRET = 'secret-de-test';

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.default' => 'cinetpay',
            'payments.notify_url' => 'https://exemple.test/api/v1/webhooks/cinetpay',
            'payments.gateways.cinetpay.api_key' => 'cle-api',
            'payments.gateways.cinetpay.site_id' => '123456',
            'payments.gateways.cinetpay.secret_key' => self::SECRET,
        ]);
        $this->seed(PaymentMethodSeeder::class);
        $this->client = $this->userWithRole(Role::Client);
    }

    private function initiatedPayment(int $price = 2_000_00): Payment
    {
        Http::fake(['*/v2/payment' => Http::response([
            'code' => '201',
            'message' => 'CREATED',
            'data' => ['payment_token' => 'tok', 'payment_url' => 'https://checkout.cinetpay.com/payment/tok'],
        ])]);

        $order = $this->orderFor($this->client, $this->eventOnSale(['price' => $price]), 1);
        $uuid = $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'MPESA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('data.payment_url', 'https://checkout.cinetpay.com/payment/tok')
            ->json('data.uuid');

        return Payment::query()->where('uuid', $uuid)->firstOrFail();
    }

    /** @return array<string, string> */
    private function notification(Payment $payment, array $overrides = []): array
    {
        return [
            'cpm_site_id' => '123456',
            'cpm_trans_id' => $payment->transaction_id,
            'cpm_trans_date' => '2026-12-14 10:00:00',
            'cpm_amount' => '2000',
            'cpm_currency' => 'CDF',
            'signature' => 'sig',
            'payment_method' => 'MPESA',
            'cel_phone_num' => '812345678',
            'cpm_phone_prefixe' => '243',
            'cpm_language' => 'fr',
            'cpm_version' => 'V4',
            'cpm_payment_config' => 'SINGLE',
            'cpm_page_action' => 'PAYMENT',
            'cpm_custom' => '',
            'cpm_designation' => '',
            'cpm_error_message' => 'SUCCES',
            ...$overrides,
        ];
    }

    private function token(array $fields): string
    {
        return hash_hmac('sha256', implode('', $fields), self::SECRET);
    }

    public function test_initialisation_envoie_un_montant_entier_et_le_canal(): void
    {
        $payment = $this->initiatedPayment();

        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/v2/payment')
            && $request['amount'] === 2000
            && $request['currency'] === 'CDF'
            && $request['channels'] === 'MOBILE_MONEY'
            && $request['transaction_id'] === $payment->transaction_id
            && $request['site_id'] === '123456'
            && $request['notify_url'] === 'https://exemple.test/api/v1/webhooks/cinetpay');

        $this->assertSame('PENDING', $payment->status->value);
    }

    public function test_echec_de_l_agregateur_renvoie_502(): void
    {
        Http::fake(['*/v2/payment' => Http::response(['code' => '608', 'message' => 'MINIMUM_REQUIRED_FIELDS'], 400)]);
        $order = $this->orderFor($this->client, $this->eventOnSale(), 1);

        $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'MPESA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(502);

        $this->assertSame('FAILED', Payment::query()->sole()->status->value);
    }

    public function test_notification_signee_puis_verification_acceptee(): void
    {
        $payment = $this->initiatedPayment();
        $fields = $this->notification($payment);

        Http::fake(['*/v2/payment/check' => Http::response([
            'code' => '00',
            'message' => 'SUCCES',
            'data' => ['amount' => '2000', 'currency' => 'CDF', 'status' => 'ACCEPTED', 'payment_method' => 'MPESA', 'operator_id' => 'MP123'],
        ])]);

        $this->post('/api/v1/webhooks/cinetpay', $fields, ['x-token' => $this->token($fields)])->assertOk();

        $payment->refresh();
        $this->assertSame('SUCCEEDED', $payment->status->value);
        $this->assertSame('MP123', $payment->operator_reference);
        $this->assertSame('PAID', $payment->order->status->value);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v2/payment/check')
            && $r['transaction_id'] === $payment->transaction_id);

        // Le numéro du payeur est masqué dans le journal
        $this->assertSame('••••78', $payment->events()->sole()->payload['cel_phone_num']);
    }

    public function test_notification_falsifiee_rejetee_sans_appel_a_l_agregateur(): void
    {
        $payment = $this->initiatedPayment();
        $fields = $this->notification($payment);
        $token = $this->token($fields);

        // Montant modifié après signature
        $this->post('/api/v1/webhooks/cinetpay', [...$fields, 'cpm_amount' => '1'], ['x-token' => $token])->assertUnauthorized();
        // Signature absente
        $this->post('/api/v1/webhooks/cinetpay', $fields)->assertUnauthorized();
        // Autre site marchand
        $other = $this->notification($payment, ['cpm_site_id' => '999']);
        $this->post('/api/v1/webhooks/cinetpay', $other, ['x-token' => $this->token($other)])->assertUnauthorized();

        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/check'));
        $this->assertSame('PENDING', $payment->refresh()->status->value);
    }

    public function test_statuts_refuse_et_en_attente(): void
    {
        $payment = $this->initiatedPayment();
        $fields = $this->notification($payment);

        Http::fake(['*/v2/payment/check' => Http::sequence()
            ->push(['code' => '662', 'message' => 'WAITING_CUSTOMER_PAYMENT', 'data' => []])
            ->push(['code' => '00', 'data' => ['amount' => '2000', 'currency' => 'CDF', 'status' => 'REFUSED']]),
        ]);

        $this->post('/api/v1/webhooks/cinetpay', $fields, ['x-token' => $this->token($fields)])->assertOk();
        $this->assertSame('PENDING', $payment->refresh()->status->value);

        $this->post('/api/v1/webhooks/cinetpay', $fields, ['x-token' => $this->token($fields)])->assertOk();
        $this->assertSame('FAILED', $payment->refresh()->status->value);
        $this->assertSame('REFUSED', $payment->gateway_status);
    }

    public function test_montant_rapporte_different_mis_en_litige(): void
    {
        $payment = $this->initiatedPayment();
        $fields = $this->notification($payment);

        Http::fake(['*/v2/payment/check' => Http::response([
            'code' => '00', 'data' => ['amount' => '20', 'currency' => 'CDF', 'status' => 'ACCEPTED'],
        ])]);

        $this->post('/api/v1/webhooks/cinetpay', $fields, ['x-token' => $this->token($fields)])->assertOk();

        $this->assertSame('DISPUTED', $payment->refresh()->status->value);
        $this->assertSame('PENDING', $payment->order->status->value);
    }

    public function test_montant_non_entier_refuse_par_l_adaptateur(): void
    {
        Http::fake();
        $order = $this->orderFor($this->client, $this->eventOnSale(['price' => 1_050]), 1);

        $this->actingAs($this->client)
            ->postJson("/api/v1/orders/{$order->uuid}/payments", ['method' => 'MPESA'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(502);

        Http::assertNothingSent();
    }

    public function test_ping_get_de_l_url_de_notification(): void
    {
        $this->getJson('/api/v1/webhooks/cinetpay')->assertOk();
        $this->getJson('/api/v1/webhooks/inconnu')->assertNotFound();
    }
}
