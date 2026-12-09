<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\PlannerItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property PlannerItem $resource
 */
class PlannerItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        return [
            'id' => $item->id,
            'chapter_title' => $item->chapter?->title,
            'reference_material' => [
                'id' => $item->reference_material_id,
                'title' => $item->referenceMaterial?->title,
                'author' => $item->referenceMaterial?->author,
            ],
            'chapter_id' => $item->chapter_id,
            'is_whole_work' => $item->chapter_id === null,
            'read_at' => $item->read_at?->toIso8601String(),
        ];
    }
}
