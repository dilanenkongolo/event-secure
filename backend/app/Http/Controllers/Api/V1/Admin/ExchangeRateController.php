<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Services\Payment\CurrencyConverter;
use App\Services\Payment\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Taux de change USD → CDF appliqué aux paiements (CinetPay RDC n'encaisse qu'en CDF).
 */
class ExchangeRateController extends Controller
{
    public function index(CurrencyConverter $converter): JsonResponse
    {
        $current = $converter->current(Currency::USD, Currency::CDF);

        return response()->json([
            'data' => ExchangeRate::query()
                ->with('author:id,name')
                ->orderByDesc('effective_at')->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (ExchangeRate $r) => $this->present($r)),
            'meta' => [
                'current' => $current === null ? null : $this->present($current),
                'max_age_hours' => (int) config('payments.conversion.max_rate_age_hours'),
            ],
        ]);
    }

    public function store(Request $request, ExchangeRateService $rates): JsonResponse
    {
        $data = $request->validate([
            'rate' => ['required', 'string', 'max:20'],
            'confirm' => ['sometimes', 'boolean'],
        ]);

        $rate = $rates->record(Currency::USD, Currency::CDF, $data['rate'], 'manual', $request->user(), (bool) ($data['confirm'] ?? false));

        return response()->json(['data' => $this->present($rate->load('author:id,name'))], 201);
    }

    /** @return array<string, mixed> */
    private function present(ExchangeRate $rate): array
    {
        return [
            'uuid' => $rate->uuid,
            'base' => $rate->base->value,
            'quote' => $rate->quote->value,
            'rate' => $rate->display(),
            'source' => $rate->source,
            'effective_at' => $rate->effective_at->toIso8601String(),
            'author' => $rate->relationLoaded('author') ? $rate->author?->name : null,
        ];
    }
}
