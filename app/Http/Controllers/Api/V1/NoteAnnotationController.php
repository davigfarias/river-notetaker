<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\NoteAnnotatableField;
use App\Enums\NoteType;
use App\Enums\PrincipleType;
use App\Http\Controllers\Controller;
use App\Models\NoteComment;
use App\Models\Notes;
use App\Models\Principle;
use App\Models\PrincipleNoteLink;
use App\Support\MapConcepts;
use App\Support\MindTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What hangs on a note of a discipline: principles linked to a snippet, comments on a snippet, and the mind map
 * of mind map notes. Every route goes through a note of the caller's data space; principles come from the caller's topics (ADR 0011).
 */
class NoteAnnotationController extends Controller
{
    /**
     * Principles that can be linked: those of the principle topics linked to the note's discipline.
     */
    public function linkablePrinciples(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);

        $principles = $this->linkable($model)->with(['principleTopic', 'concept'])->orderBy('principle_topic_id')->orderBy('position')->get();

        return response()->json(['data' => $principles->map(fn (Principle $principle): array => $this->principle($principle))->values()]);
    }

    public function showPrinciple(Request $request, int $principle): JsonResponse
    {
        $model = Principle::query()->with(['principleTopic', 'concept'])
            ->whereHas('principleTopic', fn ($query) => $query->where('access_token_id', $this->accessTokenId($request)))
            ->find($principle);

        abort_unless($model instanceof Principle, 404);

        return response()->json(['data' => $this->principle($model)]);
    }

    public function storeLink(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);
        $data = $request->validate([
            'principle_id' => ['required', 'integer'],
            ...$this->snippetRules(),
        ], [
            'principle_id.required' => 'Escolha um princípio.',
            ...$this->snippetMessages(),
        ]);

        if (! $this->linkable($model)->whereKey((int) $data['principle_id'])->exists()) {
            throw ValidationException::withMessages(['principle_id' => 'Esse princípio não está nos temas desta disciplina. Ligue o tema na coluna da esquerda.']);
        }

        $attributes = ['principle_id' => (int) $data['principle_id'], 'field' => $data['field'], 'snippet' => trim((string) $data['snippet'])];

        if ($model->principleLinks()->where($attributes)->exists()) {
            throw ValidationException::withMessages(['snippet' => 'Esse trecho já está ligado a esse princípio.']);
        }

        $link = $model->principleLinks()->create($attributes);

        return response()->json(['data' => ['id' => $link->id], 'message' => 'Princípio ligado ao trecho.'], 201);
    }

    public function destroyLink(Request $request, int $link): JsonResponse
    {
        $model = PrincipleNoteLink::query()->whereHas('note', $this->ownerScope($request))->find($link);

        abort_unless($model instanceof PrincipleNoteLink, 404);

        $model->delete();

        return response()->json(['message' => 'Vínculo removido.']);
    }

    public function storeComment(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedNote($request, $note);
        $data = $request->validate([...$this->snippetRules(), 'body' => ['required', 'string', 'max:5000']], [...$this->snippetMessages(), ...$this->bodyMessages()]);

        $comment = $model->comments()->create(['field' => $data['field'], 'snippet' => trim((string) $data['snippet']), 'body' => trim((string) $data['body'])]);

        return response()->json(['data' => ['id' => $comment->id], 'message' => 'Comentário salvo.'], 201);
    }

    /**
     * Only the text of the comment changes; the snippet stays.
     */
    public function updateComment(Request $request, int $comment): JsonResponse
    {
        $model = $this->ownedComment($request, $comment);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']], $this->bodyMessages());

        $model->update(['body' => trim((string) $data['body'])]);

        return response()->json(['message' => 'Comentário salvo.']);
    }

    public function destroyComment(Request $request, int $comment): JsonResponse
    {
        $this->ownedComment($request, $comment)->delete();

        return response()->json(['message' => 'Comentário removido.']);
    }

    /**
     * Mind map of a mind map note: a tree of topics plus the {{no: ...}} concepts of its texts. Without topics, one
     * root with the note title. The old canvas map (notes.mind_map) is not converted.
     */
    public function showMindMap(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedMindMapNote($request, $note);
        $texts = [$model->summary, $model->impressions, $model->life_experiences];

        return response()->json(['data' => [
            'nodes' => MindTree::build($model->mindNodes()->get(), $model->title),
            'concepts' => collect(MapConcepts::extract($texts))->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values()->all(),
        ]]);
    }

    public function updateMindMap(Request $request, int $note): JsonResponse
    {
        $model = $this->ownedMindMapNote($request, $note);
        $request->validate(['nodes' => ['present', 'array']], ['nodes.*' => 'Envie o mapa como uma lista de tópicos.']);

        $count = MindTree::replace($model->mindNodes(), $request->input('nodes'));
        // The search index and the note date follow the map.
        $model->touch();

        return response()->json(['data' => ['count' => $count], 'message' => 'Mapa salvo.']);
    }

    /**
     * @return array{id: int, title: string, topic: string|null, html: string}
     */
    private function principle(Principle $principle): array
    {
        $isConcept = $principle->type === PrincipleType::Concept;

        return [
            'id' => $principle->id,
            'title' => $principle->title ?? $principle->concept->term ?? 'Princípio',
            'topic' => $principle->principleTopic?->title,
            'html' => $isConcept
                ? nl2br(e($principle->concept->definition ?? ''))
                : Str::markdownRich($principle->body ?? ''),
        ];
    }

    /**
     * @return Builder<Principle>
     */
    private function linkable(Notes $note): Builder
    {
        return Principle::query()->whereHas('principleTopic.disciplines', fn (Builder $query) => $query->where('disciplines.id', $note->discipline_id));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function snippetRules(): array
    {
        return [
            'field' => ['required', Rule::enum(NoteAnnotatableField::class)],
            'snippet' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function snippetMessages(): array
    {
        return [
            'field.required' => 'Escolha em qual texto está o trecho.',
            'field.enum' => 'O trecho precisa estar no resumo, nas impressões ou nas experiências de vida.',
            'snippet.required' => 'Selecione um trecho do texto primeiro.',
            'snippet.max' => 'O trecho pode ter no máximo 1000 caracteres. Selecione um pedaço menor.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function bodyMessages(): array
    {
        return ['body.required' => 'Escreva o comentário.', 'body.max' => 'O comentário pode ter no máximo 5000 caracteres.'];
    }

    /**
     * @return \Closure(Builder<Notes>): Builder<Notes>
     */
    private function ownerScope(Request $request): \Closure
    {
        $accessTokenId = $this->accessTokenId($request);

        return fn (Builder $query): Builder => $query->where('access_token_id', $accessTokenId);
    }

    private function ownedNote(Request $request, int $note): Notes
    {
        $model = Notes::query()->where('access_token_id', $this->accessTokenId($request))->find($note);

        abort_unless($model instanceof Notes, 404);

        return $model;
    }

    private function ownedMindMapNote(Request $request, int $note): Notes
    {
        $model = $this->ownedNote($request, $note);

        abort_unless($model->type === NoteType::MindMap, 422, 'Esta nota é de texto, não de mapa mental.');

        return $model;
    }

    private function ownedComment(Request $request, int $comment): NoteComment
    {
        $model = NoteComment::query()->whereHas('note', $this->ownerScope($request))->find($comment);

        abort_unless($model instanceof NoteComment, 404);

        return $model;
    }
}
