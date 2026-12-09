<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\DTO\DisciplinesDTO;
use App\Enums\Weekday;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property DisciplinesDTO $resource
 */
class DisciplineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $discipline = $this->resource;

        return [
            'id' => (int) $discipline->id,
            'title' => $discipline->title,
            'slug' => $discipline->slug,
            'icon' => $discipline->icon,
            'period' => $discipline->period,
            'code' => $discipline->code,
            'professor' => $discipline->professor,
            'class_weekday' => $discipline->class_weekday,
            'class_weekday_label' => $discipline->class_weekday !== null ? Weekday::tryFrom($discipline->class_weekday)?->label() : null,
            'is_completed' => $discipline->is_completed,
        ];
    }
}
