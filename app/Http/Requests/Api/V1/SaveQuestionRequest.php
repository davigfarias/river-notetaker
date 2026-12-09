<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\DTO\QuestionData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules as App\DTO\QuestionForm (Livewire).
 */
class SaveQuestionRequest extends FormRequest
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
            'prompt' => ['required', 'string', 'max:2000'],
            'reference_answer' => ['required', 'string', 'max:5000'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'is_cloze' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prompt.required' => 'Escreva a pergunta.',
            'prompt.max' => 'A pergunta pode ter no máximo 2000 caracteres.',
            'reference_answer.required' => 'Escreva a resposta de referência.',
            'reference_answer.max' => 'A resposta pode ter no máximo 5000 caracteres.',
            'keywords.max' => 'As palavras-chave podem ter no máximo 1000 caracteres.',
            'is_cloze.boolean' => 'Use true ou false no modo Cloze.',
        ];
    }

    public function toData(): QuestionData
    {
        $keywords = trim($this->string('keywords')->toString());

        return new QuestionData(
            prompt: trim($this->string('prompt')->toString()),
            referenceAnswer: trim($this->string('reference_answer')->toString()),
            keywords: $keywords !== '' ? $keywords : null,
            isCloze: $this->boolean('is_cloze'),
        );
    }
}
