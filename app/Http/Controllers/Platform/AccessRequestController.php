<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AccessRequest;
use Illuminate\Http\RedirectResponse;

class AccessRequestController extends Controller
{
    public function handle(AccessRequest $accessRequest): RedirectResponse
    {
        $accessRequest->forceFill(['handled_at' => $accessRequest->handled_at ? null : now()])->save();

        return back();
    }

    public function destroy(AccessRequest $accessRequest): RedirectResponse
    {
        $accessRequest->delete();

        return back()->with('status', 'Solicitud eliminada.');
    }
}
