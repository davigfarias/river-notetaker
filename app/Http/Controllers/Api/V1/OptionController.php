<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\BookFormat;
use App\Enums\DisciplineIcon;
use App\Enums\Era;
use App\Enums\HistoricalEventNature;
use App\Enums\ReadingStatus;
use App\Enums\ReferencesIcon;
use App\Enums\Weekday;
use App\Http\Controllers\Controller;
use App\Models\Tags;
use Illuminate\Http\JsonResponse;

class OptionController extends Controller
{
    /**
     * Fixed lists the forms need (so the web never keeps its own copy of the enums).
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => [
            'historical_natures' => array_map(fn (HistoricalEventNature $nature): array => ['value' => $nature->value, 'label' => $nature->label()], HistoricalEventNature::cases()),
            'eras' => array_map(fn (Era $era): array => ['value' => $era->value, 'label' => $era->label()], Era::cases()),
            'weekdays' => array_map(fn (Weekday $weekday): array => ['value' => $weekday->value, 'label' => $weekday->label()], Weekday::cases()),
            'discipline_icons' => DisciplineIcon::options(),
            'reference_types' => array_map(fn (ReferencesIcon $type): array => ['value' => $type->value, 'label' => $type->label()], ReferencesIcon::cases()),
            'book_formats' => array_map(fn (BookFormat $format): array => ['value' => $format->value, 'label' => $format->label()], BookFormat::cases()),
            'reading_statuses' => array_map(fn (ReadingStatus $status): array => ['value' => $status->value, 'label' => $status->label()], ReadingStatus::cases()),
            'tags' => Tags::query()->orderBy('title')->pluck('title')->values()->all(),
        ]]);
    }
}
