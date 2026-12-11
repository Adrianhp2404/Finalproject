<?php

namespace App\Services\Wallet;

use App\Exceptions\WalletNotConfiguredException;
use App\Models\Barbershop;
use App\Models\LoyaltyPass;
use App\Services\PassTokenService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Google Wallet: una LoyaltyClass por barbería y un LoyaltyObject por pase.
 * Autenticación con cuenta de servicio (JWT RS256 firmado con openssl).
 */
class GoogleWalletService
{
    private ?array $credentials = null;

    /** El último sendObject terminó con un PUT correcto. */
    private bool $lastWasPut = false;

    public function __construct(private readonly PassTokenService $tokens) {}

    public function isConfigured(): bool
    {
        if (AppleWalletConfig::settings()?->hasGoogle()) {
            return true;
        }
        $path = $this->credentialsPath();

        return config('barberpass.google.issuer_id') && $path && is_readable($path);
    }

    /** Issuer ID: el del panel de empresa o, si no hay, el del .env. */
    public function issuerId(): string
    {
        $settings = AppleWalletConfig::settings();

        return (string) ($settings?->hasGoogle() ? $settings->google_issuer_id : config('barberpass.google.issuer_id'));
    }

    /** Comprobación real contra Google: token OAuth + lectura del emisor. */
    public function verify(): array
    {
        $this->ensureConfigured();
        $res = $this->client()->get('/issuer/'.$this->issuerId());
        if ($res->successful()) {
            return ['ok' => true, 'message' => 'Conectado con Google Wallet. Emisor: '.($res->json('name') ?: $this->issuerId()).'.'];
        }

        return ['ok' => false, 'message' => match ($res->status()) {
            403 => 'Google rechaza el acceso: invita el email de la cuenta de servicio como usuario del emisor en Google Pay & Wallet Console.',
            404 => 'No existe un emisor con ese Issuer ID.',
            default => 'Google respondió '.$res->status().': '.mb_substr((string) $res->json('error.message'), 0, 200),
        }];
    }

    public function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new WalletNotConfiguredException('google');
        }
    }

    public function classId(Barbershop $shop): string
    {
        return $this->issuerId().'.'.config('barberpass.google.class_prefix').'shop_'.$shop->id;
    }

    public function objectId(LoyaltyPass $pass): string
    {
        return $this->issuerId().'.'.$pass->public_id;
    }

    public function classPayload(Barbershop $shop): array
    {
        $payload = [
            'id' => $this->classId($shop),
            'issuerName' => $shop->name,
            'programName' => 'Tarjeta de fidelidad',
            'programLogo' => ['sourceUri' => ['uri' => route('brand.icon', ['barbershop' => $shop, 'size' => 660, 'v' => $shop->updated_at?->timestamp])]],
            'hexBackgroundColor' => $shop->bg_color,
            'reviewStatus' => 'UNDER_REVIEW',
            'countryCode' => 'ES',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
        ];
        if ($shop->hasLocation()) {
            $payload['locations'] = [['latitude' => $shop->lat, 'longitude' => $shop->lng]];
        }

        return $payload;
    }

    /** Botón destacado en el frente del pase (appLinkData); null si la barbería no tiene enlace de reservas. */
    public function appLinkData(Barbershop $shop): ?array
    {
        $url = $shop->bookingLinkUrl();
        if (! $url) {
            return null;
        }
        $text = ['defaultValue' => ['language' => 'es-ES', 'value' => 'Reservar cita']];

        return ['webAppLinkInfo' => [
            'title' => $text,
            'description' => $text,
            'appTarget' => ['targetUri' => ['uri' => $url, 'description' => 'Reservar cita']],
        ]];
    }

    /** @param bool $withAppLink false en el JWT "Añadir a Wallet": ahí un campo inválido rompería el alta sin posible reintento. */
    public function objectPayload(LoyaltyPass $pass, bool $withAppLink = true): array
    {
        $shop = $pass->barbershop;
        $modules = [['id' => 'reward', 'header' => 'Premio', 'body' => $shop->reward_text]];
        if ($shop->hoursLines()) {
            $modules[] = ['id' => 'hours', 'header' => 'Horario', 'body' => implode("\n", $shop->hoursLines())];
        }
        $next = $pass->nextBooking();
        if ($next) {
            array_unshift($modules, ['id' => 'next_booking', 'header' => 'Próxima cita', 'body' => $next->walletLabel($shop)]);
        }
        $modules[] = ['id' => 'referral', 'header' => 'Invita a un amigo', 'body' => "Código {$pass->referral_code}: si viene, ambos ganáis {$shop->referral_bonus} sello(s)."];

        $links = [['uri' => route('card.show', $pass), 'description' => 'Tarjeta web', 'id' => 'card']];
        if ($shop->maps_url) {
            $links[] = ['uri' => $shop->maps_url, 'description' => $shop->address ?: 'Cómo llegar', 'id' => 'maps'];
        }
        if ($next) {
            $links[] = ['uri' => $next->manageUrl(), 'description' => 'Ver / cambiar mi cita', 'id' => 'next_booking'];
        }
        if ($bookingUrl = $shop->bookingLinkUrl()) {
            $links[] = ['uri' => $bookingUrl, 'description' => 'Reservar cita', 'id' => 'booking'];
        }
        if ($shop->review_url) {
            $links[] = ['uri' => $shop->review_url, 'description' => 'Déjanos tu reseña', 'id' => 'review'];
        }
        if ($shop->phone) {
            $links[] = ['uri' => 'tel:'.preg_replace('/[^\d+]/', '', $shop->phone), 'description' => 'Llamar', 'id' => 'phone'];
        }

        $payload = [
            'id' => $this->objectId($pass),
            'classId' => $this->classId($shop),
            'state' => 'ACTIVE',
            'accountId' => $pass->shortId(),
            'accountName' => $pass->customer->name,
            'loyaltyPoints' => ['label' => 'Sellos', 'balance' => ['string' => $pass->stamps.'/'.$shop->stamps_required]],
            'secondaryLoyaltyPoints' => ['label' => 'Premios', 'balance' => ['int' => $pass->rewards_redeemed]],
            'barcode' => ['type' => 'QR_CODE', 'value' => $this->tokens->static($pass->public_id), 'alternateText' => $pass->shortId()],
            'heroImage' => ['sourceUri' => ['uri' => route('strip', ['pass' => $pass, 's' => 3, 'v' => $pass->version])]],
            'hexBackgroundColor' => $shop->bg_color,
            'textModulesData' => $modules,
            'linksModuleData' => ['uris' => $links],
        ];
        if ($withAppLink && $appLink = $this->appLinkData($shop)) {
            $payload['appLinkData'] = $appLink;
        }
        if ($shop->hasLocation()) {
            $payload['locations'] = [['latitude' => $shop->lat, 'longitude' => $shop->lng]];
        }

        return $payload;
    }

    /** Enlace "Añadir a Google Wallet" (JWT firmado con clase + objeto). */
    public function saveUrl(LoyaltyPass $pass): string
    {
        $this->ensureConfigured();
        $pass->loadMissing('barbershop', 'customer');
        $creds = $this->credentials();

        $jwt = $this->jwt([
            'iss' => $creds['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [config('app.url')],
            'payload' => [
                'loyaltyClasses' => [$this->classPayload($pass->barbershop)],
                'loyaltyObjects' => [$this->objectPayload($pass, false)],
            ],
        ]);

        return 'https://pay.google.com/gp/v/save/'.$jwt;
    }

    /** Crea o actualiza la clase de la barbería. */
    public function syncClass(Barbershop $shop): void
    {
        $this->ensureConfigured();
        $id = $this->classId($shop);
        $res = $this->client()->patch("/loyaltyClass/{$id}", $this->classPayload($shop));
        if ($res->status() === 404) {
            $res = $this->client()->post('/loyaltyClass', $this->classPayload($shop));
        }
        $res->throw();
    }

    /**
     * Actualiza el objeto del pase (si el cliente ya lo guardó) y, opcionalmente,
     * añade un mensaje con notificación (TEXT_AND_NOTIFY).
     */
    public function syncObject(LoyaltyPass $pass, ?array $message = null): bool
    {
        $this->ensureConfigured();
        $pass->loadMissing('barbershop', 'customer');
        $id = $this->objectId($pass);

        $payload = $this->objectPayload($pass);
        $hadLink = isset($payload['appLinkData']);
        $usePut = ! $hadLink && $pass->google_app_link;
        $res = $this->sendObject($id, $payload, $usePut);
        if ($res->status() === 404) {
            return false; // El cliente aún no lo ha añadido a Google Wallet.
        }
        if ($res->status() === 400 && stripos($res->body(), 'appLinkData') !== false && isset($payload['appLinkData'])) {
            // Un desajuste de esquema en el botón nunca debe impedir actualizar el pase.
            Log::warning('Google Wallet rechazó appLinkData; se actualiza el pase sin el botón.', ['pass_id' => $pass->id]);
            unset($payload['appLinkData']);
            $hadLink = false;
            $res = $this->sendObject($id, $payload);
        }
        if ($res->status() === 400 && str_contains($res->body(), 'Image cannot be loaded')) {
            // Google no pudo descargar la imagen (p. ej. el hosting tardó o cortó la conexión):
            // los sellos se actualizan igual, sin cambiar la imagen.
            Log::warning('Google Wallet no pudo cargar la imagen del pase; se actualiza sin ella.', ['pass_id' => $pass->id]);
            unset($payload['heroImage']);
            $res = $this->sendObject($id, $payload);
        }
        $res->throw();

        // google_app_link: el objeto puede llevar un botón. Solo un PUT correcto (o un PATCH con botón) lo cambia.
        $flag = $hadLink ? true : ($usePut && $res->successful() && $this->lastWasPut ? false : (bool) $pass->google_app_link);
        if ($flag !== (bool) $pass->google_app_link) {
            LoyaltyPass::query()->whereKey($pass->id)->toBase()->update(['google_app_link' => $flag]);
            $pass->google_app_link = $flag;
        }

        if ($message) {
            $this->client()->post("/loyaltyObject/{$id}/addMessage", ['message' => [
                'id' => 'msg_'.$pass->version,
                'header' => mb_substr($message['header'], 0, 60),
                'body' => mb_substr($message['body'], 0, 200),
                'messageType' => 'TEXT_AND_NOTIFY',
            ]])->throw();
        }

        return true;
    }

    /**
     * PATCH, salvo que el pase tenga (según google_app_link) un botón antiguo que hay que borrar y ahora
     * no haya enlace: entonces PUT (reemplaza el objeto entero). Si el PUT falla (4xx/5xx o excepción),
     * se registra un aviso y se vuelve al PATCH sin appLinkData para que la actualización no se pierda.
     */
    private function sendObject(string $id, array $payload, bool $put = false): Response
    {
        $this->lastWasPut = false;
        if ($put && ! isset($payload['appLinkData'])) {
            try {
                $res = $this->client()->put("/loyaltyObject/{$id}", $payload);
                if ($res->status() === 404 || $res->successful()) {
                    $this->lastWasPut = $res->successful();

                    return $res;
                }
                Log::warning('Google Wallet rechazó el PUT del pase; se reintenta con PATCH.', ['status' => $res->status()]);
            } catch (Throwable $e) {
                Log::warning('Falló el PUT del pase en Google Wallet; se reintenta con PATCH.', ['error' => mb_substr($e->getMessage(), 0, 200)]);
            }
        }

        return $this->client()->patch("/loyaltyObject/{$id}", $payload);
    }

    /** Marca el pase como caducado en Google Wallet (si el cliente lo había guardado). */
    public function expireObject(LoyaltyPass $pass): void
    {
        $this->ensureConfigured();
        $res = $this->client()->patch('/loyaltyObject/'.$this->objectId($pass), ['state' => 'EXPIRED']);
        if ($res->status() !== 404) {
            $res->throw();
        }
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(config('barberpass.google.api'))
            ->withToken($this->accessToken())
            ->acceptJson()
            ->timeout(15);
    }

    private function accessToken(): string
    {
        return Cache::remember('google-wallet-token:'.md5($this->credentials()['client_email']), now()->addMinutes(50), function () {
            $creds = $this->credentials();
            $assertion = $this->jwt([
                'iss' => $creds['client_email'],
                'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => time(),
                'exp' => time() + 3600,
            ]);

            return Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ])->throw()->json('access_token');
        });
    }

    private function jwt(array $claims): string
    {
        $creds = $this->credentials();
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        if (! empty($creds['private_key_id'])) {
            $header['kid'] = $creds['private_key_id'];
        }
        $input = $b64(json_encode($header)).'.'.$b64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        if (! openssl_sign($input, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('No se pudo firmar el JWT de Google Wallet.');
        }

        return $input.'.'.$b64($signature);
    }

    private function credentials(): array
    {
        if ($this->credentials === null) {
            $settings = AppleWalletConfig::settings();
            $raw = $settings?->hasGoogle() ? $settings->google_service_account : (string) @file_get_contents((string) $this->credentialsPath());
            $data = json_decode((string) $raw, true);
            if (! is_array($data) || empty($data['client_email']) || empty($data['private_key'])) {
                throw new WalletNotConfiguredException('google');
            }
            $this->credentials = $data;
        }

        return $this->credentials;
    }

    private function credentialsPath(): ?string
    {
        $p = config('barberpass.google.service_account');
        if (! $p) {
            return null;
        }

        return preg_match('#^([a-zA-Z]:)?[\\\\/]#', $p) ? $p : base_path($p);
    }
}
