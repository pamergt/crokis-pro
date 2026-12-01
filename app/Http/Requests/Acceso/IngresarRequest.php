<?php

namespace App\Http\Requests\Acceso;

use Illuminate\Foundation\Http\FormRequest;

final class IngresarRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'recordar' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'correo.required' => 'Escribí tu correo.',
            'correo.email' => 'Escribí un correo válido, por ejemplo nombre@taller.com',
            'password.required' => 'Escribí tu contraseña.',
        ];
    }
}
