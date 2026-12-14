<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'provider', 'channel', 'currencies', 'is_active', 'sort_order'])]
class PaymentMethod extends Model
{
    public const CHANNEL_MOBILE_MONEY = 'MOBILE_MONEY';

    public const CHANNEL_CARD = 'CREDIT_CARD';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'currencies' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Moyens actifs compatibles avec une devise.
     *
     * @param  Builder<PaymentMethod>  $query
     */
    public function scopeUsableFor(Builder $query, Currency $currency): void
    {
        $query->where('is_active', true)
            ->whereJsonContains('currencies', $currency->value)
            ->orderBy('sort_order');
    }

    public function supports(Currency $currency): bool
    {
        return $this->is_active && in_array($currency->value, $this->currencies, true);
    }
}
