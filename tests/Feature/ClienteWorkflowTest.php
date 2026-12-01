<?php

use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\CreateCliente;
use App\Filament\Dashboard\Resources\ClienteResource\Pages\EditCliente;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\Persona;
use App\Models\User;
use App\Services\ClienteService;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    foreach (['super_admin', 'Asesor'] as $role) {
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

it('binds an advisor to their own portfolio despite forged create and edit input', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $this->advisor->update(['user_id' => $user->id]);
    $other = Asesor::factory()->create();

    Livewire::actingAs($user)->test(CreateCliente::class)
        ->fillForm(['persona' => $this->personaData, 'asesor_id' => $other->id] + $this->clientData)
        ->call('create')->assertHasNoFormErrors();
    $client = Cliente::query()->whereRelation('persona', 'dni', '87654321')->firstOrFail();
    expect($client->asesor_id)->toBe($this->advisor->id);

    Livewire::actingAs($user)->test(EditCliente::class, ['record' => $client->getRouteKey()])
        ->fillForm(['persona.celular' => '999999999', 'asesor_id' => $other->id])
        ->call('save')->assertHasNoFormErrors();
    expect($client->fresh()->asesor_id)->toBe($this->advisor->id)
        ->and($client->fresh()->persona->celular)->toBe('999999999');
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
