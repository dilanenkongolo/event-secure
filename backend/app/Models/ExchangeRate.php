<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Taux de change : nombre d'unités de « quote » pour une unité de « base » (ex. 1 USD = 2 850 CDF).
 * Stocké en entier × 10 000 : aucun calcul en virgule flottante sur de l'argent.
 */
#[Hidden(['id', 'created_by'])]
class ExchangeRate extends Model
{
    use HasUuids;

    public const SCALE = 10_000;

    protected $guarded = ['*'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'base' => Currency::class,
            'quote' => Currency::class,
            'rate_scaled' => 'integer',
            'effective_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** « 2850.5 » → 28 505 000. Refuse toute écriture ambiguë (exposant, signe, plus de 4 décimales). */
    public static function parse(string $rate): ?int
    {
        if (! preg_match('/^(\d{1,7})(?:[.,](\d{1,4}))?$/', trim($rate), $m)) {
            return null;
        }

        return (int) $m[1] * self::SCALE + (int) str_pad($m[2] ?? '', 4, '0');
    }

    /** 28 505 000 → « 2850.5 » */
    public static function format(int $scaled): string
    {
        $decimals = rtrim(str_pad((string) ($scaled % self::SCALE), 4, '0', STR_PAD_LEFT), '0');

        return intdiv($scaled, self::SCALE).($decimals === '' ? '' : '.'.$decimals);
    }

    public function display(): string
    {
        return self::format($this->rate_scaled);
    }
}
