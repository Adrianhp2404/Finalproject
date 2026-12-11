<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoyaltyPass;
use App\Services\PromoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PromoController extends Controller
{
    public function create(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        return view('admin.promos', [
            'shop' => $shop,
            'customers' => $shop->customers()->orderBy('name')->get(['id', 'name']),
            'preselected' => $request->integer('cliente') ?: null,
        ]);
    }

    public function store(Request $request, PromoService $promos): RedirectResponse
    {
        $shop = $request->user()->barbershop;
        $this->authorize('update', $shop);

        $data = $request->validate([
            'header' => ['nullable', 'string', 'max:60', 'regex:/^[^<>]*$/'],
            'body' => ['required', 'string', 'min:3', 'max:200', 'regex:/^[^<>]*$/'],
            'target' => ['required', 'string', 'in:all,customer'],
            'customer_id' => ['nullable', 'required_if:target,customer', 'integer',
                Rule::exists('customers', 'id')->where('barbershop_id', $shop->id)],
        ]);

        if ($data['target'] === 'customer') {
            $pass = LoyaltyPass::where('barbershop_id', $shop->id)->where('customer_id', $data['customer_id'])->firstOrFail();
            $this->authorize('message', $pass);
            $promos->sendToPass($pass, $data['body'], $data['header'] ?? null);
            $count = 1;
        } else {
            $count = $promos->sendToShop($shop, $data['body'], $data['header'] ?? null);
        }

        return back()->with('status', "Mensaje enviado a {$count} tarjeta(s).");
    }
}
