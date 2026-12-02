<?php

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\AsesorResource\Pages\CreateAsesor;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\CreateCliente;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\EditCliente;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\ListClientes;
use App\Filament\Dashboard\Resources\GrupoResource\Pages\CreateGrupo;
use App\Filament\Dashboard\Resources\GrupoResource\Pages\EditGrupo;
use App\Filament\Dashboard\Resources\GrupoResource\Pages\ListGrupos;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\User;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));

    foreach (['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->createPortfolio = function (string $dniAsesor, string $dniCliente, string $suffix): array {
        $personaAsesor = Persona::factory()->create([
            'dni' => $dniAsesor,
            'nombre' => 'Asesor'.$suffix,
            'apellidos' => 'Cartera'.$suffix,
            'correo' => "asesor{$suffix}@example.test",
        ]);

        $user = User::factory()->create([
            'email' => "usuario{$suffix}@example.test",
        ]);
        $user->assignRole('Asesor');

        $asesor = Asesor::factory()->create([
            'persona_id' => $personaAsesor->id,
            'user_id' => $user->id,
            'estado' => EstadoRegistro::Activo->value,
        ]);

        $personaCliente = Persona::factory()->create([
            'dni' => $dniCliente,
            'nombre' => 'Cliente'.$suffix,
            'apellidos' => 'Persona'.$suffix,
            'correo' => "cliente{$suffix}@example.test",
        ]);

        $cliente = Cliente::factory()->create([
            'persona_id' => $personaCliente->id,
            'asesor_id' => $asesor->id,
            'estado' => EstadoRegistro::Activo->value,
        ]);

        return compact('user', 'asesor', 'cliente', 'personaAsesor', 'personaCliente');
    };

    $this->createSuperAdmin = function (): User {
        $user = User::factory()->create([
            'email' => 'super@example.test',
        ]);
        $user->assignRole('super_admin');

        return $user;
    };
});

it('registra un asesor con su persona y su usuario desde el formulario', function (): void {
    $admin = ($this->createSuperAdmin)();

    Livewire::actingAs($admin)
        ->test(CreateAsesor::class)
        ->fillForm([
            'persona' => [
                'dni' => '12345678',
                'nombre' => 'Ada',
                'apellidos' => 'Lovelace',
                'sexo' => 'Femenino',
                'fecha_nacimiento' => '1990-01-01',
                'celular' => '987654321',
                'correo' => 'ada@example.test',
                'direccion' => 'Calle Uno 123',
                'distrito' => 'Sullana',
                'estado_civil' => 'Soltero',
            ],
            'user' => [
                'name' => 'ada',
                'email' => 'ada.usuario@example.test',
            ],
            'codigo_asesor' => 'ASR-0001',
            'fecha_ingreso' => '2026-01-15',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $persona = Persona::query()->where('dni', '12345678')->firstOrFail();
    $user = User::query()->where('email', 'ada.usuario@example.test')->firstOrFail();
    $asesor = Asesor::query()->where('persona_id', $persona->id)->firstOrFail();

    expect($asesor->user_id)->toBe($user->id)
        ->and($asesor->estado)->toBe(EstadoRegistro::Activo)
        ->and($asesor->fecha_ingreso->toDateString())->toBe('2026-01-15')
        ->and($user->hasRole('Asesor'))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check('12345678', $user->fresh()->password))->toBeTrue();
});

it('muestra al asesor sólo su fila en el catálogo de asesores', function (): void {
    $propia = ($this->createPortfolio)('11111111', '21111111', 'Propia');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.asesors.index'))
        ->assertOk()
        ->assertSeeText('AsesorPropia')
        ->assertDontSeeText('AsesorAjena')
        ->assertDontSeeText('11111111');
});

it('lista solo la cartera del asesor autenticado sin datos personales', function (): void {
    $propia = ($this->createPortfolio)('11111111', '21111111', 'Propia');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.clientes.index'))
        ->assertOk()
        ->assertSeeText('ClientePropia')
        ->assertDontSeeText('ClienteAjena')
        ->assertDontSeeText('21111111')
        ->assertDontSeeText('22222222');
});

it('niega al asesor el acceso a clientes y grupos de otra cartera', function (): void {
    $propia = ($this->createPortfolio)('11111111', '21111111', 'Propia');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');

    $grupoAjeno = Grupo::factory()->create([
        'asesor_id' => $ajena['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.clientes.edit', $ajena['cliente']))
        ->assertNotFound();

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.grupos.edit', $grupoAjeno))
        ->assertNotFound();

    expect(Gate::forUser($propia['user'])->allows('view', $ajena['cliente']))->toBeFalse()
        ->and(Gate::forUser($propia['user'])->allows('update', $grupoAjeno))->toBeFalse()
        ->and(Gate::forUser($propia['user'])->allows('view', $propia['cliente']))->toBeTrue();
});

it('permite al super administrador editar clientes y grupos de cualquier cartera', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();

    $grupo = Grupo::factory()->create([
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.clientes.edit', $cartera['cliente']))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.grupos.edit', $grupo))
        ->assertOk();

    expect(Gate::forUser($admin)->allows('view', $cartera['cliente']))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $grupo))->toBeTrue();
});

it('crea un cliente y lo asigna a la cartera del asesor autenticado', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');

    Livewire::actingAs($cartera['user'])
        ->test(CreateCliente::class)
        ->fillForm([
            'persona' => [
                'dni' => '87654321',
                'nombre' => 'Rosa',
                'apellidos' => 'Paredes',
                'sexo' => 'Femenino',
                'fecha_nacimiento' => '1992-05-10',
                'celular' => '912345678',
                'correo' => 'rosa@example.test',
                'direccion' => 'Calle Dos 456',
                'distrito' => 'Sullana',
                'estado_civil' => 'Casado',
            ],
            'infocorp' => 'normal',
            'ciclo' => '2',
            'condicion_vivienda' => 'Propia',
            'actividad' => 'Comercio',
            'condicion_personal' => 'Capacitado',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $cliente = Cliente::query()
        ->whereRelation('persona', 'dni', '87654321')
        ->firstOrFail();

    expect($cliente->asesor_id)->toBe($cartera['asesor']->id)
        ->and($cliente->estado)->toBe(EstadoRegistro::Activo)
        ->and($cliente->persona->nombre)->toBe('Rosa');
});

it('inactiva un cliente sin borrar la fila', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');

    Livewire::actingAs($cartera['user'])
        ->test(EditCliente::class, ['record' => $cartera['cliente']->getRouteKey()])
        ->callAction('inactivar', data: ['motivo' => 'Retiro de cartera']);

    $cliente = Cliente::query()->find($cartera['cliente']->id);

    expect($cliente)->not->toBeNull()
        ->and($cliente->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($cliente->motivo_retiro)->toBe('Retiro de cartera');

    $this->assertDatabaseHas('clientes', [
        'id' => $cartera['cliente']->id,
        'estado' => EstadoRegistro::Inactivo->value,
        'motivo_retiro' => 'Retiro de cartera',
    ]);
});

it('inactiva en lote sólo a los clientes sin guardas bloqueantes', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();
    $limpio = Cliente::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    $conDeuda = Cliente::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    Prestamo::factory()->individual()->create(['cliente_id' => $conDeuda->id]);

    Livewire::actingAs($admin)->test(ListClientes::class)
        ->callTableBulkAction('inactivar', [$limpio, $conDeuda], ['motivo' => 'Limpieza de cartera']);

    expect($limpio->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($limpio->fresh()->motivo_retiro)->toBe('Limpieza de cartera')
        ->and($conDeuda->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($conDeuda->fresh()->motivo_retiro)->toBeNull();
});

it('crea un grupo con integrantes y líder usando el servicio de membresía', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();

    $segundaPersona = Persona::factory()->create([
        'dni' => '23333333',
        'correo' => 'segundo@example.test',
    ]);

    $segundo = Cliente::factory()->create([
        'persona_id' => $segundaPersona->id,
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    Livewire::actingAs($admin)
        ->test(CreateGrupo::class)
        ->fillForm([
            'asesor_id' => $cartera['asesor']->id,
            'nombre' => 'Grupo Norte',
            'fecha_registro' => '2026-02-01',
            'calificacion' => 'A',
            'clientes' => [$cartera['cliente']->id, $segundo->id],
            'lider_grupal' => $cartera['cliente']->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $grupo = Grupo::query()->where('nombre', 'Grupo Norte')->firstOrFail();

    expect($grupo->asesor_id)->toBe($cartera['asesor']->id)
        ->and($grupo->estado)->toBe(EstadoRegistro::Activo)
        ->and($grupo->clientes()->count())->toBe(2);

    $roles = DB::table('grupo_cliente')
        ->where('grupo_id', $grupo->id)
        ->pluck('rol', 'cliente_id');

    expect($roles[$cartera['cliente']->id])->toBe('lider')
        ->and($roles[$segundo->id])->toBe('miembro');
});

it('permite al super administrador listar asesores y abrir su edición', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.asesors.index'))
        ->assertOk()
        ->assertSeeText('AsesorA')
        ->assertDontSeeText('11111111');

    $this->actingAs($admin)
        ->get(route('filament.dashboard.resources.asesors.edit', $cartera['asesor']))
        ->assertOk()
        ->assertSee('AsesorA')
        ->assertSee('11111111');
});

it('lista solo los grupos del asesor autenticado', function (): void {
    $propia = ($this->createPortfolio)('11111111', '21111111', 'Propia');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');

    Grupo::factory()->create([
        'nombre' => 'Grupo Propio',
        'asesor_id' => $propia['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    Grupo::factory()->create([
        'nombre' => 'Grupo Ajeno',
        'asesor_id' => $ajena['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $this->actingAs($propia['user'])
        ->get(route('filament.dashboard.resources.grupos.index'))
        ->assertOk()
        ->assertSeeText('Grupo Propio')
        ->assertDontSeeText('Grupo Ajeno');
});

it('crea un grupo como asesor y lo asigna a su propia cartera', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');

    $segundaPersona = Persona::factory()->create([
        'dni' => '23333333',
        'correo' => 'segundo@example.test',
    ]);

    $segundo = Cliente::factory()->create([
        'persona_id' => $segundaPersona->id,
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    Livewire::actingAs($cartera['user'])
        ->test(CreateGrupo::class)
        ->fillForm([
            'nombre' => 'Grupo Asesor',
            'fecha_registro' => '2026-02-01',
            'clientes' => [$cartera['cliente']->id, $segundo->id],
            'lider_grupal' => $segundo->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $grupo = Grupo::query()->where('nombre', 'Grupo Asesor')->firstOrFail();

    expect($grupo->asesor_id)->toBe($cartera['asesor']->id)
        ->and($grupo->clientes()->count())->toBe(2)
        ->and($grupo->clientes()->wherePivot('rol', 'lider')->pluck('clientes.id')->all())
        ->toBe([$segundo->id]);
});

it('rechaza un grupo con menos de dos integrantes', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();

    Livewire::actingAs($admin)
        ->test(CreateGrupo::class)
        ->fillForm([
            'asesor_id' => $cartera['asesor']->id,
            'nombre' => 'Grupo Unipersonal',
            'fecha_registro' => '2026-02-01',
            'clientes' => [$cartera['cliente']->id],
            'lider_grupal' => $cartera['cliente']->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['clientes']);

    $this->assertDatabaseMissing('grupos', ['nombre' => 'Grupo Unipersonal']);
});

it('remueve un integrante del grupo mediante el servicio desde la página de edición', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();
    $service = app(GrupoMembershipService::class);

    $segundaPersona = Persona::factory()->create([
        'dni' => '23333333',
        'correo' => 'segundo@example.test',
    ]);

    $segundo = Cliente::factory()->create([
        'persona_id' => $segundaPersona->id,
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $grupo = Grupo::factory()->create([
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $service->addMember($grupo, $cartera['cliente'], '2026-02-01', 'lider');
    $service->addMember($grupo, $segundo, '2026-02-01', 'miembro');

    Livewire::actingAs($admin)
        ->test(EditGrupo::class, ['record' => $grupo->getRouteKey()])
        ->callAction('removerIntegrante', data: [
            'cliente_id' => $segundo->id,
            'fecha_salida' => '2026-03-01',
        ]);

    $membership = DB::table('grupo_cliente')
        ->where('grupo_id', $grupo->id)
        ->where('cliente_id', $segundo->id)
        ->first();

    expect($membership->fecha_salida)->not->toBeNull()
        ->and($membership->estado)->toBe(EstadoRegistro::Inactivo->value)
        ->and($grupo->clientes()->where('clientes.id', $segundo->id)->exists())->toBeFalse()
        ->and($grupo->exIntegrantes()->where('clientes.id', $segundo->id)->exists())->toBeTrue();
});

it('remueve integrantes de la propia cartera desde la lista de grupos', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $service = app(GrupoMembershipService::class);

    $segundaPersona = Persona::factory()->create([
        'dni' => '23333333',
        'correo' => 'segundo@example.test',
    ]);

    $segundo = Cliente::factory()->create([
        'persona_id' => $segundaPersona->id,
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $grupo = Grupo::factory()->create([
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    $service->addMember($grupo, $cartera['cliente'], '2026-02-01', 'lider');
    $service->addMember($grupo, $segundo, '2026-02-01', 'miembro');

    Livewire::actingAs($cartera['user'])
        ->test(ListGrupos::class)
        ->callAction('removerIntegrantes', data: [
            'grupo_id' => $grupo->id,
            'cliente_id' => [$segundo->id],
            'fecha_salida' => '2026-03-01',
        ])
        ->assertHasNoActionErrors();

    expect($grupo->clientes()->where('clientes.id', $segundo->id)->exists())->toBeFalse()
        ->and($grupo->exIntegrantes()->where('clientes.id', $segundo->id)->exists())->toBeTrue();
});

it('niega transferir un integrante al grupo destino sin autorización', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $origen = Grupo::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    $destino = Grupo::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    app(GrupoMembershipService::class)->addMember($origen, $cartera['cliente'], '2026-02-01');

    $memberships = DB::table('grupo_cliente')->orderBy('id')->get()->toArray();
    $cliente = $cartera['cliente']->fresh()->getAttributes();
    $grupos = Grupo::query()->whereKey([$origen->id, $destino->id])->orderBy('id')->get()->map->getAttributes()->all();

    // The destination remains a valid form option; the callback must enforce policy independently.
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'update' && ($arguments[0] ?? null) instanceof Grupo && $arguments[0]->is($destino) ? false : null
    );

    $response = Livewire::actingAs($cartera['user'])
        ->test(EditGrupo::class, ['record' => $origen->getRouteKey()])
        ->mountAction('transferirIntegrante')
        ->set('mountedActionsData.0', [
            'cliente_id' => $cartera['cliente']->id,
            'grupo_destino_id' => $destino->id,
            'fecha_salida' => '2026-03-01',
        ])
        ->call('callMountedAction');

    expect(DB::table('grupo_cliente')->orderBy('id')->get()->toArray())->toEqual($memberships)
        ->and($cartera['cliente']->fresh()->getAttributes())->toBe($cliente)
        ->and(Grupo::query()->whereKey([$origen->id, $destino->id])->orderBy('id')->get()->map->getAttributes()->all())->toBe($grupos);
    $response->assertForbidden();
});

it('niega transferir un integrante a un grupo de otra cartera', function (): void {
    $propia = ($this->createPortfolio)('11111111', '21111111', 'Propia');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');
    $origen = Grupo::factory()->create(['asesor_id' => $propia['asesor']->id]);
    $destino = Grupo::factory()->create(['asesor_id' => $ajena['asesor']->id]);
    $lider = Cliente::factory()->create(['asesor_id' => $propia['asesor']->id]);
    $service = app(GrupoMembershipService::class);
    $service->addMember($origen, $lider, '2026-02-01', 'lider');
    $service->addMember($origen, $propia['cliente'], '2026-02-01');

    $memberships = DB::table('grupo_cliente')->orderBy('id')->get()->toArray();
    $cliente = $propia['cliente']->fresh()->getAttributes();
    $grupos = Grupo::query()->whereKey([$origen->id, $destino->id])->orderBy('id')->get()->map->getAttributes()->all();

    $response = Livewire::actingAs($propia['user'])
        ->test(EditGrupo::class, ['record' => $origen->getRouteKey()])
        ->mountAction('transferirIntegrante')
        ->set('mountedActionsData.0', [
            'cliente_id' => $propia['cliente']->id,
            'grupo_destino_id' => $destino->id,
            'fecha_salida' => '2026-03-01',
        ])
        ->call('callMountedAction');

    $response->assertForbidden();
    expect(DB::table('grupo_cliente')->orderBy('id')->get()->toArray())->toEqual($memberships)
        ->and($propia['cliente']->fresh()->getAttributes())->toBe($cliente)
        ->and(Grupo::query()->whereKey([$origen->id, $destino->id])->orderBy('id')->get()->map->getAttributes()->all())->toBe($grupos);
});

it('inactiva el grupo desde edición conservando el historial de sus integrantes', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $admin = ($this->createSuperAdmin)();
    $grupo = Grupo::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    $otro = Cliente::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    $service = app(GrupoMembershipService::class);
    $service->addMember($grupo, $cartera['cliente'], '2026-02-01', 'lider');
    $service->addMember($grupo, $otro, '2026-02-01');

    Livewire::actingAs($admin)->test(EditGrupo::class, ['record' => $grupo->getRouteKey()])
        ->callAction('inactivar');

    expect($grupo->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($grupo->clientes()->count())->toBe(0)
        ->and($grupo->exIntegrantes()->count())->toBe(2);
});

it('cambia el asesor del grupo y sus integrantes desde la lista', function (): void {
    $origen = ($this->createPortfolio)('11111111', '21111111', 'A');
    $destino = ($this->createPortfolio)('12222222', '22222222', 'B');
    $admin = ($this->createSuperAdmin)();
    $grupo = Grupo::factory()->create(['asesor_id' => $origen['asesor']->id]);
    app(GrupoMembershipService::class)->addMember($grupo, $origen['cliente']);

    Livewire::actingAs($admin)->test(ListGrupos::class)
        ->callTableBulkAction('cambiar_asesor', [$grupo], ['asesor_id' => $destino['asesor']->id])
        ->assertHasNoTableBulkActionErrors();

    expect($grupo->fresh()->asesor_id)->toBe($destino['asesor']->id)
        ->and($origen['cliente']->fresh()->asesor_id)->toBe($destino['asesor']->id)
        ->and($grupo->clientes()->count())->toBe(1);
});

it('mueve los préstamos no terminales al cambiar el asesor del grupo', function (): void {
    $origen = ($this->createPortfolio)('11111111', '21111111', 'A');
    $destino = Asesor::factory()->create(['estado' => EstadoRegistro::Activo->value]);
    $admin = ($this->createSuperAdmin)();
    $grupo = Grupo::factory()->create(['asesor_id' => $origen['asesor']->id]);
    app(GrupoMembershipService::class)->addMember($grupo, $origen['cliente']);
    $grupoLoan = Prestamo::factory()->create(['grupo_id' => $grupo->id]);
    $memberLoan = Prestamo::factory()->individual()->create(['cliente_id' => $origen['cliente']->id]);
    $closed = Prestamo::factory()->create(['grupo_id' => $grupo->id, 'estado' => 'finalizado']);

    Livewire::actingAs($admin)->test(ListGrupos::class)
        ->callTableBulkAction('cambiar_asesor', [$grupo], ['asesor_id' => $destino->id])
        ->assertHasNoTableBulkActionErrors();

    expect($grupo->fresh()->asesor_id)->toBe($destino->id)
        ->and($grupo->fresh()->asesor_asignado_por_id)->toBe($admin->id)
        ->and($origen['cliente']->fresh()->asesor_id)->toBe($destino->id)
        ->and($origen['cliente']->fresh()->asesor_asignado_por_id)->toBe($admin->id)
        ->and($grupoLoan->fresh()->asesor_id)->toBe($destino->id)
        ->and($memberLoan->fresh()->asesor_id)->toBe($destino->id)
        ->and($grupoLoan->fresh()->asesor_origen_id)->toBe($origen['asesor']->id)
        ->and($closed->fresh()->asesor_id)->toBe($origen['asesor']->id);
});

it('rechaza cambiar el asesor del grupo hacia uno inactivo', function (): void {
    $origen = ($this->createPortfolio)('11111111', '21111111', 'A');
    $inactivo = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo->value]);
    $grupo = Grupo::factory()->create(['asesor_id' => $origen['asesor']->id]);
    $antes = $grupo->fresh()->getRawOriginal();

    expect(fn () => app(GrupoMembershipService::class)->changeAdvisor($grupo, $inactivo->id))
        ->toThrow(DomainException::class, 'El asesor destino no existe o está inactivo.');

    expect($grupo->fresh()->getRawOriginal())->toBe($antes);
});

it('rechaza agregar a un integrante inactivo o de otra cartera', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');
    $grupo = Grupo::factory()->create(['asesor_id' => $cartera['asesor']->id]);
    $ajena['cliente']->update(['estado' => EstadoRegistro::Inactivo->value]);
    $inactivo = Cliente::factory()->create([
        'asesor_id' => $cartera['asesor']->id,
        'estado' => EstadoRegistro::Inactivo->value,
    ]);

    expect(fn () => app(GrupoMembershipService::class)->addMember($grupo, $inactivo))
        ->toThrow(DomainException::class, 'Seleccione integrantes activos de la cartera del grupo.')
        ->and(fn () => app(GrupoMembershipService::class)->addMember($grupo, $ajena['cliente']->fresh()))
        ->toThrow(DomainException::class, 'Seleccione integrantes activos de la cartera del grupo.');

    expect($grupo->clientes()->count())->toBe(0);
});

it('registra actor y fecha y mueve préstamos al transferir entre carteras', function (): void {
    $origen = ($this->createPortfolio)('11111111', '21111111', 'A');
    $destino = ($this->createPortfolio)('12222222', '22222222', 'B');
    $admin = ($this->createSuperAdmin)();
    $grupoOrigen = Grupo::factory()->create(['asesor_id' => $origen['asesor']->id]);
    $grupoDestino = Grupo::factory()->create(['asesor_id' => $destino['asesor']->id]);
    app(GrupoMembershipService::class)->addMember($grupoOrigen, $origen['cliente']);
    $open = Prestamo::factory()->individual()->create(['cliente_id' => $origen['cliente']->id]);

    app(GrupoMembershipService::class)->transferMember(
        $grupoOrigen,
        $grupoDestino,
        $origen['cliente']->fresh(),
        today()->toDateString(),
        $admin,
    );

    expect($origen['cliente']->fresh()->asesor_id)->toBe($destino['asesor']->id)
        ->and($origen['cliente']->fresh()->asesor_desde->toDateString())->toBe(today()->toDateString())
        ->and($origen['cliente']->fresh()->asesor_asignado_por_id)->toBe($admin->id)
        ->and($open->fresh()->asesor_id)->toBe($destino['asesor']->id)
        ->and($open->fresh()->asesor_origen_id)->toBe($origen['asesor']->id);
});

it('conserva el estado del grupo en una edición común', function (): void {
    $cartera = ($this->createPortfolio)('11111111', '21111111', 'A');
    $grupo = Grupo::factory()->create(['asesor_id' => $cartera['asesor']->id, 'estado' => EstadoRegistro::Activo->value]);

    app(GrupoMembershipService::class)->updateGroup($grupo, [
        'nombre' => 'Grupo renombrado',
        'estado' => EstadoRegistro::Inactivo->value,
    ]);

    expect($grupo->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($grupo->fresh()->nombre)->toBe('Grupo renombrado');
});

it('niega remover integrantes de un grupo ajeno aunque la acción reciba su identificador', function (): void {
    $propia = ($this->createPortfolio)('11111111', '21111111', 'Propia');
    $ajena = ($this->createPortfolio)('12222222', '22222222', 'Ajena');

    $grupoAjeno = Grupo::factory()->create([
        'asesor_id' => $ajena['asesor']->id,
        'estado' => EstadoRegistro::Activo->value,
    ]);

    app(GrupoMembershipService::class)->addMember($grupoAjeno, $ajena['cliente'], '2026-02-01', 'lider');

    $page = Livewire::actingAs($propia['user'])->test(ListGrupos::class);
    $action = $page->instance()->getAction('removerIntegrantes');

    expect(fn () => $action->call(['data' => [
        'grupo_id' => $grupoAjeno->id,
        'cliente_id' => [$ajena['cliente']->id],
        'fecha_salida' => '2026-03-01',
    ]]))->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);

    expect($grupoAjeno->clientes()->where('clientes.id', $ajena['cliente']->id)->exists())->toBeTrue();
});
