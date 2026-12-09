<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules as App\DTO\SoleAdviceDTO (Livewire), plus a size limit on the advice.
 */
class SavePastoralAdviceRequest extends FormRequest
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
            'category' => ['required', 'string', 'min:3', 'max:100'],
            'advice' => ['required', 'string', 'min:5', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category.required' => 'Informe o tema principal.',
            'category.min' => 'O tema precisa ter pelo menos 3 caracteres.',
            'category.max' => 'O tema pode ter no máximo 100 caracteres.',
            'advice.required' => 'Escreva o conselho.',
            'advice.min' => 'O conselho precisa ter pelo menos 5 caracteres.',
            'advice.max' => 'O conselho pode ter no máximo 5000 caracteres.',
        ];
    }
}
