<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reporting\PlatformReport;
use App\Support\Csv;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reporting de l'administrateur (M10) : vue d'ensemble et ventes par événement en CSV.
 */
class StatsController extends Controller
{
    public function show(PlatformReport $report): JsonResponse
    {
        return response()->json(['data' => $report->build()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function export(Request $request, PlatformReport $report): StreamedResponse
    {
        Log::info('report.exported', ['report' => 'platform_events', 'by' => $request->user()->uuid]);

        $tz = config('reporting.timezone');

        return Csv::download('ventes-par-evenement-'.now($tz)->format('Ymd-Hi').'.csv', [
            'Événement', 'Organisateur', 'Statut', 'Début', 'Devise', 'Billets vendus', 'Chiffre d\'affaires', 'Remboursé',
        ], function (Closure $write) use ($report, $tz) {
            foreach ($report->eventRows() as $row) {
                $write([
                    $row->title,
                    $row->organizer,
                    $row->status,
                    Carbon::parse($row->starts_at)->setTimezone($tz)->format('Y-m-d H:i'),
                    $row->currency,
                    (int) $row->tickets_sold,
                    Csv::amount((int) $row->revenue),
                    Csv::amount((int) $row->refunded),
                ]);
            }
        });
    }
}
