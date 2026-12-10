<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Notes;

/**
 * A class note as a Markdown file (download of the Livewire page and of the API).
 */
final class NoteMarkdown
{
    public static function from(Notes $note): string
    {
        $note->loadMissing(['concepts', 'pastoral_advice', 'referenceMaterials']);

        $lines = ["# {$note->title}", ''];

        if (filled($note->tags)) {
            $lines[] = collect($note->tags)->map(fn (string $tag): string => "#{$tag}")->implode(' ');
            $lines[] = '';
        }

        if ($note->concepts->isNotEmpty()) {
            $lines[] = '## Conceitos';
            $lines[] = '';
            foreach ($note->concepts as $concept) {
                $lines[] = "- **{$concept->term}**: {$concept->definition}";
            }
            $lines[] = '';
        }

        if ($note->pastoral_advice->isNotEmpty()) {
            $lines[] = '## Conselhos Pastorais';
            $lines[] = '';
            foreach ($note->pastoral_advice as $advice) {
                $lines[] = "- **{$advice->category}**: {$advice->advice}";
            }
            $lines[] = '';
        }

        if (filled($note->impressions)) {
            $lines[] = '## Impressões';
            $lines[] = '';
            $lines[] = $note->impressions;
            $lines[] = '';
        }

        if (filled($note->life_experiences)) {
            $lines[] = '## Experiências de Vida';
            $lines[] = '';
            $lines[] = $note->life_experiences;
            $lines[] = '';
        }

        $mindMap = MindMap::text($note->mind_map);

        if (filled($mindMap)) {
            $lines[] = '## Mapa Mental';
            $lines[] = '';
            foreach (explode("\n", $mindMap) as $topic) {
                $lines[] = "- {$topic}";
            }
            $lines[] = '';
        }

        if ($note->referenceMaterials->isNotEmpty()) {
            $lines[] = '## Referências';
            $lines[] = '';
            foreach ($note->referenceMaterials as $reference) {
                $author = $reference->author ? " — {$reference->author}" : '';
                $year = $reference->year ? " ({$reference->year})" : '';
                $lines[] = "- {$reference->title}{$author}{$year}";
            }
            $lines[] = '';
        }

        return MapConcepts::strip(implode("\n", $lines));
    }
}
