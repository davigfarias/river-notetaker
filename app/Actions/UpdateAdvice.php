<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PastoralAdvices;
use App\Support\Outcome;
use Illuminate\Support\Facades\Log;

final readonly class UpdateAdvice
{
    public function handle(int $id, string $category, string $advice, int $accessTokenId): Outcome
    {
        try {
            $model = PastoralAdvices::query()->where('access_token_id', $accessTokenId)->findOrFail($id);

            $model->update([
                'category' => trim($category),
                'advice' => trim($advice),
            ]);

            return Outcome::success(message: 'Conselho pastoral atualizado com sucesso.');
        } catch (\Exception $e) {
            Log::error("Erro ao atualizar o conselho pastoral: {$e->getMessage()}");

            return Outcome::failure(message: 'Não foi possível atualizar o conselho pastoral.');
        }
    }
}
