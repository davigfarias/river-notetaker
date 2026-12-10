<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\NoteAnnotatableField;
use App\Enums\NoteType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavePastoralAdviceRequest;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\NoteComment;
use App\Models\Notes;
use App\Models\PastoralAdvices;
use App\Models\PrincipleNoteLink;
use App\Models\PrincipleTopic;
use App\Models\ReferenceMaterial;
use App\Models\Tags;
use App\Support\MapConcepts;
use App\Support\MarkdownToc;
use App\Support\NoteMarkdown;
use App\Support\NoteMarks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
        $model = $this->ownedNote($request, $note)->load(['concepts', 'pastoral_advice', 'referenceMaterials', 'principleLinks.principle.concept', 'comments']);

        return response()->json(['data' => [
            'id' => $model->id,
            'discipline_id' => $model->discipline_id,
            'title' => $model->title,
            'type' => $model->type->value,
            'is_mind_map' => $model->type === NoteType::MindMap,
            'tags' => $model->tags ?? [],
            'updated_at' => $model->updated_at?->toIso(),
            'summary' => $this->text($model, NoteAnnotatableField::Summary, 'resumo'),
            'impressions' => $this->text($model, NoteAnnotatableField::Impressions, 'impressoes'),
            'life_experiences' => $this->text($model, NoteAnnotatableField::LifeExperiences, 'experiencias'),
            'principle_links' => $model->principleLinks->map(fn (PrincipleNoteLink $link): array => [
                'id' => $link->id, 'field' => $link->field->value, 'snippet' => $link->snippet, 'principle_id' => $link->principle_id,
                'principle_title' => $link->principle->title ?? $link->principle->concept->term ?? 'Princípio',
            ])->values(),
            'comments' => $model->comments->map(fn (NoteComment $comment): array => [
                'id' => $comment->id, 'field' => $comment->field->value, 'snippet' => $comment->snippet, 'body' => $comment->body,
            ])->values(),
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
     * Changes only the fields sent: title, the three texts and the tags. Nothing else of the note can change here.
     */
    public function update(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'impressions' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'life_experiences' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*' => ['string', 'distinct', Rule::in(Tags::query()->pluck('title')->all())],
        ], [
            'title.required' => 'Informe o título da nota.',
            'title.min' => 'O título precisa ter pelo menos 3 caracteres.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
            'summary.max' => 'O resumo ficou grande demais. Divida em partes menores.',
            'impressions.max' => 'As impressões ficaram grandes demais. Divida em partes menores.',
            'life_experiences.max' => 'As experiências de vida ficaram grandes demais. Divida em partes menores.',
            'tags.max' => 'Escolha no máximo 50 etiquetas.',
            'tags.array' => 'As etiquetas vieram num formato inválido.',
            'tags.*.in' => 'Essa etiqueta não existe. Escolha uma da lista.',
            'tags.*.distinct' => 'A mesma etiqueta foi escolhida duas vezes.',
        ]);

        foreach (['summary', 'impressions', 'life_experiences'] as $field) {
            if (array_key_exists($field, $data) && blank($data[$field])) {
                $data[$field] = null;
            }
        }
        if (array_key_exists('tags', $data)) {
            $data['tags'] = array_values($data['tags']);
        }

        $model->update($data);

        return response()->json(['message' => 'Nota atualizada.']);
    }

    public function storeConcept(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);
        $data = $request->validate(...$this->conceptRules());

        $concept = $model->concepts()->create(['term' => trim($data['term']), 'definition' => trim($data['definition'])]);

        return response()->json([
            'data' => ['id' => $concept->id, 'term' => $concept->term, 'definition' => $concept->definition],
            'message' => "Conceito '{$concept->term}' adicionado.",
        ], 201);
    }

    /**
     * The concept is found through its note (relation `concept()`), so a concept of another data space answers 404.
     */
    public function updateConcept(Request $request, int $concept): JsonResponse
    {
        $model = Concepts::query()
            ->whereHas('concept', fn (Builder $query) => $query->where('access_token_id', $this->accessTokenId($request)))
            ->find($concept);

        abort_unless($model instanceof Concepts, 404);

        $data = $request->validate(...$this->conceptRules());
        $model->update(['term' => trim($data['term']), 'definition' => trim($data['definition'])]);

        return response()->json([
            'data' => ['id' => $model->id, 'term' => $model->term, 'definition' => $model->definition],
            'message' => "Conceito '{$model->term}' atualizado.",
        ]);
    }

    public function storeAdvice(SavePastoralAdviceRequest $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);

        $advice = $model->pastoral_advice()->create([
            'access_token_id' => $model->access_token_id,
            'category' => trim($request->string('category')->toString()),
            'advice' => trim($request->string('advice')->toString()),
        ]);

        return response()->json([
            'data' => ['id' => $advice->id, 'category' => $advice->category, 'advice' => $advice->advice],
            'message' => 'Conselho pastoral adicionado.',
        ], 201);
    }

    /**
     * Links a principle topic to the discipline. Linking twice keeps one link.
     */
    public function attachTopic(Request $request, int $discipline): JsonResponse
    {
        $model = $this->ownedDiscipline($request, $discipline);
        $data = $request->validate(
            ['principle_topic_id' => ['required', 'integer', 'exists:principle_topics,id']],
            ['principle_topic_id.required' => 'Escolha um tema.', 'principle_topic_id.exists' => 'Esse tema não existe mais. Recarregue a página.'],
        );

        $model->principleTopics()->syncWithoutDetaching([(int) $data['principle_topic_id']]);

        return response()->json(['message' => 'Tema ligado à disciplina.']);
    }

    public function detachTopic(Request $request, int $discipline, int $topic): JsonResponse
    {
        $this->ownedDiscipline($request, $discipline)->principleTopics()->detach($topic);

        return response()->json(['message' => 'Tema tirado da disciplina.']);
    }

    /**
     * Same limits as App\DTO\SoleConceptDTO (Livewire), plus a size limit on the definition.
     *
     * @return array{0: array<string, array<int, string>>, 1: array<string, string>}
     */
    private function conceptRules(): array
    {
        return [
            ['term' => ['required', 'string', 'min:5', 'max:100'], 'definition' => ['required', 'string', 'min:5', 'max:5000']],
            [
                'term.required' => 'Informe o termo.',
                'term.min' => 'O termo precisa ter pelo menos 5 caracteres.',
                'term.max' => 'O termo pode ter no máximo 100 caracteres.',
                'definition.required' => 'Escreva a definição.',
                'definition.min' => 'A definição precisa ter pelo menos 5 caracteres.',
                'definition.max' => 'A definição pode ter no máximo 5000 caracteres.',
            ],
        ];
    }

    /**
     * @return array{markdown: string|null, html: string|null, toc: array<int, array{level: int, text: string, id: string}>}
     */
    private function text(Notes $note, NoteAnnotatableField $field, string $prefix): array
    {
        $markdown = $note->{$field->value};
        $markdown = is_string($markdown) && filled($markdown) ? $markdown : null;

        return [
            'markdown' => $markdown,
            'html' => $markdown === null ? null : NoteMarks::apply(
                MapConcepts::chips(Str::markdownRich($markdown, [], $prefix)),
                $note->principleLinks->where('field', $field),
                $note->comments->where('field', $field),
            ),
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
