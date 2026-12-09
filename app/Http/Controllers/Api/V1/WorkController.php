<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\GetReferenceMaterial;
use App\Actions\RequestExport;
use App\Actions\UpdateReadingProgress;
use App\Actions\UpdateReferenceMaterial;
use App\DTO\ReferenceMaterialForm;
use App\Enums\ExportFormat;
use App\Enums\ExportScope;
use App\Enums\ReadingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReferenceMaterialRequest;
use App\Http\Resources\Api\V1\ReferenceMaterialDetailResource;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The work page: show, edit, reading progress and export of citations.
 */
class WorkController extends Controller
{
    public function show(Request $request, int $referenceMaterial, GetReferenceMaterial $getReferenceMaterial): JsonResponse
    {
        return (new ReferenceMaterialDetailResource($this->load($request, $referenceMaterial, $getReferenceMaterial)))->response();
    }

    /**
     * Same body as POST /reference-materials. Reading status and current page are kept.
     */
    public function update(StoreReferenceMaterialRequest $request, int $referenceMaterial, UpdateReferenceMaterial $updateReferenceMaterial, GetReferenceMaterial $getReferenceMaterial): JsonResponse
    {
        $this->load($request, $referenceMaterial, $getReferenceMaterial);

        $outcome = $updateReferenceMaterial->handle($referenceMaterial, ReferenceMaterialForm::attributesFrom($request->validated()), $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return (new ReferenceMaterialDetailResource($this->load($request, $referenceMaterial, $getReferenceMaterial)))
            ->additional(['message' => $outcome->message])
            ->response();
    }

    /**
     * Reading status and current page (works of type book or article). The page is kept inside the work's range;
     * "read" moves it to the last page and fills the dates.
     */
    public function updateReading(Request $request, int $referenceMaterial, UpdateReadingProgress $updateReadingProgress, GetReferenceMaterial $getReferenceMaterial): JsonResponse
    {
        $request->validate([
            'status' => ['required', Rule::enum(ReadingStatus::class)],
            'current_page' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'status.required' => 'Escolha o status de leitura.',
            'status.enum' => 'Escolha um status de leitura da lista.',
            'current_page.*' => 'A página precisa ser um número entre 0 e 100000.',
        ]);

        $material = $this->load($request, $referenceMaterial, $getReferenceMaterial);

        if (! $material->isTrackable()) {
            throw ValidationException::withMessages(['status' => 'Só livros e artigos têm progresso de leitura.']);
        }

        $outcome = $updateReadingProgress->handle(
            $referenceMaterial,
            $this->accessTokenId($request),
            ReadingStatus::from($request->string('status')->toString()),
            $request->filled('current_page') ? $request->integer('current_page') : null,
        );

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return (new ReferenceMaterialDetailResource($this->load($request, $referenceMaterial, $getReferenceMaterial)))->response();
    }

    /**
     * Starts a file with all citations of the work (ABNT). Follow it in GET /exports.
     */
    public function export(Request $request, int $referenceMaterial, RequestExport $requestExport, GetReferenceMaterial $getReferenceMaterial): JsonResponse
    {
        $request->validate(
            ['format' => ['required', Rule::enum(ExportFormat::class)]],
            ['format.required' => 'Escolha o formato: Word ou PDF.', 'format.enum' => 'Escolha o formato: Word ou PDF.'],
        );

        $this->load($request, $referenceMaterial, $getReferenceMaterial);

        $outcome = $requestExport->handle(
            ExportScope::Reference,
            ExportFormat::from($request->string('format')->toString()),
            $this->accessTokenId($request),
            $referenceMaterial,
        );

        return response()->json(['message' => $outcome->message], $outcome->success ? 201 : 422);
    }

    private function load(Request $request, int $referenceMaterial, GetReferenceMaterial $getReferenceMaterial): ReferenceMaterial
    {
        $outcome = $getReferenceMaterial->handle($referenceMaterial, $this->accessTokenId($request));

        abort_unless($outcome->data instanceof ReferenceMaterial, 404);

        return $outcome->data;
    }
}
