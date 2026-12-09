<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\HistoricalEvent;
use App\Support\Outcome;
use Illuminate\Support\Facades\Log;

final readonly class UpdateHistoricalEvent
{
    /**
     * @param  array{title: string, description: string|null, nature: string, start_year: int|null, start_era: string, end_year: int|null, end_era: string|null}  $attributes
     */
    public function handle(int $historicalEventId, array $attributes, int $accessTokenId): Outcome
    {
        try {
            $event = HistoricalEvent::query()
                ->where('access_token_id', $accessTokenId)
                ->findOrFail($historicalEventId);

            $event->update($attributes);

            return Outcome::success(message: 'Evento atualizado.', data: $event);
        } catch (\Exception $e) {
            Log::error("Erro ao atualizar evento histórico: {$e->getMessage()}");

            return Outcome::failure(message: 'Não foi possível atualizar o evento.');
        }
    }
}
