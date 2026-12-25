<?php

namespace App\Http\Controllers\Api\V1\Dev;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PlanCharge;
use App\Models\PlanChargePayment;
use App\Services\Payment\GatewayRegistry;
use App\Services\Payment\Gateways\FakeGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Simulateur de page de paiement, pour le développement sans compte marchand.
 * Inexistant en production (GatewayRegistry n'y connaît pas la passerelle « fake »).
 * La décision est transmise par une vraie notification signée, traitée comme celle de CinetPay.
 * Il sert aux commandes de billets comme aux frais de formule (Premium, abonnement).
 */
class FakeGatewayController extends Controller
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly PaymentService $payments,
    ) {}

    public function show(Request $request, string $transaction): JsonResponse
    {
        $session = $this->find($request, $transaction);
        $payment = $session['payment'];

        return response()->json(['data' => [
            'transaction' => $payment->transaction_id,
            'order' => $session['order'],
            'reference' => $session['reference'],
            'return_path' => $session['return_path'],
            'method' => $payment->method_code,
            'amount' => $payment->amount,
            'currency' => $payment->currency->value,
            'status' => $payment->status->value,
        ]]);
    }

    public function complete(Request $request, string $transaction): JsonResponse
    {
        $session = $this->find($request, $transaction);
        $payment = $session['payment'];

        $data = $request->validate(['outcome' => ['required', 'in:accept,refuse']]);

        if ($payment->status === PaymentStatus::Pending) {
            /** @var FakeGateway $gateway */
            $gateway = $this->gateways->get('fake');
            $gateway->simulate($payment, $data['outcome'] === 'accept');

            $notification = Request::create('/api/v1/webhooks/fake', 'POST', ['transaction_id' => $payment->transaction_id]);
            $notification->headers->set('X-Fake-Signature', FakeGateway::sign($payment->transaction_id));
            $this->payments->handleNotification('fake', $notification);
        }

        return response()->json(['data' => [
            'order' => $session['order'],
            'return_path' => $session['return_path'],
            'status' => $payment->refresh()->status->value,
        ]]);
    }

    /**
     * @return array{payment: Payment|PlanChargePayment, order: ?string, reference: string, return_path: string}
     */
    private function find(Request $request, string $transaction): array
    {
        abort_unless($this->gateways->has('fake'), 404);

        $payment = Payment::query()->where('gateway', 'fake')->where('transaction_id', $transaction)->first();

        if ($payment !== null) {
            $order = Order::query()->whereKey($payment->order_id)->firstOrFail();
            abort_unless($order->isOwnedBy($request->user()), 404);

            return [
                'payment' => $payment,
                'order' => $order->uuid,
                'reference' => $order->reference,
                'return_path' => "/commandes/{$order->uuid}?retour=1",
            ];
        }

        $chargePayment = PlanChargePayment::query()->where('gateway', 'fake')->where('transaction_id', $transaction)->firstOrFail();
        abort_unless($chargePayment->user_id === $request->user()->id, 404);
        $charge = PlanCharge::query()->whereKey($chargePayment->plan_charge_id)->firstOrFail();

        return [
            'payment' => $chargePayment,
            'order' => null,
            'reference' => $charge->kind === PlanCharge::KIND_MONTHLY ? 'Abonnement (1 mois)' : 'Formule Premium',
            'return_path' => "/organizer?paiement_frais={$chargePayment->uuid}",
        ];
    }
}
