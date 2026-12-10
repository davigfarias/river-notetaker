<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Enums\ReferencesIcon;
use App\Models\Chapter;
use App\Models\Citation;
use App\Models\Question;
use App\Models\ReadingNote;
use App\Models\ReferenceMaterial;
use App\Support\Export\AbntFormatter;
use App\Support\MapConcepts;
use App\Support\MarkdownToc;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Work page: fields to edit, reading progress, citations (with `quote_html`, markdown already rendered), chapters
 * with questions, reading notes and chapter notes (`body_html`, with concept chips). `quote_html` and `body_html` may carry HTML typed by the user: sanitize before showing it.
 *
 * @property ReferenceMaterial $resource
 */
class ReferenceMaterialDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $material = $this->resource;
        $type = ReferencesIcon::tryFrom($material->type) ?? ReferencesIcon::BookOpen;
        $range = $material->readingRange();

        return [
            'id' => $material->id,
            'title' => $material->title,
            'author' => $material->author,
            'year' => $material->year,
            'type' => $type->value,
            'type_label' => $type->label(),
            'publisher' => $material->publisher,
            'url' => $material->url,
            'abnt_reference' => $material->abnt_reference,
            'abnt_formatted' => app(AbntFormatter::class)->reference($material),
            'book_format' => $material->book_format?->value,
            'page_count' => $material->page_count,
            'reader_start_page' => $material->reader_start_page,
            'reader_end_page' => $material->reader_end_page,
            'reading_started_at' => $material->reading_started_at?->toDateString(),
            'reading_finished_at' => $material->reading_finished_at?->toDateString(),
            'reading' => $material->isTrackable() ? [
                'status' => $material->reading_status?->value,
                'status_label' => $material->reading_status?->label(),
                'has_progress' => $material->hasReadingProgress(),
                'current_page' => $material->current_page ?? $range['start'],
                'start_page' => $range['start'],
                'end_page' => $range['end'],
                'pages_read' => $material->pagesRead(),
                'pages_total' => $material->pagesTotal(),
                'percent' => $material->readingProgressPercent(),
            ] : null,
            'citations' => $material->citations->map(fn (Citation $citation): array => [
                'id' => $citation->id,
                'quote_text' => $citation->quote_text,
                'quote_html' => Str::markdownRich($citation->quote_text),
                'location' => $citation->location,
                'personal_note' => $citation->personal_note,
            ])->values()->all(),
            'is_book' => $material->isBook(),
            'notes_takeaway' => $material->notes_takeaway,
            'reading_notes' => $material->readingNotes->map(fn (ReadingNote $note): array => [
                'id' => $note->id,
                'title' => $note->title,
                ...$this->note($note->body, 'anotacao-'.$note->id),
                'location' => $note->location,
                'page_snapshot' => $note->page_snapshot,
                'tags' => array_values($note->tags ?? []),
                'created_at' => $note->created_at?->toDateString(),
            ])->values()->all(),
            'chapters' => $material->chapters->map(fn (Chapter $chapter): array => [
                'id' => $chapter->id,
                'title' => $chapter->title,
                'has_note' => $chapter->hasNote(),
                ...$this->note($chapter->body, 'capitulo-'.$chapter->id),
                'location' => $chapter->location,
                'page_snapshot' => $chapter->page_snapshot,
                'tags' => array_values($chapter->tags ?? []),
                'questions' => $chapter->questions->map(fn (Question $question): array => [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'reference_answer' => $question->reference_answer,
                    'keywords' => $question->keywords,
                    'is_cloze' => $question->is_cloze,
                ])->values()->all(),
            ])->values()->all(),
            'counts' => [
                'citations' => $material->citations->count(),
                'chapters' => $material->chapters->count(),
                'reading_notes' => $material->readingNotes->count(),
            ],
        ];
    }

    /**
     * Markdown body, its HTML (concept markers as chips, heading ids with the prefix) and the table of contents.
     *
     * @return array{body: string|null, body_html: string|null, toc: array<int, array{level: int, text: string, id: string}>}
     */
    private function note(?string $body, string $prefix): array
    {
        return [
            'body' => $body,
            'body_html' => filled($body) ? MapConcepts::chips(Str::markdownRich((string) $body, [], $prefix)) : null,
            'toc' => MarkdownToc::headings($body, $prefix),
        ];
    }
}
