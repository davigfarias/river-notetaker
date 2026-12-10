<?php

declare(strict_types=1);

namespace App\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Counts one "Definir com IA" click for the data space today. False once the daily limit is passed (ADR 0010).
 */
final readonly class ReserveConceptAiCall
{
    public function handle(int $accessTokenId, CarbonImmutable $now): bool
    {
        $key = "conceitos:ai:{$accessTokenId}:".$now->toDateString();

        Cache::add($key, 0, $now->endOfDay());

        return Cache::increment($key) <= config()->integer('conceitos.ai.daily_limit_per_user');
    }
}
