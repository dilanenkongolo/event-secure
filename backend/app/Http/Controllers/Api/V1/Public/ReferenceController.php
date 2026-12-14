<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\EventCategory;
use App\Models\Venue;
use Illuminate\Http\JsonResponse;

/**
 * Référentiels utilisés par les filtres du catalogue et les formulaires organisateur.
 */
class ReferenceController extends Controller
{
    public function venues(): JsonResponse
    {
        return response()->json([
            'data' => Venue::query()->orderBy('city')->orderBy('name')
                ->get(['uuid', 'name', 'address', 'city', 'capacity']),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => EventCategory::query()->orderBy('name')->get(['slug', 'name']),
        ]);
    }
}
