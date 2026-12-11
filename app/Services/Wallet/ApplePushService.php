<?php

namespace App\Services\Wallet;

use App\Models\AppleDevice;
use App\Models\LoyaltyPass;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Notifica a Apple (APNs HTTP/2, certificado del pase) que un pase cambió.
 * El payload es vacío: el dispositivo pide el pase nuevo al web service, y
 * si cambió un campo con `changeMessage` muestra la notificación en pantalla.
 */
class ApplePushService
{
    public function __construct(private readonly AppleWalletConfig $config) {}

    public function push(LoyaltyPass $pass): int
    {
        if (! $this->config->isConfigured()) {
            return 0;
        }

        $sent = 0;
        $cert = $this->config->certificateFile();
        $key = $this->config->privateKeyFile();
        foreach ($pass->appleDevices()->get() as $device) {
            $sent += $this->send($device, $cert, $key) ? 1 : 0;
        }

        return $sent;
    }

    private function send(AppleDevice $device, string $cert, string $key): bool
    {
        $response = Http::withOptions([
            'version' => 2.0,
            'cert' => [$cert, $this->config->keyPassword()],
            'ssl_key' => [$key, $this->config->keyPassword()],
        ])
            ->withHeaders(['apns-topic' => $this->config->passTypeId()])
            ->timeout(10)
            ->withBody('{}', 'application/json')
            ->post($this->config->apnsHost().'/3/device/'.$device->push_token);

        if ($response->status() === 410) {
            // El dispositivo ya no acepta notificaciones de este pase.
            $device->delete();

            return false;
        }

        if (! $response->successful()) {
            Log::warning('APNs push fallido', ['status' => $response->status(), 'reason' => $response->json('reason')]);
            $response->throwIf($response->serverError());

            return false;
        }

        return true;
    }
}
