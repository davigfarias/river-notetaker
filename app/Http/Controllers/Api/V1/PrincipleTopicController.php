<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreatePrincipleTopic;
use App\Actions\GetPrincipleMastery;
use App\Enums\PrincipleType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePrincipleTopicRequest;
use App\Http\Resources\Api\V1\PrincipleTopicResource;
use App\Models\Principle;
use App\Models\PrincipleCategory;
use App\Models\PrincipleNoteLink;
use App\Models\PrincipleTopic;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Principle topics of the data space (ADR 0011). Principles and categories belong to their topic.
 */
class PrincipleTopicController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $topics = PrincipleTopic::query()->where('access_token_id', $this->accessTokenId($request))->withCount('principles')->orderBy('title')->get();

        return PrincipleTopicResource::collection($topics)->response();
    }

    public function store(StorePrincipleTopicRequest $request, CreatePrincipleTopic $createPrincipleTopic): JsonResponse
    {
        $outcome = $createPrincipleTopic->handle($request->string('title')->toString(), $this->accessTokenId($request));

        if (! $outcome->success || ! $outcome->data instanceof PrincipleTopic) {
            throw ValidationException::withMessages(['title' => (string) $outcome->message]);
        }

        return (new PrincipleTopicResource($outcome->data))
            ->additional(['message' => $outcome->message])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * The topic page: categories, principles in order (with mastery and next review of the caller),
     * the disciplines that use it and where each principle was applied in the caller's notes.
     */
    public function show(Request $request, string $slug, GetPrincipleMastery $mastery): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $topic = PrincipleTopic::query()->where('access_token_id', $accessTokenId)->where('slug', $slug)
            ->with([
                'principles.concept',
                'principles.noteLinks' => fn ($query) => $query->whereHas('note.discipline', fn ($discipline) => $discipline->where('access_token_id', $accessTokenId)),
                'principles.noteLinks.note',
                'categories',
                'disciplines' => fn ($query) => $query->where('access_token_id', $accessTokenId)->orderBy('title'),
            ])
            ->first();
        abort_unless($topic instanceof PrincipleTopic, 404);

        $levels = $mastery->handle($accessTokenId, $topic->principles->map(fn (Principle $principle): int => $principle->id)->all());

        return response()->json(['data' => [
            'id' => $topic->id,
            'title' => $topic->title,
            'slug' => $topic->slug,
            'disciplines' => $topic->disciplines->map(fn ($discipline): array => ['id' => $discipline->id, 'title' => $discipline->title])->values(),
            'categories' => $topic->categories->map(fn (PrincipleCategory $category): array => ['id' => $category->id, 'title' => $category->title])->values(),
            'other_topics' => PrincipleTopic::query()->where('access_token_id', $accessTokenId)->whereKeyNot($topic->id)->orderBy('title')->get(['id', 'title'])
                ->map(fn (PrincipleTopic $other): array => ['id' => $other->id, 'title' => $other->title])->values(),
            'principles' => $topic->principles->map(function (Principle $principle) use ($levels): array {
                $isConcept = $principle->type === PrincipleType::Concept;
                $state = $levels[$principle->id] ?? ['levels' => [], 'dueAt' => null];

                return [
                    'id' => $principle->id,
                    'type' => $principle->type->value,
                    'category_id' => $principle->principle_category_id,
                    'title' => $isConcept ? (string) $principle->concept?->term : (string) $principle->title,
                    'body' => $isConcept ? (string) $principle->concept?->definition : (string) $principle->body,
                    'html' => $isConcept ? nl2br(e((string) $principle->concept?->definition)) : Str::markdownRich((string) $principle->body),
                    'levels' => $state['levels'],
                    'due_at' => $state['dueAt'] instanceof CarbonInterface ? $state['dueAt']->toIso8601String() : null,
                    'applied_in' => $principle->noteLinks->map(fn (PrincipleNoteLink $link): array => [
                        'note_id' => $link->note_id,
                        'note_title' => (string) $link->note?->title,
                        'discipline_id' => $link->note?->discipline_id,
                        'snippet' => $link->snippet,
                    ])->values(),
                ];
            })->values(),
        ]]);
    }
}
