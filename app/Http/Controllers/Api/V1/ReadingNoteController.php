<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddReadingNote;
use App\Actions\DeleteReadingNote;
use App\Actions\PromoteReadingNoteToCitation;
use App\Actions\UpdateChapterNote;
use App\Actions\UpdateReadingNote;
use App\Actions\UpdateReferenceTakeaway;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveReadingNoteRequest;
use App\Models\ReadingNote;
use App\Models\ReferenceMaterial;
use App\Support\ReviewSubject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "Anotações" tab: notes of a work that is not a book, the note of a book chapter, the takeaway line and
 * "promote to citation". Answers carry only the id: reload GET /reference-materials/{id} to redraw the tab.
 */
class ReadingNoteController extends Controller
{
    /**
     * New note on a work that is not a book (books write notes per chapter). It enters spaced review tomorrow.
     */
    public function store(SaveReadingNoteRequest $request, int $referenceMaterial, AddReadingNote $addReadingNote): JsonResponse
    {
        $material = $this->ownedMaterial($request, $referenceMaterial);

        abort_if($material->isBook(), 422, 'Em livro, a anotação fica no capítulo.');

        $outcome = $addReadingNote->handle($referenceMaterial, $request->noteAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof ReadingNote, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $outcome->data->id], 'message' => $outcome->message], 201);
    }

    public function update(SaveReadingNoteRequest $request, int $readingNote, UpdateReadingNote $updateReadingNote): JsonResponse
    {
        $this->ownedNote($request, $readingNote);

        $outcome = $updateReadingNote->handle($readingNote, $request->noteAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $readingNote], 'message' => $outcome->message]);
    }

    public function destroy(Request $request, int $readingNote, DeleteReadingNote $deleteReadingNote): Response
    {
        $this->ownedNote($request, $readingNote);

        $outcome = $deleteReadingNote->handle($readingNote, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    /**
     * Title, note, location and tags of a book chapter. An empty note takes the chapter out of the review queue.
     */
    public function updateChapter(SaveReadingNoteRequest $request, int $chapter, UpdateChapterNote $updateChapterNote): JsonResponse
    {
        abort_unless(ReviewSubject::owned(ReviewSubject::CHAPTER, $this->accessTokenId($request))->whereKey($chapter)->exists(), 404);

        $outcome = $updateChapterNote->handle($chapter, $request->noteAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $chapter], 'message' => $outcome->message]);
    }

    /**
     * Copies the note (of a work, `kind` note, or of a book chapter, `kind` chapter) as a new citation. The note stays.
     */
    public function promote(Request $request, string $kind, int $id, PromoteReadingNoteToCitation $promote): JsonResponse
    {
        abort_unless(ReviewSubject::owned($kind, $this->accessTokenId($request))->whereKey($id)->exists(), 404);

        $outcome = $promote->handle($id, $this->accessTokenId($request), $kind);

        return response()->json(['message' => $outcome->message], $outcome->success ? 201 : 422);
    }

    /**
     * The one pinned line above the notes. Empty clears it.
     */
    public function takeaway(Request $request, int $referenceMaterial, UpdateReferenceTakeaway $updateReferenceTakeaway): JsonResponse
    {
        $request->validate(
            ['takeaway' => ['nullable', 'string', 'max:1000']],
            ['takeaway.max' => 'O resumo pode ter no máximo 1000 caracteres.', 'takeaway.string' => 'Escreva o resumo em texto.'],
        );

        $this->ownedMaterial($request, $referenceMaterial);

        $outcome = $updateReferenceTakeaway->handle($referenceMaterial, $request->string('takeaway')->toString(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof ReferenceMaterial, 500, (string) $outcome->message);

        return response()->json(['data' => ['takeaway' => $outcome->data->notes_takeaway], 'message' => $outcome->message]);
    }

    private function ownedMaterial(Request $request, int $referenceMaterial): ReferenceMaterial
    {
        $material = ReferenceMaterial::query()->where('access_token_id', $this->accessTokenId($request))->find($referenceMaterial);

        abort_unless($material instanceof ReferenceMaterial, 404);

        return $material;
    }

    private function ownedNote(Request $request, int $readingNote): void
    {
        abort_unless(ReadingNote::query()->where('access_token_id', $this->accessTokenId($request))->whereKey($readingNote)->exists(), 404);
    }
}
