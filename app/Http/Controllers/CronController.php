<?php

namespace App\Http\Controllers;

use App\Models\WalletSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/** Disparador externo (GitHub Actions u otro cron) para hosting sin cron: POST /cron/run con X-Cron-Token. */
class CronController extends Controller
{
    public function run(Request $request): Response
    {
        $given = (string) $request->header('X-Cron-Token', '');
        if ($given === '') {
            abort(401);
        }
        $stored = '';
        try {
            $stored = (string) (WalletSettings::query()->find(1)?->cron_token ?? '');
        } catch (Throwable) {
        }
        abort_if($stored === '' || ! hash_equals($stored, $given), 403);

        Artisan::call('barberpass:booking-reminders');

        return response()->noContent();
    }
}
