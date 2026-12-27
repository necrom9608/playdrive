<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Analytics\VisitsPerHour;
use App\Http\Controllers\Controller;
use App\Support\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisitsPerHourController extends Controller
{
    public function __invoke(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_if(! $currentTenant->tenant, 422, 'Geen tenant gevonden voor rapportering.');

        $dates = $request->validate([
            'start' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        return response()->json([
            'data' => (new VisitsPerHour($currentTenant->tenant))
                ->report(CarbonImmutable::parse($dates['start']), CarbonImmutable::parse($dates['end'])),
        ]);
    }
}
