<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Alta de cliente desde /b/{barbería}.
 *  - Nombre y apellidos (mínimo dos palabras).
 *  - Teléfono español obligatorio: exactamente 9 números, sin +34 / 0034, sin espacios.
 *  - Correo electrónico obligatorio (único por barbería; el duplicado se trata como el teléfono duplicado).
 */
class StoreCustomerRequest extends FormRequest
{
    /** Móviles (6, 7) y fijos (8, 9) españoles, sin prefijo internacional. */
    public const PHONE_PATTERN = '^[6789][0-9]{8}$';

    /** Nombre y al menos un apellido (solo letras, guiones y apóstrofos). */
    public const NAME_PATTERN = '^[\pL\pM\'-]{2,}( [\pL\pM\'-]{2,})+$';

    public const EMAIL_RULES = ['required', 'string', 'email:rfc,strict', 'max:120'];

    public const EMAIL_MESSAGES = [
        'email.required' => 'Escribe tu correo electrónico.',
        'email.email' => 'Introduce un correo electrónico válido.',
        'email.max' => 'El correo no puede tener más de 120 caracteres.',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => self::tidyName((string) $this->input('name')),
            // El teléfono NO se limpia: si trae +34, espacios o letras, se rechaza.
            'phone' => trim((string) $this->input('phone')),
            'email' => mb_strtolower(trim((string) $this->input('email'))) ?: null,
            'ref' => strtoupper(trim((string) $this->input('ref'))) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60', 'regex:/'.self::NAME_PATTERN.'/u'],
            'phone' => ['required', 'string', 'regex:/'.self::PHONE_PATTERN.'/'],
            'email' => self::EMAIL_RULES,
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
            'ref' => ['nullable', 'string', 'regex:/^[A-Z0-9]{4,12}$/'],
            'consent' => ['accepted'],
            'website' => ['nullable', 'max:0'], // honeypot anti-bots
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if (! $v->errors()->has('phone')) {
                return;
            }
            // Mensaje concreto para el caso más habitual: prefijo de país.
            $phone = (string) $this->input('phone');
            if (preg_match('/^(\+|00)/', $phone) || preg_match('/^34\d{9}$/', $phone)) {
                $v->errors()->forget('phone');
                $v->errors()->add('phone', 'Escribe solo los 9 números, sin +34.');
            }
        }];
    }

    public function messages(): array
    {
        return self::EMAIL_MESSAGES + [
            'name.required' => 'Escribe tu nombre y apellidos.',
            'name.regex' => 'Escribe tu nombre y apellidos (solo letras).',
            'phone.required' => 'Escribe tu teléfono.',
            'phone.regex' => 'El teléfono deben ser 9 números seguidos, sin +34 ni espacios (ej.: 600123456).',
            'password.required' => 'Elige una contraseña para poder ver tu tarjeta desde otro móvil.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña no puede tener más de 72 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
            'consent.accepted' => 'Necesitamos tu permiso para guardar la tarjeta.',
        ];
    }

    /** @return array{phone: string, email: string} */
    public function contactFields(): array
    {
        return ['phone' => $this->validated('phone'), 'email' => $this->validated('email')];
    }

    /** Espacios normalizados y mayúscula inicial en palabras escritas todo en minúsculas. */
    public static function tidyName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        return implode(' ', array_map(
            fn (string $w) => $w === mb_strtolower($w) && mb_strlen($w) > 2 ? mb_strtoupper(mb_substr($w, 0, 1)).mb_substr($w, 1) : $w,
            $name === '' ? [] : explode(' ', $name),
        ));
    }
}
