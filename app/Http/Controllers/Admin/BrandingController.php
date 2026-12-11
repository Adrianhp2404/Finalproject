<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBrandingRequest;
use App\Services\Images\BrandImages;
use App\Services\Wallet\WalletNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BrandingController extends Controller
{
    public function edit(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        return view('admin.branding', ['shop' => $shop]);
    }

    public function update(UpdateBrandingRequest $request, BrandImages $images, WalletNotifier $wallet): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $data = $request->safe()->except(['logo', 'icon', 'remove_logo', 'remove_icon']);
        foreach (['bg_color', 'fg_color', 'accent_color'] as $c) {
            $data[$c] = strtoupper($data[$c]);
        }
        $old = [];

        foreach (['logo', 'icon'] as $kind) {
            $column = "{$kind}_path";
            if ($request->hasFile($kind)) {
                $old[] = $shop->{$column};
                $shop->{$column} = $images->store($request->file($kind), $shop, $kind);
            } elseif ($request->boolean("remove_{$kind}")) {
                $old[] = $shop->{$column};
                $shop->{$column} = null;
            }
        }

        DB::transaction(function () use ($shop, $data, $wallet) {
            $shop->fill($data);
            $shop->touch(); // invalida cachés de imágenes aunque solo cambie el logo
            $shop->save();
            $wallet->shopChanged($shop);
        });

        Storage::disk('local')->delete(array_filter($old));

        return redirect()->route('admin.branding.edit')->with('status', 'Diseño guardado. Las tarjetas en Wallet se actualizarán en unos segundos.');
    }

    /** Vuelve a enviar todas las tarjetas de la barbería a Apple/Google Wallet. */
    public function refreshWallet(Request $request, WalletNotifier $wallet): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $count = $wallet->refreshShopCards($shop);
        if ($count === null) {
            return back()->with('warning', 'Ya actualizaste las tarjetas hace poco. Espera unos minutos antes de volver a hacerlo.');
        }

        return back()->with('status', "Actualizando {$count} tarjetas… pueden tardar unos minutos en verse en los móviles.");
    }
}
