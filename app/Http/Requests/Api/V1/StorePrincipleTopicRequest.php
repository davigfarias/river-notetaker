<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules as App\DTO\PrincipleTopicForm (Livewire).
 */
class StorePrincipleTopicRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Informe o título do tema.',
            'title.min' => 'O título precisa ter pelo menos 3 caracteres.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
        ];
    }
}
