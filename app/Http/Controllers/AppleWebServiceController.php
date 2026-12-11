<?php

namespace App\Http\Controllers;

use App\Models\AppleDevice;
use App\Models\LoyaltyPass;
use App\Services\PassTokenService;
use App\Services\Wallet\ApplePassBuilder;
use App\Services\Wallet\AppleWalletConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web service de PassKit: registro de dispositivos y descarga de pases actualizados.
 */
class AppleWebServiceController extends Controller
{
    public function __construct(
        private readonly AppleWalletConfig $config,
        private readonly PassTokenService $tokens,
    ) {}

    public function register(Request $request, string $deviceId, string $passTypeId, string $serial): Response
    {
        $pass = $this->authorizedPass($request, $passTypeId, $serial);
        $pushToken = (string) $request->json('pushToken');
        abort_unless($this->validId($deviceId) && preg_match('/^[a-fA-F0-9]{16,128}$/', $pushToken), 400);

        $device = AppleDevice::updateOrCreate(['device_id' => $deviceId], ['push_token' => $pushToken]);
        $changes = $pass->appleDevices()->syncWithoutDetaching([$device->id]);

        return response()->noContent($changes['attached'] ? 201 : 200);
    }

    public function unregister(Request $request, string $deviceId, string $passTypeId, string $serial): Response
    {
        $pass = $this->authorizedPass($request, $passTypeId, $serial);
        if ($device = AppleDevice::where('device_id', $deviceId)->first()) {
            $pass->appleDevices()->detach($device->id);
            if (! $device->passes()->exists()) {
                $device->delete();
            }
        }

        return response()->noContent(200);
    }

    public function serials(Request $request, string $deviceId, string $passTypeId): Response|JsonResponse
    {
        $this->ensurePassType($passTypeId);
        $device = AppleDevice::where('device_id', $deviceId)->first();
        if (! $device) {
            return response()->noContent(204);
        }

        $query = $device->passes();
        $since = $request->query('passesUpdatedSince');
        if (is_string($since) && ctype_digit($since)) {
            $query->where('passes.updated_at', '>', Carbon::createFromTimestamp((int) $since));
        }
        $passes = $query->get(['passes.public_id', 'passes.updated_at']);

        if ($passes->isEmpty()) {
            return response()->noContent(204);
        }

        return response()->json([
            'serialNumbers' => $passes->pluck('public_id')->values(),
            'lastUpdated' => (string) $passes->max('updated_at')->timestamp,
        ]);
    }

    public function latest(Request $request, string $passTypeId, string $serial, ApplePassBuilder $builder): Response
    {
        $pass = $this->authorizedPass($request, $passTypeId, $serial);

        $since = $request->header('If-Modified-Since');
        if ($since && ($t = strtotime($since)) !== false && $pass->updated_at->timestamp <= $t) {
            return response()->noContent(304);
        }

        return response($builder->build($pass), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Last-Modified' => $pass->updated_at->toRfc7231String(),
        ]);
    }

    public function log(Request $request): Response
    {
        $logs = (array) $request->json('logs', []);
        // Solo el número de entradas y un extracto: pueden contener identificadores.
        Log::info('Apple Wallet log', ['count' => count($logs), 'sample' => mb_substr((string) ($logs[0] ?? ''), 0, 200)]);

        return response()->noContent(200);
    }

    private function authorizedPass(Request $request, string $passTypeId, string $serial): LoyaltyPass
    {
        $this->ensurePassType($passTypeId);
        abort_unless(preg_match('/^[a-f0-9]{32}$/', $serial), 401);

        $header = (string) $request->header('Authorization');
        $token = str_starts_with($header, 'ApplePass ') ? substr($header, 10) : '';
        abort_unless($token !== '' && hash_equals($this->tokens->appleAuthToken($serial), $token), 401);

        return LoyaltyPass::where('public_id', $serial)->firstOrFail();
    }

    private function ensurePassType(string $passTypeId): void
    {
        $this->config->ensureConfigured();
        abort_unless(hash_equals($this->config->passTypeId(), $passTypeId), 404);
    }

    private function validId(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{8,128}$/', $id);
    }
}
