<?php

namespace App\Services\Payment\Gateways;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Payment\Contracts\PaymentGatewayInterface;
use App\Services\Payment\Data\GatewayStatus;
use App\Services\Payment\Data\InitiatedPayment;
use App\Services\Payment\Data\VerifiedNotification;
use App\Services\Payment\Exceptions\GatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Adaptateur CinetPay, API Checkout v2 (api-checkout.cinetpay.com).
 *
 * À vérifier sur la documentation du compte marchand avant la mise en production :
 * noms des champs, codes de réponse et ordre de concaténation du jeton x-token.
 * CinetPay publie aussi une API plus récente (v1, api.cinetpay.net, jeton de notification) :
 * en changer ne toucherait que cette classe.
 *
 * Sécurité : la notification n'est qu'un signal. Même signée, elle déclenche seulement
 * une vérification serveur à serveur (fetchStatus) ; c'est cette réponse qui fait foi.
 */
class CinetPayGateway implements PaymentGatewayInterface
{
    /** Champs de la notification, dans l'ordre de calcul du jeton HMAC (x-token). */
    private const NOTIFICATION_FIELDS = [
        'cpm_site_id', 'cpm_trans_id', 'cpm_trans_date', 'cpm_amount', 'cpm_currency',
        'signature', 'payment_method', 'cel_phone_num', 'cpm_phone_prefixe', 'cpm_language',
        'cpm_version', 'cpm_payment_config', 'cpm_page_action', 'cpm_custom', 'cpm_designation',
        'cpm_error_message',
    ];

    /** Statuts CinetPay considérés comme un échec définitif. */
    private const FAILED_STATUSES = ['REFUSED', 'CANCELED', 'CANCELLED', 'FAILED'];

    /**
     * @param  array{base_url: string, api_key: ?string, site_id: ?string, secret_key: ?string, timeout: int}  $config
     * @param  array{notify_url: string, return_url: string}  $urls
     */
    public function __construct(
        private readonly array $config,
        private readonly array $urls,
    ) {}

    public function name(): string
    {
        return 'cinetpay';
    }

    public function initiate(Payment $payment, Order $order): InitiatedPayment
    {
        $method = PaymentMethod::query()->where('code', $payment->method_code)->firstOrFail();
        $user = $order->user;
        [$firstName, $lastName] = $this->splitName($user->name);

        $body = [
            ...$this->credentials(),
            'transaction_id' => $payment->transaction_id,
            'amount' => $this->toMajorUnits($payment->amount),
            'currency' => $payment->currency->value,
            'description' => 'Commande '.$order->reference,
            'notify_url' => $this->urls['notify_url'],
            'return_url' => str_replace('{order}', $order->uuid, $this->urls['return_url']),
            'channels' => $method->channel,
            'lang' => 'fr',
            'metadata' => $order->reference,
            'customer_id' => $user->uuid,
            'customer_name' => $firstName,
            'customer_surname' => $lastName,
            'customer_email' => $user->email,
            'customer_phone_number' => $user->phone ?? '',
            // Champs exigés par CinetPay pour le paiement par carte
            'customer_address' => 'Kinshasa',
            'customer_city' => 'Kinshasa',
            'customer_country' => 'CD',
            'customer_state' => 'CD',
            'customer_zip_code' => '00000',
        ];

        $response = $this->post('/v2/payment', $body);

        $url = data_get($response, 'data.payment_url');
        if ((string) data_get($response, 'code') !== '201' || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new GatewayException('CinetPay init refusé : '.data_get($response, 'code').' '.data_get($response, 'message'));
        }

        return new InitiatedPayment($url);
    }

    public function verifyNotification(Request $request): VerifiedNotification
    {
        $transactionId = $request->input('cpm_trans_id');
        $transactionId = is_string($transactionId) && $transactionId !== '' ? $transactionId : null;

        $secret = (string) ($this->config['secret_key'] ?? '');
        $token = $request->header('x-token');

        if ($secret === '' || ! is_string($token) || $token === '') {
            return VerifiedNotification::invalid($transactionId);
        }

        $data = '';
        foreach (self::NOTIFICATION_FIELDS as $field) {
            $value = $request->input($field);
            $data .= is_scalar($value) ? (string) $value : '';
        }

        $expected = hash_hmac('sha256', $data, $secret);

        // Comparaison en temps constant, et la notification doit viser notre site
        $valid = hash_equals($expected, strtolower($token))
            && hash_equals((string) $this->config['site_id'], (string) $request->input('cpm_site_id'));

        return new VerifiedNotification($valid, $transactionId);
    }

    public function fetchStatus(Payment $payment): GatewayStatus
    {
        $response = $this->post('/v2/payment/check', [
            ...$this->credentials(),
            'transaction_id' => $payment->transaction_id,
        ]);

        $code = (string) data_get($response, 'code');
        $status = strtoupper((string) data_get($response, 'data.status'));

        if ($code !== '00' || $status === '') {
            // 627 : transaction annulée ; tout autre code (662 : en attente du client…) reste en attente
            return $code === '627'
                ? new GatewayStatus(PaymentStatus::Failed, 'CODE_627')
                : GatewayStatus::pending($status !== '' ? $status : 'CODE_'.$code);
        }

        if ($status === 'ACCEPTED') {
            return new GatewayStatus(
                outcome: PaymentStatus::Succeeded,
                rawStatus: $status,
                amount: $this->toMinorUnits(data_get($response, 'data.amount')),
                currency: is_string($c = data_get($response, 'data.currency')) ? strtoupper($c) : null,
                payerPhone: is_string($p = data_get($response, 'data.phone_number')) ? $p : null,
                operatorReference: is_scalar($o = data_get($response, 'data.operator_id')) ? (string) $o : null,
            );
        }

        if (in_array($status, self::FAILED_STATUSES, true)) {
            return new GatewayStatus(PaymentStatus::Failed, $status);
        }

        return GatewayStatus::pending($status);
    }

    public function refund(Payment $payment): void
    {
        throw new GatewayException('Le remboursement CinetPay se fait depuis le back-office marchand, pas par API.');
    }

    /** @return array{apikey: string, site_id: string} */
    private function credentials(): array
    {
        $apiKey = (string) ($this->config['api_key'] ?? '');
        $siteId = (string) ($this->config['site_id'] ?? '');

        if ($apiKey === '' || $siteId === '') {
            throw new GatewayException('Identifiants CinetPay absents (CINETPAY_API_KEY, CINETPAY_SITE_ID).');
        }

        return ['apikey' => $apiKey, 'site_id' => $siteId];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        try {
            $response = $this->http()->post($path, $body);
        } catch (ConnectionException $e) {
            throw new GatewayException('CinetPay injoignable : '.$e->getMessage(), previous: $e);
        }

        // CinetPay répond parfois en 4xx avec un corps JSON exploitable (code + message)
        $json = $response->json();
        if (! is_array($json)) {
            throw new GatewayException('Réponse CinetPay illisible (HTTP '.$response->status().').');
        }

        return $json;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->config['base_url'], '/'))
            ->acceptJson()
            ->asJson()
            ->timeout($this->config['timeout'])
            ->connectTimeout(5);
    }

    /** CinetPay attend un montant entier en unités principales (francs, dollars). */
    private function toMajorUnits(int $minor): int
    {
        if ($minor % 100 !== 0) {
            throw new GatewayException('CinetPay n’accepte que des montants entiers.');
        }

        return intdiv($minor, 100);
    }

    private function toMinorUnits(mixed $amount): ?int
    {
        $amount = is_scalar($amount) ? trim((string) $amount) : '';
        if (! preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $amount, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [Str::limit($parts[0] ?? 'Client', 60, ''), Str::limit($parts[1] ?? ($parts[0] ?? 'Client'), 60, '')];
    }
}
