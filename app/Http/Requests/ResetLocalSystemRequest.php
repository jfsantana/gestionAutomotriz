<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ResetLocalSystemRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('reset-local-system');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'current_password'],
            'confirmation' => ['required', 'string', Rule::in(['BORRAR DATOS DE PRUEBAS'])],
            'understand_deletion' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => 'Introduce tu contraseña actual para autorizar el reinicio.',
            'password.current_password' => 'La contraseña actual no es correcta.',
            'confirmation.required' => 'Escribe BORRAR DATOS DE PRUEBAS para confirmar.',
            'confirmation.in' => 'Debes escribir exactamente BORRAR DATOS DE PRUEBAS.',
            'understand_deletion.accepted' => 'Debes confirmar que entiendes que el borrado es irreversible.',
        ];
    }
}
