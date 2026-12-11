<x-app-layout>
    <x-slot name="title">Clientes</x-slot>
    <x-slot name="header">
        <h2>Clientes</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="GET" class="flex gap-2">
                <input type="search" name="q" value="{{ $q }}" placeholder="Buscar por nombre, teléfono o email" autofocus
                       class="flex-1 rounded-lg border-chrome-300 focus:border-vinyl-500 focus:ring-vinyl-500">
                <button class="rounded-lg bg-vinyl-600 hover:bg-vinyl-700 px-4 py-2 font-semibold text-white">Buscar</button>
            </form>

            <div class="mt-4 overflow-hidden bp-panel ">
                <table class="min-w-full divide-y divide-chrome-100 text-sm">
                    <thead class="bg-chrome-50 text-left text-chrome-500">
                        <tr><th class="px-4 py-2">Cliente</th><th class="px-4 py-2">Contacto</th><th class="px-4 py-2">Sellos</th><th class="px-4 py-2 hidden sm:table-cell">Última visita</th></tr>
                    </thead>
                    <tbody class="divide-y divide-chrome-100">
                        @forelse ($customers as $c)
                            <tr class="hover:bg-chrome-50">
                                <td class="px-4 py-2"><a href="{{ route('admin.customers.show', $c) }}" class="font-medium hover:underline">{{ $c->name }}</a></td>
                                <td class="px-4 py-2 text-chrome-600">{{ $c->phone ?? $c->email }}</td>
                                <td class="px-4 py-2">
                                    <span @class(['font-semibold', 'text-amber-600' => $c->pass && $c->pass->stamps >= $shop->stamps_required])>{{ $c->pass?->stamps ?? 0 }}/{{ $shop->stamps_required }}</span>
                                </td>
                                <td class="px-4 py-2 hidden sm:table-cell text-chrome-500">{{ $c->pass?->last_stamp_at?->diffForHumans() ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-chrome-500">No hay clientes{{ $q ? ' que coincidan' : ' todavía' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $customers->links() }}</div>
        </div>
    </div>
</x-app-layout>
