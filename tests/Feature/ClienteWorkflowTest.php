<?php

use App\Aplicacion\Cartera\ClienteService;
use App\Enums\Elegibilidad;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\CreateCliente;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\EditCliente;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\ListClientes;
use App\Filament\Dashboard\Resources\GrupoResource;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\TramoCredito;
use App\Models\User;
use DomainException;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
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
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin');
    $this->advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $this->personaData = [
        'dni' => '87654321', 'nombre' => 'Rosa', 'apellidos' => 'Paredes',
        'sexo' => 'Femenino', 'fecha_nacimiento' => '1992-05-10',
        'celular' => '912345678', 'correo' => 'rosa@example.test',
        'direccion' => 'Calle Dos 456', 'distrito' => 'Sullana', 'estado_civil' => 'Casado',
    ];
    $this->clientData = ['infocorp' => 'normal', 'ciclo' => '2', 'condicion_vivienda' => 'Propia', 'actividad' => 'Comercio', 'condicion_personal' => 'Capacitado'];
});

it('creates and edits a client and its existing person', function (): void {
    Livewire::actingAs($this->admin)->test(CreateCliente::class)
        ->fillForm(['persona' => $this->personaData, 'asesor_id' => $this->advisor->id] + $this->clientData)
        ->call('create')->assertHasNoFormErrors();

    $client = Cliente::query()->whereRelation('persona', 'dni', '87654321')->firstOrFail();
    $personId = $client->persona_id;
    expect($client->estado)->toBe(EstadoRegistro::Activo)->and($client->asesor_id)->toBe($this->advisor->id);

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->fillForm(['persona.celular' => '999999999'])
        ->call('save')->assertHasNoFormErrors();

    expect($client->fresh()->persona_id)->toBe($personId)
        ->and($client->fresh()->persona->celular)->toBe('999999999')
        ->and($client->fresh()->persona->dni)->toBe('87654321');
});

it('rejects inactive and nonexistent advisors without persisting either model', function ($advisor): void {
    $id = $advisor === 'inactive'
        ? Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo])->id
        : 999999999;
    $persons = Persona::count();
    $clients = Cliente::count();

    Livewire::actingAs($this->admin)->test(CreateCliente::class)
        ->fillForm(['persona' => $this->personaData, 'asesor_id' => $id] + $this->clientData)
        ->call('create')->assertHasFormErrors(['asesor_id']);

    expect(Persona::count())->toBe($persons)->and(Cliente::count())->toBe($clients);
})->with(['inactive', 'missing']);

it('keeps both models unchanged when an edit selects an invalid advisor', function (): void {
    $personRecord = Persona::factory()->create($this->personaData);
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id, 'persona_id' => $personRecord->id] + $this->clientData);
    $person = $client->fresh()->persona->getAttributes();
    $attributes = $client->fresh()->getAttributes();

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->fillForm(['persona.celular' => '999999999', 'asesor_id' => 999999999])
        ->call('save')->assertHasFormErrors(['asesor_id']);

    expect($client->fresh()->getAttributes())->toBe($attributes)
        ->and($client->fresh()->persona->getAttributes())->toBe($person);
});

it('binds an advisor to their own portfolio on create despite forged input', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $this->advisor->update(['user_id' => $user->id]);
    $other = Asesor::factory()->create();

    Livewire::actingAs($user)->test(CreateCliente::class)
        ->fillForm(['persona' => $this->personaData, 'asesor_id' => $other->id] + $this->clientData)
        ->call('create')->assertHasNoFormErrors();
    $client = Cliente::query()->whereRelation('persona', 'dni', '87654321')->firstOrFail();
    expect($client->asesor_id)->toBe($this->advisor->id);
});

it('denies a user without an advisor profile access to creation', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $persons = Persona::count();
    $clients = Cliente::count();

    $this->actingAs($user)->get(route('filament.dashboard.resources.clientes.create'))->assertForbidden();
    expect(Persona::count())->toBe($persons)->and(Cliente::count())->toBe($clients);
});

it('rolls back the person when the client insert fails', function (): void {
    $persons = Persona::count();
    $clients = Cliente::count();

    expect(fn () => app(ClienteService::class)->create([
        'persona' => $this->personaData,
        'asesor_id' => $this->advisor->id,
        ...$this->clientData,
        'infocorp' => str_repeat('x', 200),
    ], $this->admin))->toThrow(QueryException::class);

    expect(Persona::count())->toBe($persons)->and(Cliente::count())->toBe($clients);
});

it('restores the person and client when the client update fails', function (): void {
    $person = Persona::factory()->create($this->personaData);
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id, 'persona_id' => $person->id]);
    $personAttributes = $person->fresh()->getAttributes();
    $clientAttributes = $client->fresh()->getAttributes();

    expect(fn () => app(ClienteService::class)->update($client, [
        'persona' => ['celular' => '933333333'],
        'infocorp' => str_repeat('y', 200),
    ], $this->admin))->toThrow(QueryException::class);

    expect($person->fresh()->getAttributes())->toBe($personAttributes)
        ->and($client->fresh()->getAttributes())->toBe($clientAttributes);
});

it('rejects direct advisor reassignment while any current membership remains', function (EstadoRegistro $groupState, string $input): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $other = Asesor::factory()->create();
    $group = Grupo::factory()->create(['asesor_id' => $this->advisor->id, 'estado' => $groupState]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $client->id]);
    $clientBefore = $client->fresh()->getRawOriginal();
    $personBefore = $client->persona->fresh()->getRawOriginal();
    $groupBefore = $group->fresh()->getRawOriginal();
    $membershipBefore = $membership->fresh()->getRawOriginal();

    $advisorId = match ($input) {
        'integer' => $other->id,
        'string' => (string) $other->id,
        'null' => null,
    };

    expect(fn () => app(ClienteService::class)->update($client, [
        'asesor_id' => $advisorId,
        'persona' => ['celular' => '933333333'],
    ], $this->admin))->toThrow(DomainException::class);

    expect($client->fresh()->getRawOriginal())->toBe($clientBefore)
        ->and($client->persona->fresh()->getRawOriginal())->toBe($personBefore)
        ->and($group->fresh()->getRawOriginal())->toBe($groupBefore)
        ->and($membership->fresh()->getRawOriginal())->toBe($membershipBefore);
})->with([
    [EstadoRegistro::Activo, 'integer'],
    [EstadoRegistro::Inactivo, 'integer'],
    [EstadoRegistro::Activo, 'string'],
    [EstadoRegistro::Activo, 'null'],
]);

it('presents grouped client reassignment rejection without saving the form', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $other = Asesor::factory()->create();
    $group = Grupo::factory()->create(['asesor_id' => $this->advisor->id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $client->id]);
    $clientBefore = $client->fresh()->getRawOriginal();
    $personBefore = $client->persona->fresh()->getRawOriginal();
    $membershipBefore = $membership->fresh()->getRawOriginal();

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->fillForm(['asesor_id' => $other->id, 'persona.celular' => '933333333'])
        ->call('save')->assertHasFormErrors(['asesor_id']);

    expect($client->fresh()->getRawOriginal())->toBe($clientBefore)
        ->and($client->persona->fresh()->getRawOriginal())->toBe($personBefore)
        ->and($membership->fresh()->getRawOriginal())->toBe($membershipBefore);
});

it('allows ordinary edits of a grouped client without changing membership', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $group = Grupo::factory()->create(['asesor_id' => $this->advisor->id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $client->id]);
    $membershipBefore = $membership->fresh()->getRawOriginal();

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->fillForm(['persona.celular' => '933333333'])->call('save')->assertHasNoFormErrors();

    expect($client->fresh()->asesor_id)->toBe($this->advisor->id)
        ->and($client->persona->fresh()->celular)->toBe('933333333')
        ->and($membership->fresh()->getRawOriginal())->toBe($membershipBefore);

    app(ClienteService::class)->update($client->fresh(), ['asesor_id' => (string) $this->advisor->id], $this->admin);
    expect($client->fresh()->asesor_id)->toBe($this->advisor->id)
        ->and($membership->fresh()->getRawOriginal())->toBe($membershipBefore);
});

it('allows individual reassignment after membership has ended', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $other = Asesor::factory()->create();
    $group = Grupo::factory()->create(['asesor_id' => $this->advisor->id]);
    $membership = GrupoCliente::factory()->create([
        'grupo_id' => $group->id, 'cliente_id' => $client->id,
        'fecha_salida' => today()->toDateString(), 'estado' => EstadoRegistro::Inactivo,
    ]);
    $membershipBefore = $membership->fresh()->getRawOriginal();

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->fillForm(['asesor_id' => $other->id])->call('save')->assertHasNoFormErrors();

    expect($client->fresh()->asesor_id)->toBe($other->id)
        ->and($group->fresh()->asesor_id)->toBe($this->advisor->id)
        ->and($membership->fresh()->getRawOriginal())->toBe($membershipBefore);
});

it('rejects a client created without an advisor before touching personas', function (): void {
    $persons = Persona::count();
    $clients = Cliente::count();

    expect(fn () => app(ClienteService::class)->create(
        ['persona' => $this->personaData] + $this->clientData,
        $this->admin,
    ))->toThrow(DomainException::class, 'El asesor responsable es obligatorio.');

    expect(Persona::count())->toBe($persons)->and(Cliente::count())->toBe($clients);
});

it('rejects a client created for an inactive or missing advisor', function (): void {
    $inactive = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $persons = Persona::count();
    $clients = Cliente::count();

    expect(fn () => app(ClienteService::class)->create(
        ['persona' => $this->personaData, 'asesor_id' => $inactive->id] + $this->clientData,
        $this->admin,
    ))->toThrow(DomainException::class, 'El asesor responsable no existe o está inactivo.');

    expect(fn () => app(ClienteService::class)->create(
        ['persona' => $this->personaData, 'asesor_id' => 999999999] + $this->clientData,
        $this->admin,
    ))->toThrow(DomainException::class, 'El asesor responsable no existe o está inactivo.');

    expect(Persona::count())->toBe($persons)->and(Cliente::count())->toBe($clients);
});

it('rejects a reassignment towards an inactive or missing advisor', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $inactive = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $before = $client->fresh()->getRawOriginal();

    expect(fn () => app(ClienteService::class)->update($client, ['asesor_id' => $inactive->id], $this->admin))
        ->toThrow(DomainException::class, 'El asesor destino no existe o está inactivo.');

    expect(fn () => app(ClienteService::class)->update($client, ['asesor_id' => 999999999], $this->admin))
        ->toThrow(DomainException::class, 'El asesor destino no existe o está inactivo.');

    expect($client->fresh()->getRawOriginal())->toBe($before);
});

it('lets Jefe de creditos choose the advisor when creating a client', function (): void {
    $jefe = User::factory()->create();
    $jefe->assignRole('Jefe de creditos');

    Livewire::actingAs($jefe)->test(CreateCliente::class)
        ->assertFormFieldExists('asesor_id', checkFieldUsing: fn (Select $field): bool => $field->isVisible() && $field->isRequired());

    Livewire::actingAs($jefe)->test(CreateCliente::class)
        ->fillForm(['persona' => $this->personaData, 'asesor_id' => $this->advisor->id] + $this->clientData)
        ->call('create')->assertHasNoFormErrors();

    $client = Cliente::query()->whereRelation('persona', 'dni', '87654321')->firstOrFail();
    expect($client->asesor_id)->toBe($this->advisor->id)
        ->and($client->creado_por_id)->toBe($jefe->id)
        ->and($client->estado)->toBe(EstadoRegistro::Activo);
});

it('rejects a duplicate DNI at the schema without persisting', function (): void {
    Persona::factory()->create(['dni' => '87654321', 'correo' => 'previa@example.test']);
    $persons = Persona::count();
    $clients = Cliente::count();

    Livewire::actingAs($this->admin)->test(CreateCliente::class)
        ->fillForm(['persona' => $this->personaData, 'asesor_id' => $this->advisor->id] + $this->clientData)
        ->call('create')
        ->assertHasFormErrors(['persona.dni']);

    expect(Persona::count())->toBe($persons)->and(Cliente::count())->toBe($clients);
});

it('moves non-terminal loans and keeps the origin when reassigning a client', function (): void {
    $other = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $open = Prestamo::factory()->individual()->create(['cliente_id' => $client->id]);
    $closed = Prestamo::factory()->individual()->create(['cliente_id' => $client->id, 'estado' => 'finalizado']);

    app(ClienteService::class)->update($client, ['asesor_id' => $other->id], $this->admin);

    expect($client->fresh()->asesor_id)->toBe($other->id)
        ->and($client->fresh()->asesor_desde->toDateString())->toBe(today()->toDateString())
        ->and($client->fresh()->asesor_asignado_por_id)->toBe($this->admin->id)
        ->and($open->fresh()->asesor_id)->toBe($other->id)
        ->and($open->fresh()->asesor_origen_id)->toBe($this->advisor->id)
        ->and($closed->fresh()->asesor_id)->toBe($this->advisor->id);
});

it('lets an advisor reassign their own client under the same rules', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $this->advisor->update(['user_id' => $user->id]);
    $other = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $open = Prestamo::factory()->individual()->create(['cliente_id' => $client->id]);

    app(ClienteService::class)->update($client, ['asesor_id' => $other->id], $user);

    expect($client->fresh()->asesor_id)->toBe($other->id)
        ->and($open->fresh()->asesor_id)->toBe($other->id);
});

it('shows the advisor select to an advisor only when editing', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $this->advisor->update(['user_id' => $user->id]);
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);

    Livewire::actingAs($user)->test(CreateCliente::class)
        ->assertFormFieldExists('asesor_id', checkFieldUsing: fn (Select $field): bool => ! $field->isVisible());

    Livewire::actingAs($user)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->assertFormFieldExists('asesor_id', checkFieldUsing: fn (Select $field): bool => $field->isVisible());
});

it('retira un cliente con motivo conservando la fila', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);

    app(ClienteService::class)->retirar($client, 'Cliente trasladado de ciudad');

    expect($client->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($client->fresh()->motivo_retiro)->toBe('Cliente trasladado de ciudad');
});

it('rechaza retirar un cliente con préstamo no terminal o membresía vigente', function (): void {
    $withLoan = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    Prestamo::factory()->individual()->create(['cliente_id' => $withLoan->id]);

    $withMembership = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $group = Grupo::factory()->create(['asesor_id' => $this->advisor->id]);
    GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $withMembership->id]);

    $alreadyRetired = Cliente::factory()->create([
        'asesor_id' => $this->advisor->id,
        'estado' => EstadoRegistro::Inactivo,
    ]);

    expect(fn () => app(ClienteService::class)->retirar($withLoan, 'prueba'))->toThrow(DomainException::class)
        ->and(fn () => app(ClienteService::class)->retirar($withMembership, 'prueba'))->toThrow(DomainException::class)
        ->and(fn () => app(ClienteService::class)->retirar($alreadyRetired, 'prueba'))->toThrow(DomainException::class)
        ->and($withLoan->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($withMembership->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($withLoan->fresh()->motivo_retiro)->toBeNull();
});

it('permite retirar un cliente con sólo préstamos terminales', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    Prestamo::factory()->individual()->create(['cliente_id' => $client->id, 'estado' => 'finalizado']);

    app(ClienteService::class)->retirar($client, 'Préstamo finalizado');

    expect($client->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($client->fresh()->motivo_retiro)->toBe('Préstamo finalizado');
});

it('retira desde la ficha con motivo y el rechazo de dominio es visible', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    Prestamo::factory()->individual()->create(['cliente_id' => $client->id]);

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->callAction('inactivar', data: ['motivo' => 'Retiro con deuda']);

    expect($client->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($client->fresh()->motivo_retiro)->toBeNull();

    $clean = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $clean->getRouteKey()])
        ->callAction('inactivar', data: ['motivo' => 'Retiro voluntario'])
        ->assertHasNoActionErrors();

    expect($clean->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($clean->fresh()->motivo_retiro)->toBe('Retiro voluntario');
});

it('reactiva un cliente limpiando el motivo del retiro', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    app(ClienteService::class)->retirar($client, 'Temporal');

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->callAction('activar');

    expect($client->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($client->fresh()->motivo_retiro)->toBeNull();
});

it('excluye de los selectores de grupo al cliente retirado', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);
    $this->actingAs($this->admin);

    expect(GrupoResource::clienteOptions($this->advisor->id))->toHaveKey($client->id);

    app(ClienteService::class)->retirar($client, 'Retiro');

    expect(GrupoResource::clienteOptions($this->advisor->id))->not->toHaveKey($client->id);
});

it('muestra estado, elegibilidad, ciclo, tramo y motivo en la ficha', function (): void {
    TramoCredito::factory()->create([
        'ciclo' => 2,
        'monto_min' => '400.00',
        'monto_max' => '700.00',
        'estado' => EstadoRegistro::Activo->value,
    ]);
    $client = Cliente::factory()->create([
        'asesor_id' => $this->advisor->id,
        'ciclo' => 2,
        'elegibilidad' => Elegibilidad::NoApto,
        'motivo_no_apto' => 'Condonación parcial',
    ]);

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->assertSeeText('No apto')
        ->assertSeeText('400.00')
        ->assertSeeText('700.00')
        ->assertSeeText('Condonación parcial');
});

it('avisa cuando el ciclo no tiene tramo activo', function (): void {
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id, 'ciclo' => 9]);

    Livewire::actingAs($this->admin)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->assertSeeText('Sin tramo activo');
});

it('permite a JO marcar no_apto con motivo desde el listado', function (): void {
    $jefe = User::factory()->create();
    $jefe->assignRole('Jefe de operaciones');
    $client = Cliente::factory()->create([
        'asesor_id' => $this->advisor->id,
        'ciclo' => 3,
        'elegibilidad' => Elegibilidad::Apto,
    ]);

    Livewire::actingAs($jefe)->test(ListClientes::class)
        ->callTableAction('cambiarElegibilidad', $client, data: [
            'elegibilidad' => 'no_apto',
            'motivo' => 'Condonación parcial',
        ])
        ->assertHasNoTableActionErrors();

    expect($client->fresh()->elegibilidad)->toBe(Elegibilidad::NoApto)
        ->and($client->fresh()->motivo_no_apto)->toBe('Condonación parcial')
        ->and($client->fresh()->elegibilidad_por_id)->toBe($jefe->id)
        ->and($client->fresh()->ciclo)->toBe(3)
        ->and($client->fresh()->estado)->toBe(EstadoRegistro::Activo);
});

it('niega al asesor cambiar la elegibilidad desde el listado', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $this->advisor->update(['user_id' => $user->id]);
    $client = Cliente::factory()->create(['asesor_id' => $this->advisor->id]);

    Livewire::actingAs($user)->test(ListClientes::class)
        ->assertTableActionHidden('cambiarElegibilidad', $client);

    expect(Gate::forUser($user)->allows('cambiarElegibilidad', $client))->toBeFalse()
        ->and($client->fresh()->elegibilidad)->toBe(Elegibilidad::Apto);
});
