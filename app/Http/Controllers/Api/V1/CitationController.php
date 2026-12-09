<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddCitation;
use App\Actions\DeleteCitation;
use App\Actions\UpdateCitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveCitationRequest;
use App\Models\Citation;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CitationController extends Controller
{
    public function store(SaveCitationRequest $request, int $referenceMaterial, AddCitation $addCitation): JsonResponse
    {
        abort_unless(ReferenceMaterial::query()->where('access_token_id', $this->accessTokenId($request))->whereKey($referenceMaterial)->exists(), 404);

        $outcome = $addCitation->handle($referenceMaterial, $request->citationAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof Citation, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $outcome->data->id], 'message' => $outcome->message], 201);
    }

    public function update(SaveCitationRequest $request, int $citation, UpdateCitation $updateCitation): JsonResponse
    {
        $this->owned($request, $citation);

        $outcome = $updateCitation->handle($citation, $request->citationAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $citation], 'message' => $outcome->message]);
    }

    public function destroy(Request $request, int $citation, DeleteCitation $deleteCitation): Response
    {
        $this->owned($request, $citation);

        $outcome = $deleteCitation->handle($citation, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    private function owned(Request $request, int $citation): void
    {
        abort_unless(Citation::query()->where('access_token_id', $this->accessTokenId($request))->whereKey($citation)->exists(), 404);
    }
}
