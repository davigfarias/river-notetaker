<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\GenerateConceptDefinition;
use App\Actions\ReserveConceptAiCall;
use App\Http\Controllers\Controller;
use App\Models\Concepts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The concept dictionary of the data space (ADR 0010): list, create, related concepts and "Definir com IA".
 * Editing a concept is PATCH /concepts/{id} (NoteController::updateConcept).
 */
class ConceptController extends Controller
{
    private const RECENT = 12;

    private const LETTER_LIMIT = 300;

    /**
     * `search` (full text) wins over `letter`; with neither, the latest concepts.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'letter' => ['nullable', 'string', 'size:1', 'alpha'],
        ], ['search.max' => 'A busca pode ter no máximo 100 caracteres.', 'letter.*' => 'Escolha uma letra de A a Z.']);
        $accessTokenId = $this->accessTokenId($request);
        $search = trim((string) ($data['search'] ?? ''));
        $letter = (string) ($data['letter'] ?? '');

        $concepts = match (true) {
            $search !== '' => Concepts::search($search)->where('access_token_id', $accessTokenId)->take(self::LETTER_LIMIT)->get(),
            $letter !== '' => Concepts::query()->where('access_token_id', $accessTokenId)->where('term', 'like', $letter.'%')->orderBy('term')->limit(self::LETTER_LIMIT)->get(),
            default => Concepts::query()->where('access_token_id', $accessTokenId)->latest('id')->limit(self::RECENT)->get(),
        };

        return response()->json([
            'data' => $concepts->map(fn (Concepts $concept): array => $this->item($concept))->values(),
            'meta' => ['mode' => $search !== '' ? 'search' : ($letter !== '' ? 'letter' : 'recent'), 'total' => Concepts::query()->where('access_token_id', $accessTokenId)->count()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(...$this->rules());

        $concept = Concepts::query()->create([
            'access_token_id' => $this->accessTokenId($request),
            'term' => trim((string) $data['term']),
            'definition' => trim((string) $data['definition']),
        ]);

        return response()->json(['data' => $this->item($concept), 'message' => "Conceito '{$concept->term}' criado com sucesso."], 201);
    }

    public function show(Request $request, int $concept): JsonResponse
    {
        $model = $this->owned($request, $concept);

        return response()->json(['data' => [
            ...$this->item($model),
            'related' => $model->relatedConcepts()->orderBy('term')->get(['concepts.id', 'concepts.term'])->map(fn (Concepts $related): array => ['id' => $related->id, 'term' => $related->term])->values(),
        ]]);
    }

    /**
     * Links two concepts of the same data space, both ways. Linking twice keeps one link.
     */
    public function link(Request $request, int $concept): JsonResponse
    {
        $model = $this->owned($request, $concept);
        $data = $request->validate([
            'related_id' => ['required', 'integer', Rule::notIn([$model->id]), Rule::exists('concepts', 'id')->where('access_token_id', $this->accessTokenId($request))],
        ], [
            'related_id.required' => 'Escolha um conceito para relacionar.',
            'related_id.not_in' => 'Um conceito não pode se relacionar consigo mesmo.',
            'related_id.exists' => 'Esse conceito não está no seu Dicionário.',
        ]);
        $relatedId = (int) $data['related_id'];

        DB::transaction(function () use ($model, $relatedId): void {
            $model->relatedConcepts()->syncWithoutDetaching([$relatedId]);
            Concepts::query()->findOrFail($relatedId)->relatedConcepts()->syncWithoutDetaching([$model->id]);
        });

        return response()->json(['message' => 'Conceitos relacionados.'], 201);
    }

    public function unlink(Request $request, int $concept, int $related): JsonResponse
    {
        $model = $this->owned($request, $concept);

        DB::transaction(function () use ($model, $related): void {
            $model->relatedConcepts()->detach($related);
            Concepts::query()->find($related)?->relatedConcepts()->detach($model->id);
        });

        return response()->json(['message' => 'Relação desfeita.']);
    }

    /**
     * "Definir com IA": a technical and a plain definition. Off by config or past the daily limit, answers 422 and no AI call is made.
     */
    public function define(Request $request, ReserveConceptAiCall $reserve, GenerateConceptDefinition $generate): JsonResponse
    {
        $data = $request->validate(
            ['term' => ['required', 'string', 'min:5', 'max:100']],
            ['term.required' => 'Digite o termo antes de pedir a definição.', 'term.min' => 'O termo deve ter pelo menos 5 caracteres.', 'term.max' => 'O termo pode ter no máximo 100 caracteres.'],
        );

        if (! (bool) config('conceitos.ai.enabled')) {
            return response()->json(['message' => 'A definição com IA está desligada. Escreva a definição à mão.'], 422);
        }

        if (! $reserve->handle($this->accessTokenId($request), CarbonImmutable::now())) {
            return response()->json(['message' => 'Você usou as '.config()->integer('conceitos.ai.daily_limit_per_user').' definições com IA de hoje. Escreva à mão ou tente amanhã.'], 429);
        }

        $outcome = $generate->handle((string) $data['term']);

        if (! $outcome->success || ! is_array($outcome->data)) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        $technical = $outcome->data['definition_a'] ?? null;
        $plain = $outcome->data['definition_b'] ?? null;

        return response()->json(['data' => [
            'technical' => is_string($technical) ? $technical : '',
            'plain' => is_string($plain) ? $plain : '',
        ]]);
    }

    /**
     * @return array{id: int, term: string, definition: string}
     */
    private function item(Concepts $concept): array
    {
        return ['id' => $concept->id, 'term' => $concept->term, 'definition' => $concept->definition];
    }

    /**
     * Same limits as POST /notes/{note}/concepts.
     *
     * @return array{0: array<string, list<string>>, 1: array<string, string>}
     */
    private function rules(): array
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

    private function owned(Request $request, int $concept): Concepts
    {
        $model = Concepts::query()->where('access_token_id', $this->accessTokenId($request))->find($concept);

        abort_unless($model instanceof Concepts, 404);

        return $model;
    }
}
