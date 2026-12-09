<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddHistoricalEvent;
use App\Actions\DeleteHistoricalEvent;
use App\Actions\GetHistoricalEvents;
use App\Actions\UpdateHistoricalEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveHistoricalEventRequest;
use App\Http\Resources\Api\V1\HistoricalEventResource;
use App\Models\HistoricalEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HistoricalEventController extends Controller
{
    /**
     * Timeline of the user, in chronological order. `search` matches title, description or a year (e.g. 1517).
     */
    public function index(Request $request, GetHistoricalEvents $getHistoricalEvents): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:200']], ['search.max' => 'A busca pode ter no máximo 200 caracteres.']);

        $outcome = $getHistoricalEvents->handle($this->accessTokenId($request), $request->string('search')->toString());

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return HistoricalEventResource::collection($outcome->data)->response();
    }

    public function store(SaveHistoricalEventRequest $request, AddHistoricalEvent $addHistoricalEvent): JsonResponse
    {
        $outcome = $addHistoricalEvent->handle($request->eventAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof HistoricalEvent, 500, (string) $outcome->message);

        return (new HistoricalEventResource($outcome->data))->additional(['message' => $outcome->message])->response()->setStatusCode(201);
    }

    public function update(SaveHistoricalEventRequest $request, int $historicalEvent, UpdateHistoricalEvent $updateHistoricalEvent): JsonResponse
    {
        $this->ensureOwned($request, $historicalEvent);

        $outcome = $updateHistoricalEvent->handle($historicalEvent, $request->eventAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof HistoricalEvent, 500, (string) $outcome->message);

        return (new HistoricalEventResource($outcome->data))->additional(['message' => $outcome->message])->response();
    }

    public function destroy(Request $request, int $historicalEvent, DeleteHistoricalEvent $deleteHistoricalEvent): Response
    {
        $this->ensureOwned($request, $historicalEvent);

        $outcome = $deleteHistoricalEvent->handle($historicalEvent, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    private function ensureOwned(Request $request, int $historicalEvent): void
    {
        abort_unless(HistoricalEvent::query()->where('access_token_id', $this->accessTokenId($request))->whereKey($historicalEvent)->exists(), 404);
    }
}
