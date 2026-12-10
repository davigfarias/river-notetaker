<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ReferenceMaterial;
use App\Models\ReferenceMindNode;
use App\Support\MapConcepts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mind map of a work ("Mapa mental" tab): a tree of topics `{id, text, collapsed, children}` plus the concepts
 * marked with {{no: ...}} in the work's notes (chapter notes in books), to show as tags.
 */
class MindMapController extends Controller
{
    public const int MAX_NODES = 500;

    public const int MAX_DEPTH = 20;

    /**
     * Without saved topics, the map starts with one root: the work's title.
     */
    public function show(Request $request, int $referenceMaterial): JsonResponse
    {
        $material = $this->owned($request, $referenceMaterial);

        return response()->json(['data' => [
            'nodes' => $this->tree($material),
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

        $rows = [];
        $this->flatten((array) $request->input('nodes'), null, 1, $rows);

        DB::transaction(function () use ($material, $rows): void {
            $material->mindNodes()->delete();
            $ids = [];

            foreach ($rows as $row) {
                $node = $material->mindNodes()->create([
                    'parent_id' => $row['parent'] === null ? null : $ids[$row['parent']],
                    'client_key' => $row['key'],
                    'text' => $row['text'],
                    'position' => $row['position'],
                    'collapsed' => $row['collapsed'],
                ]);
                $ids[$row['key']] = $node->id;
            }
        });

        return response()->json(['data' => ['count' => count($rows)], 'message' => 'Mapa salvo.']);
    }

    /**
     * Checks one level of the tree and appends it, parents before children.
     *
     * @param  array<mixed>  $nodes
     * @param  array<int, array{key: string, parent: string|null, text: string, position: int, collapsed: bool}>  $rows
     */
    private function flatten(array $nodes, ?string $parent, int $depth, array &$rows): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw ValidationException::withMessages(['nodes' => 'O mapa tem níveis demais. O limite é '.self::MAX_DEPTH.' níveis.']);
        }

        foreach (array_values($nodes) as $position => $node) {
            $key = is_array($node) ? ($node['id'] ?? null) : null;
            $text = is_array($node) ? ($node['text'] ?? null) : null;

            if (! is_string($key) || $key === '' || mb_strlen($key) > 40 || ! is_string($text)) {
                throw ValidationException::withMessages(['nodes' => 'Um tópico do mapa veio sem identificação ou sem texto. Recarregue a página.']);
            }

            if (collect($rows)->contains('key', $key)) {
                throw ValidationException::withMessages(['nodes' => 'Dois tópicos vieram com a mesma identificação. Recarregue a página.']);
            }

            if (count($rows) >= self::MAX_NODES) {
                throw ValidationException::withMessages(['nodes' => 'O mapa passou de '.self::MAX_NODES.' tópicos. Divida em mapas menores.']);
            }

            $rows[] = [
                'key' => $key,
                'parent' => $parent,
                'text' => Str::limit(trim($text), 255, ''),
                'position' => $position,
                'collapsed' => ($node['collapsed'] ?? false) === true,
            ];

            $this->flatten(is_array($node['children'] ?? null) ? $node['children'] : [], $key, $depth + 1, $rows);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tree(ReferenceMaterial $material): array
    {
        $nodes = $material->mindNodes()->orderBy('position')->get();

        if ($nodes->isEmpty()) {
            return [['id' => 'raiz', 'text' => $material->title]];
        }

        $byParent = $nodes->groupBy(fn (ReferenceMindNode $node): string => (string) $node->parent_id);
        $build = function (?int $parentId) use (&$build, $byParent): array {
            return $byParent->get((string) $parentId, collect())
                ->map(fn (ReferenceMindNode $node): array => array_filter([
                    'id' => $node->client_key,
                    'text' => $node->text,
                    'collapsed' => $node->collapsed ?: null,
                    'children' => $build($node->id) ?: null,
                ], fn (mixed $value): bool => $value !== null))
                ->values()
                ->all();
        };

        return $build(null);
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
