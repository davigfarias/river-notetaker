<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Planner;
use Illuminate\Http\Request;

/**
 * Planner with its items, in reading order.
 *
 * @property Planner $resource
 */
class PlannerDetailResource extends PlannerResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'items' => PlannerItemResource::collection($this->resource->items)->resolve($request),
        ];
    }
}
