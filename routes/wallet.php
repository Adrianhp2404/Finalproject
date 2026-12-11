<?php

use App\Http\Controllers\AppleWebServiceController;
use Illuminate\Support\Facades\Route;

/*
| Web service de PassKit (Apple Wallet). Apple llama a {webServiceURL}/v1/...
| https://developer.apple.com/documentation/walletpasses/adding-a-web-service-to-update-passes
*/
Route::prefix('wallet/apple/v1')->middleware('throttle:apple-ws')->group(function () {
    $device = '{deviceId}';
    Route::post("devices/{$device}/registrations/{passTypeId}/{serial}", [AppleWebServiceController::class, 'register']);
    Route::delete("devices/{$device}/registrations/{passTypeId}/{serial}", [AppleWebServiceController::class, 'unregister']);
    Route::get("devices/{$device}/registrations/{passTypeId}", [AppleWebServiceController::class, 'serials']);
    Route::get('passes/{passTypeId}/{serial}', [AppleWebServiceController::class, 'latest']);
    Route::post('log', [AppleWebServiceController::class, 'log']);
});
