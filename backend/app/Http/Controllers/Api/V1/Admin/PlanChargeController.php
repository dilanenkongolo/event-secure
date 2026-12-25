<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanChargeResource;
use App\Models\PlanCharge;
use App\Services\Billing\PlanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Frais Premium et abonnements : suivi, validation d'un paiement reçu hors ligne
 * (espèces, virement) et annulation d'une demande.
 */
class PlanChargeController extends Controller
{
    public function __construct(private readonly PlanService $plans) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:PENDING,PAID,CANCELLED'],
        ]);

        $charges = PlanCharge::query()
            ->with(['plan', 'event', 'organizer', 'marker'])
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(30)
            ->withQueryString();

        return PlanChargeResource::collection(
            $charges->through(fn (PlanCharge $charge) => PlanChargeResource::make($charge)->forAdmin())
        );
    }

    public function markPaid(Request $request, PlanCharge $charge): PlanChargeResource
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'min:3', 'max:100'],
        ]);

        $paid = $this->plans->markPaid($charge, $request->user(), trim(strip_tags($data['reference'])));

        return PlanChargeResource::make($paid->load(['plan', 'event', 'organizer', 'marker']))->forAdmin();
    }

    public function cancel(PlanCharge $charge): PlanChargeResource
    {
        $cancelled = $this->plans->cancel($charge);

        return PlanChargeResource::make($cancelled->load(['plan', 'event', 'organizer', 'marker']))->forAdmin();
    }
}
