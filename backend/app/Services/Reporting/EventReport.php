<?php

namespace App\Services\Reporting;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ScanResult;
use App\Enums\TicketStatus;
use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques d'un événement pour son organisateur (M10) : ventes par type et par devise,
 * chiffre d'affaires, moyens de paiement, entrées par porte et tentatives refusées.
 *
 * Règle : les montants CDF et USD ne sont jamais additionnés ; chaque total est donné par devise.
 * Seules les commandes PAYÉES comptent dans les ventes ; les remboursements sont donnés à part.
 */
class EventReport
{
    /** @return array<string, mixed> */
    public function build(Event $event): array
    {
        return [
            'event' => [
                'uuid' => $event->uuid,
                'title' => $event->title,
                'status' => $event->status->value,
                'starts_at' => $event->starts_at->toIso8601String(),
                'ends_at' => $event->ends_at->toIso8601String(),
            ],
            'ticket_types' => $this->ticketTypes($event),
            'revenue' => $this->revenue($event),
            'payment_methods' => $this->paymentMethods($event),
            'sales_by_day' => $this->salesByDay($event),
            'entries' => $this->entries($event),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function ticketTypes(Event $event): array
    {
        $paid = OrderStatus::Paid->value;

        return DB::table('ticket_types as tt')
            ->leftJoin('order_items as oi', 'oi.ticket_type_id', '=', 'tt.id')
            ->leftJoin('orders as o', fn ($join) => $join->on('o.id', '=', 'oi.order_id')->where('o.status', $paid))
            ->where('tt.event_id', $event->id)
            ->groupBy('tt.id')
            ->orderBy('tt.id')
            ->selectRaw('tt.uuid, tt.name, tt.currency, tt.price, tt.quantity_total, tt.deleted_at,
                count(o.id) as sold, coalesce(sum(case when o.id is not null then oi.unit_price end), 0) as revenue')
            ->get()
            // Un type supprimé n'apparaît que s'il a des ventes
            ->reject(fn ($row) => $row->deleted_at !== null && (int) $row->sold === 0)
            ->map(fn ($row) => [
                'uuid' => $row->uuid,
                'name' => $row->name,
                'currency' => $row->currency,
                'price' => (int) $row->price,
                'quantity_total' => (int) $row->quantity_total,
                'sold' => (int) $row->sold,
                'revenue' => (int) $row->revenue,
                'fill_rate' => $row->quantity_total > 0 ? round($row->sold / $row->quantity_total, 4) : 0.0,
            ])
            ->values()
            ->all();
    }

    /** @return list<array{currency: string, revenue: int, refunded: int, orders_paid: int, orders_refunded: int, tickets_sold: int}> */
    private function revenue(Event $event): array
    {
        $orders = DB::table('orders')
            ->where('event_id', $event->id)
            ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::Refunded->value])
            ->groupBy('currency', 'status')
            ->selectRaw('currency, status, count(*) as orders, sum(total_amount) as amount')
            ->get();

        $tickets = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.event_id', $event->id)
            ->where('o.status', OrderStatus::Paid->value)
            ->groupBy('o.currency')
            ->selectRaw('o.currency, count(*) as tickets')
            ->pluck('tickets', 'currency');

        // Devises proposées par l'événement, même sans vente
        $currencies = DB::table('ticket_types')->where('event_id', $event->id)->distinct()->pluck('currency')
            ->merge($orders->pluck('currency'))->unique()->sort()->values();

        return $currencies->map(function (string $currency) use ($orders, $tickets) {
            $of = fn (string $status) => $orders->first(fn ($r) => $r->currency === $currency && $r->status === $status);
            $paid = $of(OrderStatus::Paid->value);
            $refunded = $of(OrderStatus::Refunded->value);

            return [
                'currency' => $currency,
                'revenue' => (int) ($paid->amount ?? 0),
                'refunded' => (int) ($refunded->amount ?? 0),
                'orders_paid' => (int) ($paid->orders ?? 0),
                'orders_refunded' => (int) ($refunded->orders ?? 0),
                'tickets_sold' => (int) ($tickets[$currency] ?? 0),
            ];
        })->all();
    }

    /** @return list<array{code: string, name: string, currency: string, payments: int, amount: int}> */
    private function paymentMethods(Event $event): array
    {
        return DB::table('payments as p')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->leftJoin('payment_methods as pm', 'pm.code', '=', 'p.method_code')
            ->where('o.event_id', $event->id)
            ->where('p.status', PaymentStatus::Succeeded->value)
            ->groupBy('p.method_code', 'pm.name', 'p.currency')
            ->orderByRaw('sum(p.amount) desc')
            ->selectRaw('p.method_code, pm.name, p.currency, count(*) as payments, sum(p.amount) as amount')
            ->get()
            ->map(fn ($row) => [
                'code' => $row->method_code,
                'name' => $row->name ?? $row->method_code,
                'currency' => $row->currency,
                'payments' => (int) $row->payments,
                'amount' => (int) $row->amount,
            ])
            ->all();
    }

    /** @return list<array{date: string, currency: string, tickets: int, amount: int}> */
    private function salesByDay(Event $event): array
    {
        $tz = config('reporting.timezone');

        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.event_id', $event->id)
            ->where('o.status', OrderStatus::Paid->value)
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

    /** @return array<string, mixed> */
    private function entries(Event $event): array
    {
        // Billets en vigueur : un billet remplacé (réémission) ne compte pas
        $tickets = DB::table('tickets')
            ->where('event_id', $event->id)
            ->whereNull('replaced_by_id')
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');

        $scans = DB::table('ticket_scans')
            ->where('event_id', $event->id)
            ->groupBy('gate', 'result')
            ->selectRaw('gate, result, count(*) as total, max(scanned_at) as last_at')
            ->get();

        $accepted = ScanResult::Accepted->value;
        $used = (int) ($tickets[TicketStatus::Used->value] ?? 0);

        return [
            'expected' => $used + (int) ($tickets[TicketStatus::Valid->value] ?? 0),
            'entered' => $used,
            'cancelled' => (int) ($tickets[TicketStatus::Cancelled->value] ?? 0),
            'by_gate' => $scans->groupBy('gate')->map(fn (Collection $rows, string $gate) => [
                'gate' => $gate,
                'accepted' => (int) $rows->where('result', $accepted)->sum('total'),
                'refused' => (int) $rows->where('result', '!==', $accepted)->sum('total'),
                'last_scan_at' => $this->iso($rows->max('last_at')),
            ])->sortBy('gate')->values()->all(),
            'refused' => collect(ScanResult::cases())
                ->reject(fn (ScanResult $r) => $r === ScanResult::Accepted)
                ->mapWithKeys(fn (ScanResult $r) => [$r->value => (int) $scans->where('result', $r->value)->sum('total')])
                ->all(),
            'by_hour' => DB::table('ticket_scans')
                ->where('event_id', $event->id)
                ->where('result', $accepted)
                ->groupByRaw('1')
                ->orderByRaw('1')
                ->selectRaw("date_trunc('hour', scanned_at) as hour, count(*) as total")
                ->get()
                ->map(fn ($row) => ['hour' => $this->iso($row->hour), 'accepted' => (int) $row->total])
                ->all(),
            'last_scan_at' => $this->iso($scans->max('last_at')),
        ];
    }

    private function iso(?string $timestamp): ?string
    {
        return $timestamp === null ? null : Carbon::parse($timestamp)->toIso8601String();
    }
}
