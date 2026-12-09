<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\GetPlanners;
use App\Actions\SavePlanner;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePlannerRequest;
use App\Http\Resources\Api\V1\PlannerResource;
use App\Models\Planner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlannerController extends Controller
{
    /**
     * Reading planners of the user, newest first, with reading progress.
     */
    public function index(Request $request, GetPlanners $getPlanners): JsonResponse
    {
        $outcome = $getPlanners->handle($this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return PlannerResource::collection($outcome->data)->response();
    }

    public function store(StorePlannerRequest $request, SavePlanner $savePlanner): JsonResponse
    {
        $outcome = $savePlanner->handle($request->plannerAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof Planner, 500, (string) $outcome->message);

        return (new PlannerResource($outcome->data))
            ->additional(['message' => $outcome->message])
            ->response()
            ->setStatusCode(201);
    }
}
