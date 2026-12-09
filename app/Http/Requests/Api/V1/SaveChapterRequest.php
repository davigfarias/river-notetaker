<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\DTO\ChapterData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules as App\DTO\ChapterForm (Livewire).
 */
class SaveChapterRequest extends FormRequest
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
        return ['title' => ['required', 'string', 'max:255']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Dê um título ao capítulo.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
        ];
    }

    public function toData(): ChapterData
    {
        return new ChapterData(title: trim($this->string('title')->toString()));
    }
}
