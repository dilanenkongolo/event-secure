<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Réglage des formules par l'administrateur. La structure (facturation, type de mise à la une)
 * reste fixe ; un changement ne touche ni les événements déjà publiés ni les frais déjà créés.
 */
class PlanController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PlanResource::collection(Plan::query()->orderBy('sort_order')->get());
    }

    public function update(Request $request, Plan $plan): PlanResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:60'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            // Commission en points de base (500 = 5 %), plafonnée à 50 %
            'commission_bps' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            // Frais en unités mineures (20000 = 200 $), entre 1 $ et 100 000 $
            'fee_amount' => ['sometimes', 'integer', 'min:100', 'max:10000000'],
            'featured_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'max_events' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'max_tickets_per_event' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'mobile_money_only' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array', 'max:8'],
            'features.*' => ['string', 'min:2', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('fee_amount', $data) && ! $plan->hasFee()) {
            throw ValidationException::withMessages(['fee_amount' => "La formule {$plan->name} n’a pas de frais fixes."]);
        }

        if (array_key_exists('featured_days', $data) && $plan->featured !== Plan::FEATURED_DAYS) {
            throw ValidationException::withMessages(['featured_days' => 'La durée à la une ne se règle que pour une mise en avant limitée en jours.']);
        }

        // Au moins une formule sans frais doit rester proposée (Standard), pour que tout organisateur puisse publier
        if (($data['is_active'] ?? true) === false && $plan->code === Plan::STANDARD) {
            throw ValidationException::withMessages(['is_active' => 'La formule Standard ne peut pas être désactivée.']);
        }

        if (isset($data['features'])) {
            $data['features'] = array_values(array_map(fn (string $f) => trim(strip_tags($f)), $data['features']));
        }
        foreach (['name', 'tagline'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = trim(strip_tags($data[$field]));
            }
        }

        $before = $plan->only(array_keys($data));
        $plan->forceFill($data + ['updated_by' => $request->user()->id])->save();

        Log::notice('plan.updated', [
            'plan' => $plan->code,
            'by' => $request->user()->uuid,
            'before' => $before,
            'after' => $plan->only(array_keys($data)),
        ]);

        return PlanResource::make($plan);
    }
}
