<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Export;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves the export file through the temporary signed link from ExportResource (no Bearer token on plain links).
 *
 * @unauthenticated
 */
class ExportFileController extends Controller
{
    public function __invoke(Export $export): StreamedResponse
    {
        abort_unless(
            $export->status->isDownloadable() && $export->disk && $export->path && Storage::disk($export->disk)->exists($export->path),
            404,
        );

        return Storage::disk($export->disk)->download($export->path, $export->filename, ['Content-Type' => $export->format->mimeType()]);
    }
}
