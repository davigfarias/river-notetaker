<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\NoteMindNode;
use App\Models\ReferenceMindNode;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mind map tree of the web (Open MindMap): `[{id, text, collapsed?, children?}]` in the API, one row per topic in
 * the database (parent_id + position). Used by the work map and the note map.
 */
final class MindTree
{
    public const int MAX_NODES = 500;

    public const int MAX_DEPTH = 20;

    /**
     * Checks the tree sent by the web and saves it in place of the old one, in one transaction.
     *
     * @param  HasMany<NoteMindNode, *>|HasMany<ReferenceMindNode, *>  $relation
     */
    public static function replace(HasMany $relation, mixed $nodes): int
    {
        $rows = [];
        self::flatten(is_array($nodes) ? $nodes : [], null, 1, $rows);

        DB::transaction(function () use ($relation, $rows): void {
            $relation->delete();
            $ids = [];

            foreach ($rows as $row) {
                $node = $relation->create([
                    'parent_id' => $row['parent'] === null ? null : $ids[$row['parent']],
                    'client_key' => $row['key'],
                    'text' => $row['text'],
                    'position' => $row['position'],
                    'collapsed' => $row['collapsed'],
                ]);
                $ids[$row['key']] = $node->id;
            }
        });

        return count($rows);
    }

    /**
     * The saved rows as a tree. Without rows, one root with `$rootText`.
     *
     * @param  Collection<int, NoteMindNode>|Collection<int, ReferenceMindNode>  $nodes
     * @return array<int, array<string, mixed>>
     */
    public static function build(Collection $nodes, string $rootText): array
    {
        if ($nodes->isEmpty()) {
            return [['id' => 'raiz', 'text' => $rootText]];
        }

        $byParent = $nodes->sortBy('position')->groupBy(fn (NoteMindNode|ReferenceMindNode $node): string => (string) $node->parent_id);
        $build = function (?int $parentId) use (&$build, $byParent): array {
            return $byParent->get((string) $parentId, collect())
                ->map(fn (NoteMindNode|ReferenceMindNode $node): array => array_filter([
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
     * Topic texts, parents before children, one per line (export, search and summary).
     *
     * @param  Collection<int, NoteMindNode>|Collection<int, ReferenceMindNode>  $nodes
     */
    public static function text(Collection $nodes): string
    {
        if ($nodes->isEmpty()) {
            return '';
        }

        $lines = [];
        $walk = function (array $tree) use (&$walk, &$lines): void {
            foreach ($tree as $node) {
                $lines[] = $node['text'];
                $walk($node['children'] ?? []);
            }
        };
        $walk(self::build($nodes, ''));

        return implode("\n", $lines);
    }

    /**
     * Checks one level of the tree and appends it, parents before children.
     *
     * @param  array<mixed>  $nodes
     * @param  array<int, array{key: string, parent: string|null, text: string, position: int, collapsed: bool}>  $rows
     */
    private static function flatten(array $nodes, ?string $parent, int $depth, array &$rows): void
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

            self::flatten(is_array($node['children'] ?? null) ? $node['children'] : [], $key, $depth + 1, $rows);
        }
    }
}
