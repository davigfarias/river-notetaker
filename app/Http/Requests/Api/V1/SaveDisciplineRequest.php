<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\DTO\DisciplinesDTO;
use App\Enums\DisciplineIcon;
use App\Enums\Weekday;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Same rules and messages as the Livewire dashboard (Disciplinas).
 */
class SaveDisciplineRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:3', 'max:100'],
            'icon' => ['required', 'string', Rule::in(DisciplineIcon::options())],
            'period' => ['nullable', 'integer', 'min:1', 'max:12'],
            'code' => ['nullable', 'string', 'max:30'],
            'professor' => ['nullable', 'string', 'max:100'],
            'class_weekday' => ['nullable', 'integer', Rule::enum(Weekday::class)],
            'is_completed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Forneça um título para a sua disciplina',
            'title.min' => 'O título precisa ter pelo menos 3 caracteres',
            'title.max' => 'O título pode ter no máximo 100 caracteres',
            'icon.required' => 'Escolha um ícone na lista',
            'icon.in' => 'Escolha um ícone na lista',
            'period.integer' => 'O período deve ser um número entre 1 e 12',
            'period.min' => 'O período deve ser um número entre 1 e 12',
            'period.max' => 'O período deve ser um número entre 1 e 12',
            'code.max' => 'O código deve ter no máximo 30 caracteres',
            'professor.max' => 'O nome do professor deve ter no máximo 100 caracteres',
            'class_weekday.integer' => 'Escolha um dia da semana válido para a aula',
            'class_weekday.enum' => 'Escolha um dia da semana válido para a aula',
        ];
    }

    public function toDto(?int $id = null): DisciplinesDTO
    {
        $code = trim($this->string('code')->toString());
        $professor = trim($this->string('professor')->toString());

        return new DisciplinesDTO(
            id: $id,
            title: trim($this->string('title')->toString()),
            icon: $this->string('icon')->toString(),
            period: $this->filled('period') ? $this->integer('period') : null,
            code: $code !== '' ? $code : null,
            professor: $professor !== '' ? $professor : null,
            class_weekday: $this->filled('class_weekday') ? $this->integer('class_weekday') : null,
            is_completed: $this->boolean('is_completed'),
        );
    }
}
