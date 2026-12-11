<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // La pertenencia a la barbería se comprueba con la policy tras resolver el token.
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:200'],
            'method' => ['nullable', 'in:scanner'],
            'confirm' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'required_if_accepted:confirm', 'uuid'],
        ];
    }
}
