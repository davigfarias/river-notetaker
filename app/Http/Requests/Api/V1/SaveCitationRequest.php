<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules as App\DTO\CitationForm (Livewire).
 */
class SaveCitationRequest extends FormRequest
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
            'quote_text' => ['required', 'string', 'min:3', 'max:100000'],
            'location' => ['nullable', 'string', 'max:255'],
            'personal_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quote_text.required' => 'Cole ou digite o trecho citado.',
            'quote_text.min' => 'A citação precisa ter pelo menos 3 caracteres.',
            'quote_text.max' => 'A citação está grande demais. Divida em partes menores.',
            'location.max' => 'A localização pode ter no máximo 255 caracteres.',
            'personal_note.max' => 'A nota pessoal pode ter no máximo 2000 caracteres.',
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function citationAttributes(): array
    {
        $text = fn (string $key): ?string => is_string($this->input($key)) && trim($this->input($key)) !== '' ? trim($this->input($key)) : null;

        return [
            'quote_text' => (string) $text('quote_text'),
            'location' => $text('location'),
            'personal_note' => $text('personal_note'),
        ];
    }
}
