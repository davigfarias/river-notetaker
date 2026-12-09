<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ReferenceMaterial;
use App\Support\Outcome;
use Illuminate\Support\Facades\Log;

final readonly class AddCitation
{
    /**
     * @param  array<string, mixed>  $attributes  from CitationForm::toAttributes()
     */
    public function handle(int $referenceMaterialId, array $attributes, int $accessTokenId): Outcome
    {
        try {
            $material = ReferenceMaterial::query()
                ->where('access_token_id', $accessTokenId)
                ->findOrFail($referenceMaterialId);

            $citation = $material->citations()->create([
                ...$attributes,
                'access_token_id' => $accessTokenId,
            ]);

            return Outcome::success(message: 'Citação registrada.', data: $citation);
        } catch (\Exception $e) {
            Log::error("Erro ao registrar citação: {$e->getMessage()}");

            return Outcome::failure(message: 'Não foi possível registrar a citação.');
        }
    }
}
