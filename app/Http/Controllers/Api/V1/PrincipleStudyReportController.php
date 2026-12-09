<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CountPrinciplesToStudy;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrincipleStudyReportController extends Controller
{
    /**
     * How many principles are due for study today (overdue + new ones within the daily limit).
     */
    public function show(Request $request, CountPrinciplesToStudy $countPrinciplesToStudy): JsonResponse
    {
        return response()->json([
            'data' => ['count' => $countPrinciplesToStudy->handle($this->accessTokenId($request), CarbonImmutable::now())],
        ]);
    }
}
