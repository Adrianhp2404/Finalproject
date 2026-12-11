<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\CardController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Wallet\PassRemoval;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $shop = $request->user()->barbershop;
        $q = trim((string) $request->query('q'));

        $customers = Customer::where('barbershop_id', $shop->id)
            ->with('pass')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($q)).'%';
                $digits = preg_replace('/\D+/', '', $q);
                $query->where(function ($w) use ($like, $digits) {
                    $w->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    if (strlen($digits) >= 3) {
                        $w->orWhere('phone', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'q', 'shop'));
    }

    public function show(Request $request, Customer $customer): View
    {
        $this->authorize('view', $customer);
        $customer->load('pass.barbershop', 'pass.referrer.customer');
        $pass = $customer->pass;

        return view('admin.customers.show', [
            'customer' => $customer,
            'pass' => $pass,
            'shop' => $pass->barbershop,
            'transactions' => $pass->transactions()->with('staff')->latest('id')->paginate(25),
            // Enlace temporal para vincular la tarjeta a un móvil nuevo (15 min).
            'claimUrl' => CardController::claimUrl($pass),
            'referrals' => $pass->newQuery()->where('referred_by', $pass->id)->count(),
        ]);
    }

    /** Borrado definitivo del cliente, su tarjeta y su historial (solo el dueño). */
    public function destroy(Customer $customer, PassRemoval $removal): RedirectResponse
    {
        $this->authorize('delete', $customer);
        $name = $customer->name;
        $removal->deleteCustomer($customer);

        return redirect()->route('admin.customers.index')->with('status', "Cliente «{$name}» eliminado junto con su tarjeta y su historial.");
    }
}
