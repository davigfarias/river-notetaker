<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\Tags;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Same rules as App\DTO\ReadingNoteForm (Livewire), plus a size limit and tags from the fixed list.
 * The chapter note (App\DTO\ChapterNoteForm) reuses it: title required, body optional.
 */
class SaveReadingNoteRequest extends FormRequest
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
        $isChapter = $this->routeIs('api.v1.chapters.note');

        return [
            'title' => [$isChapter ? 'required' : 'nullable', 'string', 'max:255'],
            'body' => [$isChapter ? 'nullable' : 'required', 'string', 'min:3', 'max:100000'],
            'location' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array', 'max:40'],
            'tags.*' => ['string', 'distinct', Rule::in(Tags::query()->pluck('title')->all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Dê um título ao capítulo.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
            'body.required' => 'Escreva a anotação.',
            'body.min' => 'A anotação precisa ter pelo menos 3 caracteres.',
            'body.max' => 'A anotação está grande demais. Divida em partes menores.',
            'location.max' => 'A localização pode ter no máximo 255 caracteres.',
            'tags.*' => 'Escolha as etiquetas da lista.',
        ];
    }

    /**
     * Blank texts become null, like the Livewire forms.
     *
     * @return array{title: string|null, body: string|null, location: string|null, tags: array<int, string>|null}
     */
    public function noteAttributes(): array
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) && trim($this->input($key)) !== '' ? trim($this->input($key)) : null;
        $tags = array_values(array_filter((array) $this->input('tags', []), 'is_string'));

        return [
            'title' => $text('title'),
            'body' => $text('body'),
            'location' => $text('location'),
            'tags' => $tags === [] ? null : $tags,
        ];
    }
}
