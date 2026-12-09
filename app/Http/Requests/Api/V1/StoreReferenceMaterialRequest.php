<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\DTO\ReferenceMaterialForm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Same rules as App\DTO\ReferenceMaterialForm (Livewire): the conditional ones come from it.
 */
class StoreReferenceMaterialRequest extends FormRequest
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
            'author' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'min:0', 'max:2100'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:2048'],
            'abnt_reference' => ['nullable', 'string', 'max:2000'],
            ...ReferenceMaterialForm::conditionalRules($this->all()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Informe o título da obra.',
            'title.min' => 'O título precisa ter pelo menos 2 caracteres.',
            'title.max' => 'O título pode ter no máximo 255 caracteres.',
            'author.max' => 'O nome do autor pode ter no máximo 255 caracteres.',
            'year.integer' => 'O ano precisa ser um número, por exemplo 2005.',
            'year.min' => 'O ano precisa ser entre 0 e 2100.',
            'year.max' => 'O ano precisa ser entre 0 e 2100.',
            'type.required' => 'Escolha o tipo da obra.',
            'type.enum' => 'Escolha um tipo da lista.',
            'publisher.max' => 'A editora pode ter no máximo 255 caracteres.',
            'url.url' => 'Digite um endereço completo, começando com https://',
            'url.max' => 'O endereço pode ter no máximo 2048 caracteres.',
            'abnt_reference.max' => 'A referência ABNT pode ter no máximo 2000 caracteres.',
            'book_format.enum' => 'Escolha um formato da lista.',
            'page_count.required' => 'Informe o total de páginas do livro físico.',
            'page_count.*' => 'O total de páginas precisa ser um número entre 1 e 100000.',
            'reader_start_page.required' => 'Informe a página inicial.',
            'reader_start_page.*' => 'A página inicial precisa ser um número entre 1 e 100000.',
            'reader_end_page.required' => 'Informe a página final.',
            'reader_end_page.gt' => 'A página final precisa ser maior que a inicial.',
            'reader_end_page.*' => 'A página final precisa ser um número entre 1 e 100000.',
            'reading_status.enum' => 'Escolha um status de leitura da lista.',
            'reading_started_at.date' => 'Escolha uma data de início válida.',
            'reading_finished_at.date' => 'Escolha uma data de fim válida.',
            'reading_finished_at.after_or_equal' => 'A data de fim não pode ser antes da data de início.',
        ];
    }
}
