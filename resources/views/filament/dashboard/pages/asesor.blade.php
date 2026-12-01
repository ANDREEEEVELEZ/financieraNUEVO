<x-filament-panels::page>
    @if ($mensaje)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
            {{ $mensaje }}
        </div>
    @endif

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Grupos</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">{{ $totalGrupos }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Clientes</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">{{ $totalClientes }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Prestamos</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">{{ $totalPrestamos }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Pagos registrados</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">{{ $totalPagos }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Saldo capital</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">S/ {{ $totalSaldoCapital }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Saldo interes</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">S/ {{ $totalSaldoInteres }}</div>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
            <div class="text-xs font-semibold uppercase text-gray-500">Mora pendiente</div>
            <div class="text-2xl font-bold text-gray-900 dark:text-white">S/ {{ $totalMora }}</div>
        </div>
    </div>

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow dark:border-gray-700 dark:bg-gray-900">
        <div class="flex flex-col">
            <label for="desde" class="text-sm font-semibold text-gray-700 dark:text-gray-300">Desde</label>
            <input id="desde" type="date" name="desde" value="{{ request('desde') }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white">
        </div>
        <div class="flex flex-col">
            <label for="hasta" class="text-sm font-semibold text-gray-700 dark:text-gray-300">Hasta</label>
            <input id="hasta" type="date" name="hasta" value="{{ request('hasta') }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white">
        </div>
        <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">
            Filtrar
        </button>
    </form>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow dark:border-gray-700 dark:bg-gray-900">
        <table class="w-full text-sm">
            <thead class="bg-gray-100 text-left text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                <tr>
                    <th class="px-4 py-3">Prestamo</th>
                    <th class="px-4 py-3">Tipo</th>
                    <th class="px-4 py-3">Grupo</th>
                    <th class="px-4 py-3">Cliente</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3 text-right">Monto total</th>
                    <th class="px-4 py-3 text-right">Saldo capital</th>
                    <th class="px-4 py-3 text-right">Saldo interes</th>
                    <th class="px-4 py-3 text-right">Pagos</th>
                    <th class="px-4 py-3 text-right">Mora</th>
                    <th class="px-4 py-3">Estado mora</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                @forelse ($prestamos as $prestamo)
                    @php
                        $cliente = trim(($prestamo->cliente_nombre ?? $prestamo->participante_nombre ?? '') . ' ' . ($prestamo->cliente_apellidos ?? $prestamo->participante_apellidos ?? ''));
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-gray-900 dark:text-white">#{{ $prestamo->prestamo_id }}</td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ ucfirst($prestamo->tipo) }}</td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ $prestamo->grupo_nombre ?? 'Sin grupo' }}</td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ $cliente ?: 'Sin cliente' }}</td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ ucfirst($prestamo->prestamo_estado) }}</td>
                        <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-200">S/ {{ $prestamo->monto_total }}</td>
                        <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-200">S/ {{ $prestamo->saldo_capital }}</td>
                        <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-200">S/ {{ $prestamo->saldo_interes }}</td>
                        <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-200">S/ {{ $prestamo->pagos_total }}</td>
                        <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-200">S/ {{ $prestamo->mora_pendiente }}</td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-200">
                            {{ $prestamo->mora_estado ? ucfirst(str_replace('_', ' ', $prestamo->mora_estado)) : 'Sin mora' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="px-4 py-6 text-center text-gray-500">No hay prestamos en esta cartera.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
