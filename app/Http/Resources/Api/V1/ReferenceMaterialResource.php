<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Enums\ReferencesIcon;
use App\Models\ReferenceGroup;
use App\Models\ReferenceMaterial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ReferenceMaterial $resource
 */
class ReferenceMaterialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $material = $this->resource;
        $type = ReferencesIcon::tryFrom($material->type) ?? ReferencesIcon::BookOpen;
        $citationsCount = $material->getAttribute('citations_count');

        return [
            'id' => $material->id,
            'title' => $material->title,
            'author' => $material->author,
            'year' => $material->year,
            'type' => $type->value,
            'type_label' => $type->label(),
            'citations_count' => is_numeric($citationsCount) ? (int) $citationsCount : 0,
            'group_ids' => $material->relationLoaded('groups') ? $material->groups->map(fn (ReferenceGroup $group): int => $group->id)->values()->all() : [],
            'reading' => $material->hasReadingProgress() ? [
                'pages_read' => $material->pagesRead(),
                'pages_total' => $material->pagesTotal(),
                'percent' => $material->readingProgressPercent(),
                'status_label' => $material->reading_status?->label(),
            ] : null,
        ];
    }
}
