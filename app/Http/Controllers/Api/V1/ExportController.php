<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DeleteExport;
use App\Actions\GetExports;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ExportResource;
use App\Models\Export;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ExportController extends Controller
{
    /**
     * Exports of the user, newest first, 15 per page. Ready files carry a download_url valid for 30 minutes.
     */
    public function index(Request $request, GetExports $getExports): JsonResponse
    {
        $outcome = $getExports->handle($this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return ExportResource::collection($outcome->data)
            ->additional(['meta' => ['retention_days' => config()->integer('exports.retention_days')]])
            ->response();
    }

    /**
     * Deletes the export and its file. Exports of other users answer 404.
     */
    public function destroy(Request $request, int $export, DeleteExport $deleteExport): Response
    {
        $accessTokenId = $this->accessTokenId($request);

        abort_unless(Export::query()->where('access_token_id', $accessTokenId)->whereKey($export)->exists(), 404);

        $outcome = $deleteExport->handle($export, $accessTokenId);

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }
}
