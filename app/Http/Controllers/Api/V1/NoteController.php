<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\NoteType;
use App\Http\Controllers\Controller;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\Notes;
use App\Models\PastoralAdvices;
use App\Models\PrincipleTopic;
use App\Models\ReferenceMaterial;
use App\Support\MapConcepts;
use App\Support\MarkdownToc;
use App\Support\NoteMarkdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Class notes of a discipline ("Histórico de Notas" page). Texts come as Markdown plus `*_html` (server render with
 * concept chips): sanitize the HTML before showing it.
 */
class NoteController extends Controller
{
    /**
     * The discipline header: title, icon and the principle topics linked to it.
     */
    public function discipline(Request $request, int $discipline): JsonResponse
    {
        $model = $this->ownedDiscipline($request, $discipline);

        return response()->json(['data' => [
            'id' => $model->id,
            'title' => $model->title,
            'icon' => $model->icon,
            'principle_topics' => $model->principleTopics()->orderBy('title')->get()
                ->map(fn (PrincipleTopic $topic): array => ['id' => $topic->id, 'title' => $topic->title])->values(),
        ]]);
    }

    /**
     * Notes of the discipline, oldest first. `q` looks for the text in the title, the texts and the tags.
     */
    public function index(Request $request, int $discipline): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']], ['q.max' => 'A busca pode ter no máximo 100 caracteres.']);
        $model = $this->ownedDiscipline($request, $discipline);
        $search = trim((string) $request->string('q'));

        $notes = Notes::query()
            ->where('discipline_id', $model->id)
            ->where('access_token_id', $this->accessTokenId($request))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $query) => $query
                    ->where('title', 'like', $like)
                    ->orWhere('summary', 'like', $like)
                    ->orWhere('impressions', 'like', $like)
                    ->orWhere('life_experiences', 'like', $like)
                    ->orWhere('tags', 'like', $like));
            })
            ->orderBy('id')
            ->get(['id', 'title', 'tags', 'type', 'updated_at']);

        return response()->json(['data' => $notes->map(fn (Notes $note): array => [
            'id' => $note->id,
            'title' => $note->title,
            'tags' => $note->tags ?? [],
            'type' => $note->type->value,
            'updated_at' => $note->updated_at?->toIso(),
        ])->values()]);
    }

    public function show(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note)->load(['concepts', 'pastoral_advice', 'referenceMaterials']);

        return response()->json(['data' => [
            'id' => $model->id,
            'discipline_id' => $model->discipline_id,
            'title' => $model->title,
            'type' => $model->type->value,
            'is_mind_map' => $model->type === NoteType::MindMap,
            'tags' => $model->tags ?? [],
            'updated_at' => $model->updated_at?->toIso(),
            'summary' => $this->text($model->summary, 'resumo'),
            'impressions' => $this->text($model->impressions, 'impressoes'),
            'life_experiences' => $this->text($model->life_experiences, 'experiencias'),
            'concepts' => $model->concepts->map(fn (Concepts $concept): array => ['id' => $concept->id, 'term' => $concept->term, 'definition' => $concept->definition])->values(),
            'pastoral_advices' => $model->pastoral_advice->map(fn (PastoralAdvices $advice): array => ['id' => $advice->id, 'category' => $advice->category, 'advice' => $advice->advice])->values(),
            'reference_materials' => $model->referenceMaterials->map(fn (ReferenceMaterial $work): array => [
                'id' => $work->id, 'title' => $work->title, 'author' => $work->author, 'year' => $work->year, 'type' => $work->type,
            ])->values(),
        ]]);
    }

    /**
     * The note as Markdown, for the web to save as a file (a plain link would go without the Bearer token).
     */
    public function markdown(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);

        return response()->json(['data' => [
            'filename' => Str::slug($model->title ?: 'nota').'.md',
            'markdown' => NoteMarkdown::from($model),
        ]]);
    }

    /**
     * @return array{markdown: string|null, html: string|null, toc: array<int, array{level: int, text: string, id: string}>}
     */
    private function text(?string $markdown, string $prefix): array
    {
        return [
            'markdown' => filled($markdown) ? $markdown : null,
            'html' => filled($markdown) ? MapConcepts::chips(Str::markdownRich((string) $markdown, [], $prefix)) : null,
            'toc' => MarkdownToc::headings($markdown, $prefix),
        ];
    }

    private function ownedDiscipline(Request $request, int $discipline): Disciplines
    {
        $model = Disciplines::query()->where('access_token_id', $this->accessTokenId($request))->find($discipline);

        abort_unless($model instanceof Disciplines, 404);

        return $model;
    }

    private function ownedNote(Request $request, int $note): Notes
    {
        $model = Notes::query()->where('access_token_id', $this->accessTokenId($request))->find($note);

        abort_unless($model instanceof Notes, 404);

        return $model;
    }
}
