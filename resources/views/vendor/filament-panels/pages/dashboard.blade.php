@php
    $user = \Filament\Facades\Filament::auth()->user();
    $esAdministrativo = $user?->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos']) ?? false;
    $esSuperAdmin = $user?->hasRole('super_admin') ?? false;

    $accesos = [];

    if ($user !== null && $user->can('viewAny', \App\Models\Prestamo::class)) {
        $accesos[] = [
            'titulo' => 'Préstamos',
            'detalle' => 'Cartera de préstamos y contratos aprobados.',
            'url' => route('filament.dashboard.resources.prestamos.index'),
            'icono' => 'heroicon-o-banknotes',
        ];
    }

    if ($user !== null && $user->can('viewAny', \App\Models\Pago::class)) {
        $accesos[] = [
            'titulo' => 'Pagos',
            'detalle' => 'Cobros registrados y reversiones.',
            'url' => route('filament.dashboard.resources.pagos.index'),
            'icono' => 'heroicon-o-receipt-percent',
        ];
    }

    if ($esAdministrativo) {
        $accesos[] = [
            'titulo' => 'Movimientos',
            'detalle' => 'Ingresos y egresos registrados por los servicios.',
            'url' => route('filament.dashboard.resources.movimiento-financieros.index'),
            'icono' => 'heroicon-o-arrows-right-left',
        ];
    }

    if ($user !== null && $user->can('viewAny', \App\Models\Grupo::class)) {
        $accesos[] = [
            'titulo' => 'Grupos',
            'detalle' => 'Grupos de la cartera e integrantes.',
            'url' => route('filament.dashboard.resources.grupos.index'),
            'icono' => 'heroicon-o-user-group',
        ];
    }

    if ($user !== null && $user->can('viewAny', \App\Models\Cliente::class)) {
        $accesos[] = [
            'titulo' => 'Clientes',
            'detalle' => 'Clientes y sus datos de contacto.',
            'url' => route('filament.dashboard.resources.clientes.index'),
            'icono' => 'heroicon-o-users',
        ];
    }

    if ($esAdministrativo) {
        $accesos[] = [
            'titulo' => 'Asesores',
            'detalle' => 'Asesores y su cartera asignada.',
            'url' => route('filament.dashboard.resources.asesors.index'),
            'icono' => 'heroicon-o-identification',
        ];
    }

    if ($esSuperAdmin) {
        $accesos[] = [
            'titulo' => 'Usuarios',
            'detalle' => 'Usuarios del panel y sus roles.',
            'url' => route('filament.dashboard.resources.users.index'),
            'icono' => 'heroicon-o-key',
        ];
    }
@endphp

<x-filament-panels::page class="fi-dashboard-page">
    <div class="mb-8 rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <h2 class="text-2xl font-bold text-gray-900 dark:text-gray-100">
            Bienvenido, {{ $user?->name ?? 'usuario' }}
        </h2>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ $user?->email }}
        </p>

        @if ($user !== null)
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($user->getRoleNames() as $rol)
                    <span class="inline-flex items-center rounded-full bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-700 dark:bg-primary-900/40 dark:text-primary-200">
                        {{ $rol }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($accesos as $acceso)
            <a
                href="{{ $acceso['url'] }}"
                class="group rounded-2xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-primary-400 hover:shadow-md dark:border-gray-700 dark:bg-gray-800"
            >
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-50 text-primary-600 dark:bg-primary-900/40 dark:text-primary-300">
                        <x-filament::icon :icon="$acceso['icono']" class="h-5 w-5" />
                    </span>
                    <h3 class="font-semibold text-gray-900 dark:text-gray-100">{{ $acceso['titulo'] }}</h3>
                </div>
                <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">{{ $acceso['detalle'] }}</p>
            </a>
        @endforeach
    </div>

    @if ($accesos === [])
        <p class="mt-6 text-sm text-gray-600 dark:text-gray-400">
            Tu usuario no tiene módulos habilitados. Contactá a un administrador.
        </p>
    @endif
</x-filament-panels::page>
