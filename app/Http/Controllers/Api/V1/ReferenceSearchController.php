<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\RequestExport;
use App\Actions\SearchCitations;
use App\Actions\SearchReferenceMaterials;
use App\Enums\ExportFormat;
use App\Enums\ExportScope;
use App\Http\Controllers\Controller;
use App\Models\Citation;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Full-text search inside the references: works (top 20) and citations (15 a page), plus export of the citations found.
 * A failed search answers 503, so the page tells "error" apart from "nothing found".
 */
class ReferenceSearchController extends Controller
{
    public function works(Request $request, SearchReferenceMaterials $search): JsonResponse
    {
        $outcome = $search->handle($this->term($request), $this->accessTokenId($request));
        abort_unless($outcome->success, 503, (string) $outcome->message);

        /** @var Collection<int, ReferenceMaterial> $works */
        $works = $outcome->data;

        return response()->json(['data' => $works->map(fn (ReferenceMaterial $work): array => [
            'id' => $work->id,
            'title' => $work->title,
            'author' => $work->author,
            'year' => $work->year,
            'type' => $work->type,
            'citations_count' => (int) $work->citations_count,
        ])->values()]);
    }

    public function citations(Request $request, SearchCitations $search): JsonResponse
    {
        $outcome = $search->handle($this->term($request), $this->accessTokenId($request));
        abort_unless($outcome->success, 503, (string) $outcome->message);

        /** @var LengthAwarePaginator<int, Citation> $page */
        $page = $outcome->data;

        return response()->json([
            'data' => collect($page->items())->map(fn (Citation $citation): array => [
                'id' => $citation->id,
                'quote_text' => $citation->quote_text,
                'location' => $citation->location,
                'work' => $citation->referenceMaterial === null ? null : [
                    'id' => $citation->referenceMaterial->id,
                    'title' => $citation->referenceMaterial->title,
                ],
            ])->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * Starts a file with the citations found for `q` (ABNT). Follow it in GET /exports.
     */
    public function export(Request $request, RequestExport $requestExport): JsonResponse
    {
        $request->validate(
            ['format' => ['required', Rule::enum(ExportFormat::class)]],
            ['format.required' => 'Escolha o formato: Word ou PDF.', 'format.enum' => 'Escolha o formato: Word ou PDF.'],
        );

        $outcome = $requestExport->handle(
            ExportScope::Search,
            ExportFormat::from($request->string('format')->toString()),
            $this->accessTokenId($request),
            null,
            $this->term($request),
        );

        return response()->json(['message' => $outcome->message], $outcome->success ? 201 : 422);
    }

    private function term(Request $request): string
    {
        $request->validate(
            ['q' => ['required', 'string', 'max:200']],
            ['q.required' => 'Digite o que procurar.', 'q.max' => 'A busca pode ter no máximo 200 caracteres.'],
        );

        return trim($request->string('q')->toString());
    }
}
