<?php

namespace App\Http\Requests\Booking;

use App\Http\Requests\StoreCustomerRequest;
use App\Models\Barbershop;
use App\Services\Booking\Availability;
use App\Support\CardCookie;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Reserva pública. Si el navegador tiene la tarjeta de esta barbería, el cliente se toma de ella
 * (no se piden nombre ni teléfono); si no, se piden con las mismas reglas que el alta de tarjeta.
 */
class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function shop(): Barbershop
    {
        return $this->route('barbershop');
    }

    /** Tarjeta de este navegador (si la hay). */
    public function cardCustomer()
    {
        $pass = CardCookie::passFor($this, $this->shop());

        return $pass?->customer;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => StoreCustomerRequest::tidyName((string) $this->input('name')),
            // El teléfono NO se limpia: con +34, espacios o letras se rechaza, igual que en el alta.
            'phone' => trim((string) $this->input('phone')),
            'email' => mb_strtolower(trim((string) $this->input('email'))) ?: null,
            'staff_id' => $this->input('staff_id') ?: null,
        ]);
    }

    public function rules(): array
    {
        $shop = $this->shop();
        $hasCard = $this->cardCustomer() !== null;

        return [
            'service_id' => ['required', 'integer', 'min:1', Rule::exists('services', 'id')->where('barbershop_id', $shop->id)->where('active', true)],
            'staff_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('barbershop_id', $shop->id)
                ->whereIn('role', Availability::staffRoles())->where('accepts_bookings', true)],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'name' => [$hasCard ? 'nullable' : 'required', 'string', 'max:60', 'regex:/'.StoreCustomerRequest::NAME_PATTERN.'/u'],
            'phone' => [$hasCard ? 'nullable' : 'required', 'string', 'regex:/'.StoreCustomerRequest::PHONE_PATTERN.'/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:120'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            'website' => ['nullable', 'max:0'], // honeypot
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->has('phone')) {
                $phone = (string) $this->input('phone');
                if (preg_match('/^(\+|00)/', $phone) || preg_match('/^34\d{9}$/', $phone)) {
                    $v->errors()->forget('phone');
                    $v->errors()->add('phone', 'Escribe solo los 9 números, sin +34.');
                }
            }
            if (! $v->errors()->hasAny(['date', 'time']) && $this->startsAtUtc()->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
                $v->errors()->add('date', 'Elige una fecha y hora futuras.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'service_id.*' => 'Elige un servicio válido.',
            'staff_id.exists' => 'Ese barbero no está disponible.',
            'date.*' => 'Elige un día.',
            'time.*' => 'Elige una hora.',
            'name.required' => 'Escribe tu nombre y apellidos.',
            'name.regex' => 'Escribe tu nombre y apellidos (solo letras).',
            'phone.required' => 'Escribe tu teléfono.',
            'phone.regex' => 'El teléfono deben ser 9 números seguidos, sin +34 ni espacios (ej.: 600123456).',
            'email.email' => 'Introduce un email válido o déjalo vacío.',
            'idempotency_key.*' => 'Recarga la página e inténtalo de nuevo.',
        ];
    }

    /** Instante de inicio en UTC a partir de fecha y hora locales de la barbería. */
    public function startsAtUtc(): CarbonImmutable
    {
        return self::toUtc($this->shop(), (string) $this->input('date'), (string) $this->input('time'));
    }

    public static function toUtc(Barbershop $shop, string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse("{$date} {$time}", $shop->bookingTimezone())->utc();
    }

    /** @return array{name: string, phone: ?string, email: ?string, customer_id: ?int} */
    public function client(): array
    {
        if ($customer = $this->cardCustomer()) {
            return ['name' => $customer->name, 'phone' => $customer->phone, 'email' => $customer->email, 'customer_id' => $customer->id];
        }

        return ['name' => $this->validated('name'), 'phone' => $this->validated('phone'), 'email' => $this->validated('email'), 'customer_id' => null];
    }
}
