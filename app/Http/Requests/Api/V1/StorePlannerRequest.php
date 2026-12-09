<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules and messages as App\DTO\PlannerForm (Livewire).
 */
class StorePlannerRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:80'],
            'objective' => ['nullable', 'string', 'max:500'],
            'target_date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Dê um nome ao planner.',
            'name.max' => 'O nome pode ter no máximo 80 caracteres.',
            'objective.max' => 'O objetivo pode ter no máximo 500 caracteres.',
            'target_date.date' => 'Escolha uma data válida ou deixe em branco.',
        ];
    }

    /**
     * @return array{name: string, objective: string|null, target_date: string|null}
     */
    public function plannerAttributes(): array
    {
        $objective = trim($this->string('objective')->toString());
        $targetDate = $this->string('target_date')->toString();

        return [
            'name' => trim($this->string('name')->toString()),
            'objective' => $objective !== '' ? $objective : null,
            'target_date' => $targetDate !== '' ? $targetDate : null,
        ];
    }
}
