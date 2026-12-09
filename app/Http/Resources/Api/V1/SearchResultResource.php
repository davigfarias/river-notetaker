<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\DTO\SearchResultDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SearchResultDTO $resource
 */
class SearchResultResource extends JsonResource
{
    /**
     * @return array{type: string|null, type_label: string|null, id: int|null, title: string|null, snippet: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->resource->type?->value,
            'type_label' => $this->resource->type?->label(),
            'id' => $this->resource->id,
            'title' => $this->resource->title,
            'snippet' => $this->resource->snippet,
        ];
    }
}
