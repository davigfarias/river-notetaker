<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enums\BookFormat;
use App\Enums\ReadingStatus;
use App\Enums\ReferencesIcon;
use App\Models\ReferenceMaterial;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Form;

class ReferenceMaterialForm extends Form
{
    #[Validate('required|string|min:2|max:255')]
    public string $title = '';

    #[Validate('nullable|string|max:255')]
    public ?string $author = null;

    #[Validate('nullable|integer|min:0|max:2100')]
    public ?int $year = null;

    #[Validate('required|string')]
    public string $type = ReferencesIcon::BookOpen->value;

    #[Validate('nullable|string|max:255')]
    public ?string $publisher = null;

    #[Validate('nullable|url|max:2048')]
    public ?string $url = null;

    #[Validate('nullable|string|max:2000')]
    public ?string $abnt_reference = null;

    #[Validate('nullable|string|max:2048')]
    public ?string $cover_path = null;

    // Book tracker fields — rules live entirely in rules() because they are
    // conditional; a #[Validate] attribute here would override the rules() entry
    // (Livewire merges attribute rules on top of the rules() method).
    public ?string $book_format = null;

    public ?int $page_count = null;

    public ?int $reader_start_page = null;

    public ?int $reader_end_page = null;

    public ?string $reading_status = null;

    public ?string $reading_started_at = null;

    public ?string $reading_finished_at = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::conditionalRules($this->all());
    }

    /**
     * Rules that depend on the type and the format. Shared with the API (StoreReferenceMaterialRequest).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, mixed>>
     */
    public static function conditionalRules(array $data): array
    {
        $rules = [
            'type' => ['required', Rule::enum(ReferencesIcon::class)],
            'book_format' => ['nullable', Rule::enum(BookFormat::class)],
            'page_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'reader_start_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'reader_end_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'reading_status' => ['nullable', Rule::enum(ReadingStatus::class)],
            'reading_started_at' => ['nullable', 'date'],
            'reading_finished_at' => ['nullable', 'date'],
        ];

        if (! self::isTrackableType($data['type'] ?? null)) {
            return $rules;
        }

        if (self::isDigitalFormat($data['book_format'] ?? null)) {
            $rules['reader_start_page'] = ['required', 'integer', 'min:1', 'max:100000'];
            $rules['reader_end_page'] = ['required', 'integer', 'min:1', 'max:100000', 'gt:reader_start_page'];
        }

        if (($data['book_format'] ?? null) === BookFormat::Physical->value) {
            $rules['page_count'] = ['required', 'integer', 'min:1', 'max:100000'];
        }

        if (filled($data['reading_started_at'] ?? null) && filled($data['reading_finished_at'] ?? null)) {
            $rules['reading_finished_at'] = ['nullable', 'date', 'after_or_equal:reading_started_at'];
        }

        return $rules;
    }

    public function fillFromModel(ReferenceMaterial $material): void
    {
        $this->title = $material->title;
        $this->author = $material->author;
        $this->year = $material->year;
        $this->type = $material->type;
        $this->publisher = $material->publisher;
        $this->url = $material->url;
        $this->cover_path = $material->cover_path;
        $this->abnt_reference = $material->abnt_reference;
        $this->book_format = $material->book_format?->value;
        $this->page_count = $material->page_count;
        $this->reader_start_page = $material->reader_start_page;
        $this->reader_end_page = $material->reader_end_page;
        $this->reading_status = $material->reading_status?->value;
        $this->reading_started_at = $material->reading_started_at?->toDateString();
        $this->reading_finished_at = $material->reading_finished_at?->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return self::attributesFrom($this->all());
    }

    /**
     * Columns to store. Fields of other types or formats are cleared; digital page_count is end - start + 1.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function attributesFrom(array $data): array
    {
        $text = fn (string $key): ?string => is_string($data[$key] ?? null) && trim($data[$key]) !== '' ? trim($data[$key]) : null;
        $number = fn (string $key): ?int => is_numeric($data[$key] ?? null) && (int) $data[$key] !== 0 ? (int) $data[$key] : null;
        $type = $text('type');
        $format = $text('book_format');

        $attributes = [
            'title' => (string) $text('title'),
            'author' => $text('author'),
            'year' => is_numeric($data['year'] ?? null) ? (int) $data['year'] : null,
            'type' => $type,
            'publisher' => $text('publisher'),
            'url' => $text('url'),
            'cover_path' => $text('cover_path'),
            'abnt_reference' => $text('abnt_reference'),
        ];

        if (! self::isTrackableType($type)) {
            return $attributes + [
                'book_format' => null,
                'page_count' => null,
                'reader_start_page' => null,
                'reader_end_page' => null,
                'reading_status' => null,
                'reading_started_at' => null,
                'reading_finished_at' => null,
            ];
        }

        $isDigital = self::isDigitalFormat($format);
        $readerStart = $number('reader_start_page');
        $readerEnd = $number('reader_end_page');
        $pageCount = $number('page_count');

        if ($isDigital && $readerStart !== null && $readerEnd !== null) {
            $pageCount = $readerEnd - $readerStart + 1;
        }

        return $attributes + [
            'book_format' => $format,
            'page_count' => $pageCount,
            'reader_start_page' => $isDigital ? $readerStart : null,
            'reader_end_page' => $isDigital ? $readerEnd : null,
            'reading_status' => $text('reading_status'),
            'reading_started_at' => $text('reading_started_at'),
            'reading_finished_at' => $text('reading_finished_at'),
        ];
    }

    private static function isDigitalFormat(mixed $format): bool
    {
        return in_array($format, [BookFormat::Kindle->value, BookFormat::AppleBooks->value], true);
    }

    private static function isTrackableType(mixed $type): bool
    {
        return in_array($type, [ReferencesIcon::BookOpen->value, ReferencesIcon::Newspaper->value], true);
    }
}
