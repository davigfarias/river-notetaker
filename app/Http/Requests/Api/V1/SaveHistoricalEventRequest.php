<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\Era;
use App\Enums\HistoricalEventNature;
use App\ValueObjects\HistoricalYear;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Same rules as App\DTO\HistoricalEventForm (Livewire). Used for create and update.
 */
class SaveHistoricalEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'nature' => ['required', Rule::enum(HistoricalEventNature::class)],
            'start_year' => ['required', 'integer', 'min:1', 'max:9999'],
            'start_era' => ['required', Rule::enum(Era::class)],
            'end_year' => ['nullable', 'integer', 'min:1', 'max:9999', $this->endNotBeforeStart(...)],
            'end_era' => ['required_with:end_year', 'nullable', Rule::enum(Era::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Dê um título ao evento.',
            'title.min' => 'O título precisa ter pelo menos 2 caracteres.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
            'description.max' => 'A descrição pode ter no máximo 5000 caracteres.',
            'nature.required' => 'Escolha o tipo do registro.',
            'nature.enum' => 'Escolha um tipo da lista.',
            'start_year.required' => 'Informe o ano de início.',
            'start_year.integer' => 'O ano de início precisa ser um número inteiro.',
            'start_year.min' => 'O ano de início precisa ser entre 1 e 9999.',
            'start_year.max' => 'O ano de início precisa ser entre 1 e 9999.',
            'start_era.required' => 'Escolha a.C. ou d.C. para o início.',
            'start_era.enum' => 'Escolha a.C. ou d.C. para o início.',
            'end_year.integer' => 'O ano de fim precisa ser um número inteiro.',
            'end_year.min' => 'O ano de fim precisa ser entre 1 e 9999.',
            'end_year.max' => 'O ano de fim precisa ser entre 1 e 9999.',
            'end_era.required_with' => 'Escolha a.C. ou d.C. para o fim.',
            'end_era.enum' => 'Escolha a.C. ou d.C. para o fim.',
        ];
    }

    /**
     * @return array{title: string, description: string|null, nature: string, start_year: int|null, start_era: string, end_year: int|null, end_era: string|null}
     */
    public function eventAttributes(): array
    {
        $description = trim($this->string('description')->toString());
        $hasEnd = $this->filled('end_year');

        return [
            'title' => trim($this->string('title')->toString()),
            'description' => $description !== '' ? $description : null,
            'nature' => $this->string('nature')->toString(),
            'start_year' => $this->integer('start_year'),
            'start_era' => $this->string('start_era')->toString(),
            'end_year' => $hasEnd ? $this->integer('end_year') : null,
            'end_era' => $hasEnd ? $this->string('end_era')->toString() : null,
        ];
    }

    private function endNotBeforeStart(string $attribute, mixed $value, Closure $fail): void
    {
        $startEra = Era::tryFrom($this->string('start_era')->toString());
        $endEra = Era::tryFrom($this->string('end_era')->toString());
        $startYear = $this->integer('start_year');

        if ($startYear < 1 || $startEra === null || $endEra === null || ! is_numeric($value) || (int) $value < 1) {
            return;
        }

        $start = new HistoricalYear($startYear, $startEra);
        $end = new HistoricalYear((int) $value, $endEra);

        if ($end->sortKey() < $start->sortKey()) {
            $fail('O ano de fim não pode ser anterior ao ano de início.');
        }
    }
}
