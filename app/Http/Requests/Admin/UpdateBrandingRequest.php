<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBrandingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->user()->barbershop);
    }

    public function rules(): array
    {
        $color = ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $image = ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:1024'];

        return [
            'name' => ['required', 'string', 'max:80', 'regex:/^[^<>]*$/'],
            'bg_color' => $color,
            'fg_color' => $color,
            'accent_color' => $color,
            'stamps_required' => ['required', 'integer', 'between:4,12'],
            'reward_text' => ['required', 'string', 'max:80', 'regex:/^[^<>]*$/'],
            'cooldown_hours' => ['required', 'integer', 'between:0,168'],
            'referral_bonus' => ['required', 'integer', 'between:0,3'],
            'reminder_days' => ['required', 'integer', 'between:0,365'],
            'hours' => ['nullable', 'string', 'max:500', 'regex:/^[^<>]*$/'],
            'address' => ['nullable', 'string', 'max:160', 'regex:/^[^<>]*$/'],
            'maps_url' => ['nullable', 'url:https', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[\d\s().-]{6,30}$/'],
            'booking_url' => ['nullable', 'url:https', 'max:500'],
            'review_url' => ['nullable', 'url:https', 'max:500', function (string $attribute, mixed $value, \Closure $fail) {
                // Sin usuario/contraseña en la URL (https://user:pass@...).
                if (is_string($value) && (parse_url($value, PHP_URL_USER) !== null || parse_url($value, PHP_URL_PASS) !== null)) {
                    $fail('El enlace de reseñas no puede llevar usuario ni contraseña.');
                }
            }],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'logo' => $image,
            'icon' => $image,
            'remove_logo' => ['nullable', 'boolean'],
            'remove_icon' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'bg_color' => 'color de fondo', 'fg_color' => 'color de texto', 'accent_color' => 'color de acento',
            'stamps_required' => 'número de sellos', 'reward_text' => 'premio', 'cooldown_hours' => 'cooldown',
            'maps_url' => 'enlace de Google Maps', 'booking_url' => 'enlace de reservas', 'review_url' => 'enlace de reseñas',
        ];
    }
}
