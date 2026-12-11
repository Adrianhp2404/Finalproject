<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limpia TODO el texto entrante antes de validar: quita caracteres de control
 * (salvo el salto de línea) y deja los emails en minúsculas y sin espacios.
 * No toca contraseñas, tokens ni claves. La validación de tipo sigue en cada formulario.
 */
class CleanInput
{
    private const SKIP = '/password|token|secret|_key|passphrase|current_password/i';

    public function handle(Request $request, Closure $next): Response
    {
        $request->query->replace($this->clean($request->query->all()));
        if ($request->isJson()) {
            $request->json()->replace($this->clean($request->json()->all()));
        } else {
            $request->request->replace($this->clean($request->request->all()));
        }

        return $next($request);
    }

    private function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SKIP, $key)) {
                continue;
            }
            if (is_array($value)) {
                $data[$key] = $this->clean($value);
            } elseif (is_string($value)) {
                $value = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $value) ?? '';
                if (is_string($key) && str_ends_with(strtolower($key), 'email')) {
                    $value = mb_strtolower(trim($value));
                }
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
