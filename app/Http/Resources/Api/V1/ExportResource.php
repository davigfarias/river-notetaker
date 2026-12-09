<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Enums\ExportScope;
use App\Models\Export;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * @property Export $resource
 */
class ExportResource extends JsonResource
{
    /**
     * Minutes a download link stays valid. The browser cannot send the Bearer token on a plain link,
     * so the file route is protected by a temporary signature instead.
     */
    public const int DOWNLOAD_LINK_MINUTES = 30;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $export = $this->resource;

        return [
            'id' => $export->id,
            'title' => $export->scope === ExportScope::Search
                ? "Busca: \u{201C}{$export->search_query}\u{201D}"
                : ($export->referenceMaterial->title ?? 'Obra removida'),
            'format' => $export->format->value,
            'scope' => $export->scope->value,
            'status' => $export->status->value,
            'status_label' => $export->status->label(),
            'in_progress' => $export->status->isInProgress(),
            'created_at' => $export->created_at?->toIso8601String(),
            'download_url' => $export->status->isDownloadable()
                ? URL::temporarySignedRoute('api.v1.exports.file', now()->plus(minutes: self::DOWNLOAD_LINK_MINUTES), ['export' => $export->id])
                : null,
        ];
    }
}
