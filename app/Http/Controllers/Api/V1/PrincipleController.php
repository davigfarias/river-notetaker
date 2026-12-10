<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddConceptPrinciple;
use App\Actions\AddTextPrinciple;
use App\Actions\CreatePrincipleCategory;
use App\Actions\DeletePrinciple;
use App\Actions\DeletePrincipleCategory;
use App\Actions\MovePrincipleToTopic;
use App\Actions\ReorderPrinciple;
use App\Actions\UpdatePrincipleText;
use App\Enums\PrincipleType;
use App\Http\Controllers\Controller;
use App\Models\Principle;
use App\Models\PrincipleCategory;
use App\Models\PrincipleTopic;
use App\Support\Outcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Principles and categories of a topic of the data space (ADR 0011). Another space's topic, principle or category is 404.
 */
class PrincipleController extends Controller
{
    private const TEXT_RULES = [
        'title' => ['required', 'string', 'min:3', 'max:255'],
        'body' => ['required', 'string', 'min:5', 'max:20000'],
    ];

    private const TEXT_MESSAGES = [
        'title.required' => 'Informe o título do princípio.',
        'title.min' => 'O título precisa ter pelo menos 3 caracteres.',
        'title.max' => 'O título pode ter no máximo 255 caracteres.',
        'body.required' => 'Escreva o princípio.',
        'body.min' => 'O princípio precisa ter pelo menos 5 caracteres.',
        'body.max' => 'O princípio pode ter no máximo 20000 caracteres.',
    ];

    /**
     * A text principle (title + body) or a concept of the caller's Dictionary.
     */
    public function store(Request $request, int $topic, AddTextPrinciple $addText, AddConceptPrinciple $addConcept): JsonResponse
    {
        $model = $this->ownedTopic($request, $topic);
        $type = $request->validate(
            ['type' => ['required', Rule::enum(PrincipleType::class)]],
            ['type.*' => 'Escolha entre princípio de texto e conceito.'],
        )['type'];

        if ($type === PrincipleType::Concept->value) {
            $data = $request->validate(
                ['concept_id' => ['required', 'integer', Rule::exists('concepts', 'id')->where('access_token_id', $this->accessTokenId($request))]],
                ['concept_id.required' => 'Escolha um conceito.', 'concept_id.*' => 'Esse conceito não está no seu Dicionário.'],
            );

            return $this->respond($addConcept->handle($model->id, (int) $data['concept_id']), 201);
        }

        $data = $request->validate(self::TEXT_RULES, self::TEXT_MESSAGES);

        return $this->respond($addText->handle($model->id, trim((string) $data['title']), trim((string) $data['body'])), 201);
    }

    public function update(Request $request, int $principle, UpdatePrincipleText $update): JsonResponse
    {
        $model = $this->ownedPrinciple($request, $principle);

        if ($model->type !== PrincipleType::Text) {
            return response()->json(['message' => 'Só princípios de texto são editados aqui. Para mudar um conceito, edite no Dicionário.'], 422);
        }

        $data = $request->validate(self::TEXT_RULES, self::TEXT_MESSAGES);

        return $this->respond($update->handle($model->id, trim((string) $data['title']), trim((string) $data['body'])));
    }

    public function destroy(Request $request, int $principle, DeletePrinciple $delete): JsonResponse
    {
        return $this->respond($delete->handle($this->ownedPrinciple($request, $principle)->id));
    }

    /**
     * Drag and drop: new position, inside a category of the same topic or without category (null).
     */
    public function reorder(Request $request, int $principle, ReorderPrinciple $reorder): JsonResponse
    {
        $model = $this->ownedPrinciple($request, $principle);
        $data = $request->validate([
            'position' => ['required', 'integer', 'min:0', 'max:10000'],
            'category_id' => ['present', 'nullable', 'integer', Rule::exists('principle_categories', 'id')->where('principle_topic_id', $model->principle_topic_id)],
        ], ['position.*' => 'Posição inválida.', 'category_id.*' => 'Essa categoria não é deste tema.']);
        $topic = PrincipleTopic::query()->findOrFail($model->principle_topic_id);
        $categoryId = $data['category_id'] === null ? null : (int) $data['category_id'];

        return $this->respond($reorder->handle($topic, $model, (int) $data['position'], $categoryId));
    }

    public function move(Request $request, int $principle, MovePrincipleToTopic $move): JsonResponse
    {
        $model = $this->ownedPrinciple($request, $principle);
        $data = $request->validate(
            ['principle_topic_id' => ['required', 'integer', Rule::exists('principle_topics', 'id')->where('access_token_id', $this->accessTokenId($request))]],
            ['principle_topic_id.required' => 'Selecione o tema de destino.', 'principle_topic_id.*' => 'Esse tema não é seu ou não existe mais.'],
        );

        return $this->respond($move->handle($model, PrincipleTopic::query()->findOrFail((int) $data['principle_topic_id'])));
    }

    public function storeCategory(Request $request, int $topic, CreatePrincipleCategory $create): JsonResponse
    {
        $model = $this->ownedTopic($request, $topic);
        $data = $request->validate(['title' => ['required', 'string', 'min:3', 'max:255']], [
            'title.required' => 'Informe o título da categoria.',
            'title.min' => 'O título precisa ter pelo menos 3 caracteres.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
        ]);

        return $this->respond($create->handle($model, trim((string) $data['title'])), 201);
    }

    public function destroyCategory(Request $request, int $category, DeletePrincipleCategory $delete): JsonResponse
    {
        $model = PrincipleCategory::query()
            ->whereHas('principleTopic', fn ($query) => $query->where('access_token_id', $this->accessTokenId($request)))
            ->find($category);
        abort_unless($model instanceof PrincipleCategory, 404);

        return $this->respond($delete->handle($model->id));
    }

    private function respond(Outcome $outcome, int $status = 200): JsonResponse
    {
        return response()->json(['message' => (string) $outcome->message], $outcome->success ? $status : 422);
    }

    private function ownedTopic(Request $request, int $topic): PrincipleTopic
    {
        $model = PrincipleTopic::query()->where('access_token_id', $this->accessTokenId($request))->find($topic);
        abort_unless($model instanceof PrincipleTopic, 404);

        return $model;
    }

    private function ownedPrinciple(Request $request, int $principle): Principle
    {
        $model = Principle::query()
            ->whereHas('principleTopic', fn ($query) => $query->where('access_token_id', $this->accessTokenId($request)))
            ->find($principle);
        abort_unless($model instanceof Principle, 404);

        return $model;
    }
}
