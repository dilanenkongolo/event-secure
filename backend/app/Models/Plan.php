<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Formule organisateur (M12). Le code et la structure (facturation, type de mise à la une)
 * sont fixes ; l'administrateur règle les montants, la commission, les limites et les avantages.
 * Un changement ne s'applique qu'aux événements publiés et frais créés après lui.
 */
#[Hidden(['id', 'updated_by'])]
class Plan extends Model
{
    public const DISCOVERY = 'DISCOVERY';

    public const STANDARD = 'STANDARD';

    public const PREMIUM = 'PREMIUM';

    public const SUBSCRIPTION = 'SUBSCRIPTION';

    public const BILLING_NONE = 'NONE';

    public const BILLING_PER_EVENT = 'PER_EVENT';

    public const BILLING_MONTHLY = 'MONTHLY';

    public const FEATURED_NONE = 'NONE';

    public const FEATURED_DAYS = 'DAYS';

    public const FEATURED_SALE = 'SALE';

    protected $guarded = ['*'];

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'commission_bps' => 'integer',
            'fee_amount' => 'integer',
            'fee_currency' => Currency::class,
            'featured_days' => 'integer',
            'max_events' => 'integer',
            'max_tickets_per_event' => 'integer',
            'mobile_money_only' => 'boolean',
            'features' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function byCode(string $code): self
    {
        return self::query()->where('code', $code)->firstOrFail();
    }

    public function hasFee(): bool
    {
        return $this->billing !== self::BILLING_NONE;
    }

    public function commissionLabel(): string
    {
        return self::percent($this->commission_bps);
    }

    /** « 5 % », « 8,5 % » : points de base affichés en pourcentage français. */
    public static function percent(int $bps): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.')).' %';
    }
}
