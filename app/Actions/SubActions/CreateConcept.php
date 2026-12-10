<?php

declare(strict_types=1);

namespace App\Actions\SubActions;

use App\DTO\ConceptsDTO;
use App\Models\Concepts;
use App\Models\Notes;

final readonly class CreateConcept
{
    /**
     * @param  ConceptsDTO[]  $conceptsDtos
     */
    public function handle(int $noteId, array $conceptsDtos): void
    {
        // The concept belongs to the note's data space (ADR 0010).
        $accessTokenId = Notes::query()->whereKey($noteId)->value('access_token_id');

        foreach ($conceptsDtos as $dto) {
            Concepts::create([
                'access_token_id' => $accessTokenId,
                'note_id' => $noteId,
                'term' => $dto->term,
                'definition' => $dto->definition,
            ]);
        }
    }
}
