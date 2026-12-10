<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReferenceMaterial;
use App\Support\MapConcepts;
use App\Support\MindTree;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mind map of a work ("Mapa mental" tab): a tree of topics `{id, text, collapsed, children}` plus the concepts
 * marked with {{no: ...}} in the work's notes (chapter notes in books), to show as tags.
 */
class MindMapController extends Controller
{
    /**
     * Without saved topics, the map starts with one root: the work's title.
     */
    public function show(Request $request, int $referenceMaterial): JsonResponse
    {
        $material = $this->owned($request, $referenceMaterial);

        return response()->json(['data' => [
            'nodes' => MindTree::build($material->mindNodes()->get(), $material->title),
            'concepts' => $this->concepts($material),
        ]]);
    }

    /**
     * Replaces the whole tree. `nodes` = roots; each `{id, text, collapsed?, children?}`.
     */
    public function update(Request $request, int $referenceMaterial): JsonResponse
    {
        $material = $this->owned($request, $referenceMaterial);
        $request->validate(['nodes' => ['present', 'array']], ['nodes.*' => 'Envie o mapa como uma lista de tópicos.']);

        $count = MindTree::replace($material->mindNodes(), $request->input('nodes'));

        return response()->json(['data' => ['count' => $count], 'message' => 'Mapa salvo.']);
    }

    /**
     * Same texts as the Livewire concept map: chapter notes in books, notes otherwise; the oldest names a repeated marker.
     *
     * @return array<int, array{key: string, label: string}>
     */
    private function concepts(ReferenceMaterial $material): array
    {
        $texts = $material->isBook()
            ? $material->chapters()->whereNotNull('body')->reorder('id')->pluck('body')
            : $material->readingNotes()->reorder('id')->pluck('body');

        $texts = $texts->map(fn (mixed $body): ?string => is_string($body) ? $body : null)->values()->all();

        return collect(MapConcepts::extract($texts))
            ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])
            ->values()
            ->all();
    }

    private function owned(Request $request, int $referenceMaterial): ReferenceMaterial
    {
        $material = ReferenceMaterial::query()->where('access_token_id', $this->accessTokenId($request))->find($referenceMaterial);

        abort_unless($material instanceof ReferenceMaterial, 404);

        return $material;
    }
}
