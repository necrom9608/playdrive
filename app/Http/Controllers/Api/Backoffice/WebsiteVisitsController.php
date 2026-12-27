<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Domain\Analytics\WebsiteVisits;
use App\Http\Controllers\Controller;
use App\Support\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Apart van het rapport zelf, zodat een trage website de omzetcijfers nooit ophoudt. */
class WebsiteVisitsController extends Controller
{
    public function __invoke(Request $request, CurrentTenant $currentTenant): JsonResponse
    {
        abort_if(! $currentTenant->tenant, 422, 'Geen tenant gevonden voor rapportering.');

        $dates = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'compare_start' => ['nullable', 'required_with:compare_end', 'date_format:Y-m-d'],
            'compare_end' => ['nullable', 'required_with:compare_start', 'date_format:Y-m-d', 'after_or_equal:compare_start'],
        ]);
        $day = fn (string $key) => isset($dates[$key]) ? CarbonImmutable::parse($dates[$key]) : null;

        return response()->json([
            'data' => WebsiteVisits::report($currentTenant->tenant, $day('start'), $day('end'), $day('compare_start'), $day('compare_end')),
        ]);
    }
}
