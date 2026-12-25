<?php

namespace App\Services\Reporting;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\OrganizerStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Enums\UserStatus;
use App\Models\User;
use BackedEnum;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Vue d'ensemble de la plateforme pour l'administrateur (M10).
 * Comme pour l'organisateur, chaque montant est donné par devise, jamais converti ni additionné.
 */
class PlatformReport
{
    /** @return array<string, mixed> */
    public function build(): array
    {
        return [
            'users' => [
                'total' => DB::table('users')->count(),
                'suspended' => DB::table('users')->where('status', UserStatus::Suspended->value)->count(),
                'by_role' => $this->usersByRole(),
            ],
            'organizers' => $this->countBy(DB::table('organizer_profiles'), 'status', OrganizerStatus::cases()),
            'events' => $this->countBy(DB::table('events')->whereNull('deleted_at'), 'status', EventStatus::cases()),
            'orders' => $this->countBy(DB::table('orders'), 'status', OrderStatus::cases()),
            'payments' => $this->countBy(DB::table('payments'), 'status', PaymentStatus::cases()),
            'tickets' => $this->countBy(DB::table('tickets')->whereNull('replaced_by_id'), 'status', TicketStatus::cases()),
            'scans' => $this->countBy(DB::table('ticket_scans'), 'result', ScanResult::cases()),
            'revenue' => $this->revenue(),
            'sales_by_day' => $this->salesByDay(),
            'top_events' => $this->topEvents(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Une ligne par événement et par devise, pour l'export CSV.
     *
     * @return LazyCollection<int, object>
     */
    public function eventRows(): LazyCollection
    {
        return $this->eventTotals()
            ->addSelect('e.starts_at', 'e.status')
            ->orderBy('e.starts_at')
            ->orderBy('e.id')
            ->orderBy('o.currency')
            ->cursor();
    }

    /** @return array<string, int> */
    private function usersByRole(): array
    {
        $counts = DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('mr.model_type', (new User)->getMorphClass())
            ->groupBy('r.name')
            ->selectRaw('r.name, count(*) as total')
            ->pluck('total', 'name');

        return collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => (int) ($counts[$r->value] ?? 0)])->all();
    }

    /**
     * @param  array<int, BackedEnum>  $cases
     * @return array<string, int>
     */
    private function countBy(Builder $query, string $column, array $cases): array
    {
        $counts = $query->groupBy($column)->selectRaw("{$column} as k, count(*) as total")->pluck('total', 'k');

        return collect($cases)->mapWithKeys(fn (BackedEnum $c) => [$c->value => (int) ($counts[$c->value] ?? 0)])->all();
    }

    /** @return list<array{currency: string, revenue: int, refunded: int, orders_paid: int, tickets_sold: int}> */
    private function revenue(): array
    {
        $orders = DB::table('orders')
            ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::Refunded->value])
            ->groupBy('currency', 'status')
            ->selectRaw('currency, status, count(*) as orders, sum(total_amount) as amount')
            ->get();

        $tickets = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.status', OrderStatus::Paid->value)
            ->groupBy('o.currency')
            ->selectRaw('o.currency, count(*) as tickets')
            ->pluck('tickets', 'currency');

        return collect(['CDF', 'USD'])->map(function (string $currency) use ($orders, $tickets) {
            $of = fn (string $status) => $orders->first(fn ($r) => $r->currency === $currency && $r->status === $status);

            return [
                'currency' => $currency,
                'revenue' => (int) ($of(OrderStatus::Paid->value)->amount ?? 0),
                'refunded' => (int) ($of(OrderStatus::Refunded->value)->amount ?? 0),
                'orders_paid' => (int) ($of(OrderStatus::Paid->value)->orders ?? 0),
                'tickets_sold' => (int) ($tickets[$currency] ?? 0),
            ];
        })->all();
    }

    /** @return list<array{date: string, currency: string, tickets: int, amount: int}> */
    private function salesByDay(): array
    {
        $tz = config('reporting.timezone');

        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.status', OrderStatus::Paid->value)
            ->where('o.paid_at', '>=', now()->subDays((int) config('reporting.admin_days'))->startOfDay())
            ->groupByRaw('1, 2')
            ->orderByRaw('1')
            ->selectRaw('(o.paid_at at time zone ?)::date as day, o.currency, count(*) as tickets, sum(oi.unit_price) as amount', [$tz])
            ->get()
            ->map(fn ($row) => [
                'date' => (string) $row->day,
                'currency' => $row->currency,
                'tickets' => (int) $row->tickets,
                'amount' => (int) $row->amount,
            ])
            ->all();
    }

    /**
     * Événements les plus vendus (en billets, seule mesure comparable entre devises).
     *
     * @return list<array<string, mixed>>
     */
    private function topEvents(): array
    {
        $rows = $this->eventTotals()->get()->groupBy('uuid');

        return $rows
            ->map(fn ($lines) => [
                'uuid' => $lines[0]->uuid,
                'title' => $lines[0]->title,
                'organizer' => $lines[0]->organizer,
                'tickets_sold' => (int) $lines->sum('tickets_sold'),
                'revenue' => $lines->map(fn ($l) => ['currency' => $l->currency, 'amount' => (int) $l->revenue])->values()->all(),
            ])
            ->sortByDesc('tickets_sold')
            ->take((int) config('reporting.top_events'))
            ->values()
            ->all();
    }

    /** Ventes et remboursements par événement et par devise. */
    private function eventTotals(): Builder
    {
        $paid = OrderStatus::Paid->value;
        $refunded = OrderStatus::Refunded->value;

        $items = DB::table('order_items')->groupBy('order_id')->selectRaw('order_id, count(*) as n');

        return DB::table('orders as o')
            ->join('events as e', 'e.id', '=', 'o.event_id')
            ->join('organizer_profiles as op', 'op.id', '=', 'e.organizer_id')
            ->joinSub($items, 'i', 'i.order_id', '=', 'o.id')
            ->whereIn('o.status', [$paid, $refunded])
            ->groupBy('e.id', 'op.company_name', 'o.currency')
            ->select('e.uuid', 'e.title', 'op.company_name as organizer', 'o.currency')
            ->selectRaw('coalesce(sum(i.n) filter (where o.status = ?), 0) as tickets_sold', [$paid])
            ->selectRaw('coalesce(sum(o.total_amount) filter (where o.status = ?), 0) as revenue', [$paid])
            ->selectRaw('coalesce(sum(o.total_amount) filter (where o.status = ?), 0) as refunded', [$refunded]);
    }
}
