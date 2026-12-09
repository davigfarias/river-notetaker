<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults(), 'max:255'],
            'access_token_id' => ['nullable', 'integer', 'exists:access_tokens,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome.',
            'name.max' => 'O nome pode ter no máximo 255 caracteres.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Esse e-mail não é válido.',
            'email.max' => 'O e-mail pode ter no máximo 255 caracteres.',
            'email.unique' => 'Já existe um usuário com esse e-mail.',
            'password.required' => 'Informe a senha.',
            // ponytail: só a regra de tamanho tem mensagem em português; as regras extras de Password::defaults() em produção (maiúscula, símbolo...) saem no idioma padrão até a onda de produção
            'password.min' => 'A senha precisa ter pelo menos :min caracteres.',
            'password.max' => 'A senha pode ter no máximo 255 caracteres.',
            'access_token_id.integer' => 'O access_token_id precisa ser um número.',
            'access_token_id.exists' => 'Esse access_token_id não existe.',
        ];
    }
}
