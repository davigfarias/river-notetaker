<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\NoteComment;
use App\Models\PrincipleNoteLink;
use Illuminate\Support\Collection;

/**
 * Marks the linked and commented snippets in a note text already rendered as HTML (same rule as the Livewire
 * page): plain text match, every occurrence, mermaid blocks left out. A snippet that crosses formatting
 * (bold, a new paragraph) is not found and stays unmarked. The web opens them through data-link-id / data-comment-id.
 */
final class NoteMarks
{
    /**
     * @param  Collection<int, PrincipleNoteLink>  $links
     * @param  Collection<int, NoteComment>  $comments
     */
    public static function apply(string $html, Collection $links, Collection $comments): string
    {
        if ($links->isEmpty() && $comments->isEmpty()) {
            return $html;
        }

        // A <mark> inside a mermaid source would break the diagram.
        $parts = preg_split('#(<pre><code class="language-mermaid">.*?</code></pre>)#s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                continue;
            }

            foreach ($links as $link) {
                $escaped = e($link->snippet);
                $label = $link->principle->title ?? $link->principle->concept->term ?? 'princípio';
                $part = str_replace($escaped, '<mark class="note-link" role="button" tabindex="0" aria-label="Ver princípio: '.e($label).'" data-link-id="'.$link->id.'">'.$escaped.'</mark>', $part);
            }

            foreach ($comments as $comment) {
                $escaped = e($comment->snippet);
                $part = str_replace($escaped, '<mark class="note-comment" role="button" tabindex="0" aria-label="Ver comentário" data-comment-id="'.$comment->id.'">'.$escaped.'</mark>', $part);
            }

            $parts[$index] = $part;
        }

        return implode('', $parts);
    }
}
