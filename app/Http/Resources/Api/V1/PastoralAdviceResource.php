<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\DTO\AdvicesDTO;
use App\Models\PastoralAdvices;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property AdvicesDTO|PastoralAdvices $resource
 */
class PastoralAdviceResource extends JsonResource
{
    /**
     * @return array{id: int|null, category: string|null, advice: string|null, from_note: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'category' => $this->resource->category,
            'advice' => $this->resource->advice,
            'from_note' => $this->resource->note_id !== null,
        ];
    }
}
