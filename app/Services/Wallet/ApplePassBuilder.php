<?php

namespace App\Services\Wallet;

use App\Models\LoyaltyPass;
use App\Services\Images\BrandImages;
use App\Services\Images\StripRenderer;
use App\Services\PassTokenService;
use RuntimeException;
use ZipArchive;

/**
 * Construye y firma el .pkpass (storeCard) de un pase.
 * Firma: CMS/PKCS#7 separada (DER) del manifest.json con el certificado del
 * Pass Type ID y la cadena WWDR, usando la extensión openssl de PHP.
 */
class ApplePassBuilder
{
    public function __construct(
        private readonly AppleWalletConfig $config,
        private readonly PassTokenService $tokens,
        private readonly StripRenderer $strips,
        private readonly BrandImages $brand,
    ) {}

    public function passJson(LoyaltyPass $pass): array
    {
        $shop = $pass->barbershop;
        $customer = $pass->customer;
        $rgb = fn (string $hex) => vsprintf('rgb(%d, %d, %d)', sscanf($hex, '#%02x%02x%02x'));

        $back = [];
        if ($next = $pass->nextBooking()) {
            $back[] = ['key' => 'next_booking', 'label' => 'Próxima cita', 'value' => $next->walletLabel($shop), 'changeMessage' => '%@'];
            $back[] = ['key' => 'next_booking_link', 'label' => 'Tu cita', 'value' => $next->manageUrl(),
                'attributedValue' => sprintf('<a href="%s">Ver / cambiar mi cita</a>', e($next->manageUrl()))];
        }
        if ($pass->message) {
            $back[] = ['key' => 'promo', 'label' => 'Mensaje de '.$shop->name, 'value' => $pass->message, 'changeMessage' => '%@'];
        }
        $back[] = ['key' => 'status_back', 'label' => 'Progreso', 'value' => $pass->statusText()];
        if ($shop->hoursLines()) {
            $back[] = ['key' => 'hours', 'label' => 'Horario', 'value' => implode("\n", $shop->hoursLines())];
        }
        if ($shop->address) {
            $back[] = array_filter([
                'key' => 'address', 'label' => 'Dirección', 'value' => $shop->address,
                'attributedValue' => $shop->maps_url ? sprintf('<a href="%s">%s</a>', e($shop->maps_url), e($shop->address)) : null,
            ]);
        }
        if ($bookingUrl = $shop->bookingLinkUrl()) {
            $back[] = ['key' => 'booking', 'label' => 'Reservar cita', 'value' => $bookingUrl,
                'attributedValue' => sprintf('<a href="%s">Reservar ahora</a>', e($bookingUrl))];
        }
        if ($shop->review_url) {
            $back[] = ['key' => 'review', 'label' => '¿Te ha gustado?', 'value' => $shop->review_url,
                'attributedValue' => sprintf('<a href="%s">Déjanos tu reseña ⭐</a>', e($shop->review_url))];
        }
        if ($shop->phone) {
            $back[] = ['key' => 'phone', 'label' => 'Teléfono', 'value' => $shop->phone];
        }
        $back[] = ['key' => 'referral', 'label' => 'Invita a un amigo', 'value' => sprintf(
            "Comparte tu código %s o este enlace: %s\nSi viene, ambos ganáis %d sello(s).",
            $pass->referral_code, $pass->referralUrl(), $shop->referral_bonus,
        )];
        $back[] = ['key' => 'card', 'label' => 'Tarjeta web', 'value' => route('card.show', $pass)];
        $back[] = ['key' => 'redeemed', 'label' => 'Premios canjeados', 'value' => (string) $pass->rewards_redeemed];

        $json = [
            'formatVersion' => 1,
            'passTypeIdentifier' => $this->config->passTypeId(),
            'teamIdentifier' => $this->config->teamId(),
            'serialNumber' => $pass->public_id,
            'organizationName' => $shop->name,
            'description' => 'Tarjeta de fidelidad de '.$shop->name,
            'logoText' => $shop->logo_path ? null : $shop->name,
            'foregroundColor' => $rgb($shop->fg_color),
            'backgroundColor' => $rgb($shop->bg_color),
            'labelColor' => $rgb($shop->accent_color),
            'webServiceURL' => url('/wallet/apple'),
            'authenticationToken' => $this->tokens->appleAuthToken($pass->public_id),
            'sharingProhibited' => true,
            'barcodes' => [[
                'format' => 'PKBarcodeFormatQR',
                'message' => $this->tokens->static($pass->public_id),
                'messageEncoding' => 'iso-8859-1',
                'altText' => $pass->shortId(),
            ]],
            'storeCard' => [
                'headerFields' => [[
                    'key' => 'stamps', 'label' => 'SELLOS',
                    'value' => $pass->stamps.'/'.$shop->stamps_required,
                    'changeMessage' => 'Ya tienes %@ sellos',
                ]],
                'secondaryFields' => [
                    ['key' => 'customer', 'label' => 'CLIENTE', 'value' => $customer->name],
                    ['key' => 'reward', 'label' => 'PREMIO', 'value' => $shop->reward_text],
                ],
                'auxiliaryFields' => [[
                    'key' => 'status', 'label' => 'ESTADO', 'value' => $pass->statusText(), 'changeMessage' => '%@',
                ]],
                'backFields' => $back,
            ],
        ];

        if ($shop->hasLocation()) {
            $json['locations'] = [[
                'latitude' => $shop->lat,
                'longitude' => $shop->lng,
                'relevantText' => $pass->isComplete()
                    ? "¡Tu premio te espera en {$shop->name}!"
                    : "Estás cerca de {$shop->name}. Te faltan {$pass->remaining()} sellos.",
            ]];
            $json['maxDistance'] = 300;
        }

        return array_filter($json, fn ($v) => $v !== null);
    }

    /** @return array<string, string> nombre => contenido binario */
    public function files(LoyaltyPass $pass): array
    {
        $shop = $pass->barbershop;
        $files = [
            'pass.json' => json_encode($this->passJson($pass), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'icon.png' => $this->brand->icon($shop, 29),
            'icon@2x.png' => $this->brand->icon($shop, 58),
            'icon@3x.png' => $this->brand->icon($shop, 87),
            'strip.png' => $this->strips->png($shop, $pass->stamps, 1),
            'strip@2x.png' => $this->strips->png($shop, $pass->stamps, 2),
            'strip@3x.png' => $this->strips->png($shop, $pass->stamps, 3),
        ];
        if ($logo = $this->brand->logo($shop, 160, 50)) {
            $files['logo.png'] = $logo;
            $files['logo@2x.png'] = $this->brand->logo($shop, 320, 100);
            $files['logo@3x.png'] = $this->brand->logo($shop, 480, 150);
        }

        return $files;
    }

    /** Devuelve el binario del .pkpass firmado. */
    public function build(LoyaltyPass $pass): string
    {
        $this->config->ensureConfigured();
        $pass->loadMissing('barbershop', 'customer');

        $files = $this->files($pass);
        $manifest = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $files['manifest.json'] = $manifest;
        $files['signature'] = $this->sign($manifest);

        $zipPath = tempnam(sys_get_temp_dir(), 'pkpass');
        try {
            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('No se pudo crear el .pkpass');
            }
            foreach ($files as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->close();

            return (string) file_get_contents($zipPath);
        } finally {
            @unlink($zipPath);
        }
    }

    private function sign(string $manifest): string
    {
        $in = tempnam(sys_get_temp_dir(), 'mf');
        $out = tempnam(sys_get_temp_dir(), 'sig');
        try {
            file_put_contents($in, $manifest);
            $ok = openssl_cms_sign(
                $in,
                $out,
                $this->config->certificatePem(),
                [$this->config->privateKeyPem(), $this->config->keyPassword()],
                [],
                OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY,
                OPENSSL_ENCODING_DER,
                $this->config->wwdrPath(),
            );
            if (! $ok) {
                throw new RuntimeException('Fallo al firmar el pase: '.openssl_error_string());
            }

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }
}
