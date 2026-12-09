<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\PrincipleTopic;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property PrincipleTopic $resource
 */
class PrincipleTopicResource extends JsonResource
{
    /**
     * @return array{id: int, title: string, slug: string, principles_count: int}
     */
    public function toArray(Request $request): array
    {
        $principlesCount = $this->resource->getAttribute('principles_count');

        return [
            'id' => $this->resource->id,
            'title' => $this->resource->title,
            'slug' => $this->resource->slug,
            'principles_count' => is_numeric($principlesCount) ? (int) $principlesCount : 0,
        ];
    }
}
