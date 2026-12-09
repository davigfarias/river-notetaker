<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Planner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Planner $resource
 */
class PlannerResource extends JsonResource
{
    /**
     * @return array{id: int, name: string, objective: string|null, target_date: string|null, progress: array{read: int, total: int, percent: int}}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
            'objective' => $this->resource->objective,
            'target_date' => $this->resource->target_date?->toDateString(),
            'progress' => $this->resource->progress(),
        ];
    }
}
