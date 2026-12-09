<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\PastoralAdvices;
use App\Support\Outcome;
use Illuminate\Support\Facades\Log;

final readonly class AddSoleAdvice
{
    public function handle(string $category, string $advice, int $accessTokenId): Outcome
    {
        try {
            $query = PastoralAdvices::create([
                'access_token_id' => $accessTokenId,
                'category' => trim($category),
                'advice' => trim($advice),
            ]);

            return Outcome::success(data: $query, message: 'Conselho sobre \''.trim($category).'\' criado com sucesso');
        } catch (\Exception $e) {
            Log::error("Erro: {$e->getMessage()}");

            return Outcome::failure(message: 'Não foi possível salvar o conselho pastoral.');
        }
    }
}
