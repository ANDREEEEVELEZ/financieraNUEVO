<x-filament-panels::page>
    <div class="rounded-xl border border-blue-100 bg-gradient-to-br from-blue-50 via-white to-blue-100 px-4 py-6 shadow-lg sm:px-8 dark:border-gray-700 dark:from-gray-900 dark:via-gray-800 dark:to-gray-900">
        <div class="mb-6 flex flex-wrap items-end gap-4">
            <div class="text-lg font-bold text-blue-700 dark:text-blue-200">Mora persistida</div>

            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div class="flex flex-col">
                    <label for="grupo" class="text-xs font-semibold text-blue-700 dark:text-blue-200">Grupo</label>
                    <input id="grupo" type="text" name="grupo" value="{{ request('grupo') }}" placeholder="Nombre del grupo" class="rounded-lg border border-blue-200 px-3 py-2 text-sm dark:border-blue-500 dark:bg-gray-900 dark:text-white">
                </div>
                <div class="flex flex-col">
                    <label for="estado_mora" class="text-xs font-semibold text-blue-700 dark:text-blue-200">Estado</label>
                    <select id="estado_mora" name="estado_mora" class="rounded-lg border border-blue-200 px-3 py-2 text-sm dark:border-blue-500 dark:bg-gray-900 dark:text-white">
                        <option value="">Todos</option>
                        <option value="pendiente" @selected(request('estado_mora') === 'pendiente')>Pendiente</option>
                        <option value="parcial" @selected(request('estado_mora') === 'parcial')>Parcial</option>
                        <option value="pagada" @selected(request('estado_mora') === 'pagada')>Pagada</option>
                    </select>
                </div>
                <div class="flex flex-col">
                    <label for="desde" class="text-xs font-semibold text-blue-700 dark:text-blue-200">Desde</label>
                    <input id="desde" type="date" name="desde" value="{{ request('desde') }}" class="rounded-lg border border-blue-200 px-3 py-2 text-sm dark:border-blue-500 dark:bg-gray-900 dark:text-white">
                </div>
                <div class="flex flex-col">
                    <label for="hasta" class="text-xs font-semibold text-blue-700 dark:text-blue-200">Hasta</label>
                    <input id="hasta" type="date" name="hasta" value="{{ request('hasta') }}" class="rounded-lg border border-blue-200 px-3 py-2 text-sm dark:border-blue-500 dark:bg-gray-900 dark:text-white">
                </div>
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Filtrar</button>
                @if (request()->hasAny(['grupo', 'estado_mora', 'desde', 'hasta']))
                    <a href="{{ request()->url() }}" class="rounded-lg bg-gray-200 px-4 py-2 text-sm font-semibold text-gray-800 dark:bg-gray-700 dark:text-white">Limpiar</a>
                @endif
            </form>

            <a href="{{ route('moras.exportar.pdf', request()->only(['grupo', 'estado_mora', 'desde', 'hasta'])) }}" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white">
                Exportar PDF
            </a>
        </div>

        @if ($filtros_activos)
            <div class="mb-4 flex flex-wrap gap-2 text-xs">
                @foreach ($filtros_activos as $filtro)
                    <span class="rounded bg-blue-100 px-2 py-1 text-blue-800 dark:bg-blue-900 dark:text-blue-100">{{ $filtro }}</span>
                @endforeach
            </div>
        @endif

        <div class="overflow-x-auto rounded-lg border border-blue-100 bg-white shadow dark:border-gray-700 dark:bg-gray-900">
            <table class="w-full text-sm leading-tight">
                <thead class="bg-gray-200 text-center text-gray-800 dark:bg-gray-700 dark:text-white">
                    <tr>
                        <th class="px-4 py-3 font-semibold">Grupo / Cliente</th>
                        <th class="px-4 py-3 font-semibold">Prestamo</th>
                        <th class="px-4 py-3 font-semibold">N Cuota</th>
                        <th class="px-4 py-3 font-semibold">Monto Cuota</th>
                        <th class="px-4 py-3 font-semibold">Fecha Vencimiento</th>
                        <th class="px-4 py-3 font-semibold">Dias de Atraso</th>
                        <th class="px-4 py-3 font-semibold">Monto Mora</th>
                        <th class="px-4 py-3 font-semibold">Estado</th>
                        <th class="px-4 py-3 font-semibold">Fecha Calculo</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($moras as $mora)
                        @php
                            $cuota = $mora->cuotaIndividual;
                            $prestamo = $cuota?->participacion?->prestamo;
                            $deudor = $prestamo?->grupo?->nombre
                                ?? trim(($cuota?->participacion?->cliente?->persona?->nombre ?? '') . ' ' . ($cuota?->participacion?->cliente?->persona?->apellidos ?? ''));
                        @endphp
                        <tr class="border-b border-blue-100 text-left odd:bg-white even:bg-blue-50/40 dark:border-gray-700 dark:odd:bg-gray-900 dark:even:bg-gray-800">
                            <td class="px-4 py-3 text-gray-800 dark:text-white">{{ $deudor !== '' ? $deudor : '-' }}</td>
                            <td class="px-4 py-3 text-gray-800 dark:text-white">#{{ $prestamo?->id ?? '-' }}</td>
                            <td class="px-4 py-3 text-gray-800 dark:text-white">{{ $cuota?->numero_cuota ?? '-' }}</td>
                            <td class="px-4 py-3 text-gray-800 dark:text-white">S/ {{ $cuota?->monto_total ?? '0.00' }}</td>
                            <td class="px-4 py-3 text-gray-800 dark:text-white">{{ $cuota?->fecha_vencimiento ? \Carbon\Carbon::parse($cuota->fecha_vencimiento)->format('d/m/Y') : '-' }}</td>
                            <td class="px-4 py-3 font-semibold text-red-600 dark:text-red-300">{{ $mora->dias_atraso }}</td>
                            <td class="px-4 py-3 text-pink-700 dark:text-pink-200">S/ {{ $mora->monto_mora }}</td>
                            <td class="px-4 py-3 text-gray-800 dark:text-white">{{ $mora->estado instanceof \App\Enums\EstadoMora ? $mora->estado->label() : ucfirst(str_replace('_', ' ', (string) $mora->estado)) }}</td>
                            <td class="px-4 py-3 text-gray-800 dark:text-white">{{ $mora->fecha_calculo ? \Carbon\Carbon::parse($mora->fecha_calculo)->format('d/m/Y') : '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">No hay moras registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
