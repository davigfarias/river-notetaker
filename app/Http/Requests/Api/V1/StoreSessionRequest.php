<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreSessionRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'Esse e-mail não é válido.',
            'email.max' => 'O e-mail pode ter no máximo 255 caracteres.',
            'password.required' => 'Informe a senha.',
            'password.max' => 'A senha pode ter no máximo 255 caracteres.',
            'device_name.max' => 'O nome do dispositivo pode ter no máximo 100 caracteres.',
        ];
    }
}
