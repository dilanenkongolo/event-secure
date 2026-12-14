<?php

namespace App\Services\Payment;

use App\Services\Payment\Contracts\PaymentGatewayInterface;
use App\Services\Payment\Gateways\CinetPayGateway;
use App\Services\Payment\Gateways\FakeGateway;
use Illuminate\Contracts\Foundation\Application;
use InvalidArgumentException;

/**
 * Choisit l'adaptateur selon la configuration. La passerelle factice n'existe pas en production.
 */
class GatewayRegistry
{
    /** @var array<string, PaymentGatewayInterface> */
    private array $resolved = [];

    public function __construct(private readonly Application $app) {}

    /** Passerelle des nouveaux paiements. */
    public function default(): PaymentGatewayInterface
    {
        return $this->get((string) config('payments.default'));
    }

    public function has(string $name): bool
    {
        return in_array($name, $this->available(), true);
    }

    /** @return list<string> */
    public function available(): array
    {
        return $this->app->isProduction() ? ['cinetpay'] : ['cinetpay', 'fake'];
    }

    public function get(string $name): PaymentGatewayInterface
    {
        if (! $this->has($name)) {
            throw new InvalidArgumentException("Passerelle de paiement inconnue ou interdite : {$name}");
        }

        return $this->resolved[$name] ??= match ($name) {
            'cinetpay' => new CinetPayGateway(config('payments.gateways.cinetpay'), [
                'notify_url' => config('payments.notify_url') ?: url('/api/v1/webhooks/cinetpay'),
                'return_url' => (string) config('payments.return_url'),
            ]),
            'fake' => new FakeGateway((string) config('payments.gateways.fake.checkout_url')),
        };
    }
}
