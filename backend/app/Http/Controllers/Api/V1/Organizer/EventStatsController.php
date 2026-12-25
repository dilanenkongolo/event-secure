<?php

namespace App\Http\Controllers\Api\V1\Organizer;

use App\Enums\OrderStatus;
use App\Enums\ScanResult;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Reporting\EventReport;
use App\Support\Csv;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reporting de l'organisateur (M10) : tableau de bord d'un événement et liste des billets en CSV.
 * Un événement d'autrui répond 404 (EventPolicy).
 */
class EventStatsController extends Controller
{
    public function show(Event $event, EventReport $report): JsonResponse
    {
        Gate::authorize('view', $event);

        return response()->json(['data' => $report->build($event)])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Billets en vigueur (payés), un par ligne : ni e-mail ni téléphone des acheteurs (minimisation). */
    public function export(Request $request, Event $event): StreamedResponse
    {
        Gate::authorize('view', $event);

        Log::info('report.exported', ['report' => 'event_tickets', 'event' => $event->uuid, 'by' => $request->user()->uuid]);

        $tz = config('reporting.timezone');
        $date = fn (?string $value) => $value === null ? null : Carbon::parse($value)->setTimezone($tz)->format('Y-m-d H:i');
        $filename = 'billets-'.(Str::slug($event->title) ?: 'evenement').'-'.now($tz)->format('Ymd-Hi').'.csv';

        return Csv::download($filename, [
            'Billet', 'Type', 'Participant', 'Prix', 'Devise', 'Commande', 'Payée le', 'Statut', 'Entrée le', 'Porte',
        ], function (Closure $write) use ($event, $date) {
            $entries = DB::table('ticket_scans')->where('result', ScanResult::Accepted->value)->select('ticket_id', 'gate');

            DB::table('tickets as t')
                ->join('order_items as oi', 'oi.id', '=', 't.order_item_id')
                ->join('ticket_types as tt', 'tt.id', '=', 'oi.ticket_type_id')
                ->join('orders as o', 'o.id', '=', 't.order_id')
                ->leftJoinSub($entries, 's', 's.ticket_id', '=', 't.id')
                ->where('t.event_id', $event->id)
                ->whereNull('t.replaced_by_id')
                ->where('o.status', OrderStatus::Paid->value)
                ->select('t.id', 't.reference', 'tt.name as type', 't.attendee_name', 'oi.unit_price', 'oi.currency',
                    'o.reference as order_reference', 'o.paid_at', 't.status', 't.used_at', 's.gate')
                ->lazyById(500, 't.id', 'id')
                ->each(fn ($row) => $write([
                    $row->reference,
                    $row->type,
                    $row->attendee_name,
                    Csv::amount((int) $row->unit_price),
                    $row->currency,
                    $row->order_reference,
                    $date($row->paid_at),
                    $row->status,
                    $date($row->used_at),
                    $row->gate,
                ]));
        });
    }
}
