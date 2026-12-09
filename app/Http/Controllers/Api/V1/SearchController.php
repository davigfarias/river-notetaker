<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\SearchGlobal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SearchRequest;
use App\Http\Resources\Api\V1\SearchResultResource;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    /**
     * Search notes, pastoral advices, concepts, references, citations and reading notes.
     * An empty term returns an empty list. Up to 25 results per type.
     */
    public function index(SearchRequest $request, SearchGlobal $searchGlobal): JsonResponse
    {
        $outcome = $searchGlobal->handle(trim($request->string('q')->toString()), $this->accessTokenId($request), limitPerType: 25);

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return SearchResultResource::collection($outcome->data)->response();
    }
}
