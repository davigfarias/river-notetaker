<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\HistoricalEvent;
use App\Support\Outcome;
use Illuminate\Support\Facades\Log;

final readonly class AddHistoricalEvent
{
    /**
     * @param  array{title: string, description: string|null, nature: string, start_year: int|null, start_era: string, end_year: int|null, end_era: string|null}  $attributes
     */
    public function handle(array $attributes, int $accessTokenId): Outcome
    {
        try {
            $event = HistoricalEvent::create([
                ...$attributes,
                'access_token_id' => $accessTokenId,
            ]);

            return Outcome::success(message: "'{$event->title}' entrou no histórico.", data: $event);
        } catch (\Exception $e) {
            Log::error("Erro ao registrar evento histórico: {$e->getMessage()}");

            return Outcome::failure(message: 'Não foi possível registrar o evento.');
        }
    }
}
