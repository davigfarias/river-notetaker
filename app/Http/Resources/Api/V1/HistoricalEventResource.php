<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\HistoricalEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property HistoricalEvent $resource
 */
class HistoricalEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $event = $this->resource;

        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'nature' => $event->nature->value,
            'nature_label' => $event->nature->label(),
            'start_year' => $event->start_year,
            'start_era' => $event->start_era->value,
            'end_year' => $event->end_year,
            'end_era' => $event->end_era?->value,
            'period_label' => $event->periodLabel(),
        ];
    }
}
