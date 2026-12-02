<?php

use App\Aplicacion\Grupos\GrupoMembershipService;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\GrupoResource\Pages\CreateGrupo;
use App\Filament\Dashboard\Resources\GrupoResource\Pages\EditGrupo;
use App\Filament\Dashboard\Resources\GrupoResource\Pages\ListGrupos;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\ProductoFinanciero;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('updates available members when the group advisor changes interactively', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $first = Asesor::factory()->create();
    $second = Asesor::factory()->create();
    $firstClient = Cliente::factory()->create(['asesor_id' => $first->id]);
    $secondClient = Cliente::factory()->create(['asesor_id' => $second->id]);
    $page = Livewire::actingAs($admin)->test(CreateGrupo::class);

    $advisorField = $page->instance()->form->getComponent('data.asesor_id');
    expect($advisorField->isLive())->toBeTrue();
    $page->set('data.asesor_id', $first->id);
    expect(array_keys($page->instance()->form->getComponent('data.clientes')->getOptions()))->toBe([$firstClient->id]);
    $page->set('data.asesor_id', $second->id);
    expect(array_keys($page->instance()->form->getComponent('data.clientes')->getOptions()))->toBe([$secondClient->id]);
});

it('reactivates a group through fresh memberships without reopening its history', function (string $entry): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $group = Grupo::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $clients = Cliente::factory()->count(2)->create(['asesor_id' => $group->asesor_id]);
    $history = GrupoCliente::factory()->create([
        'grupo_id' => $group->id, 'cliente_id' => $clients[0]->id,
        'fecha_ingreso' => '2026-01-01', 'fecha_salida' => '2026-02-01', 'estado' => EstadoRegistro::Inactivo,
    ]);
    $before = $history->fresh()->getRawOriginal();
    $data = ['clientes' => $clients->modelKeys(), 'lider_grupal' => $clients[0]->id, 'fecha_ingreso' => '2026-03-01'];

    if ($entry === 'edit') {
        Livewire::actingAs($admin)->test(EditGrupo::class, ['record' => $group->getRouteKey()])
            ->callAction('activar', $data)->assertHasNoActionErrors();
    } elseif ($entry === 'table') {
        Livewire::actingAs($admin)->test(ListGrupos::class)->filterTable('estado', EstadoRegistro::Inactivo->value)
            ->callTableAction('activar', $group, $data)->assertHasNoTableActionErrors();
    } else {
        $restoreRepeater = \Filament\Forms\Components\Repeater::fake();
        try {
            Livewire::actingAs($admin)->test(ListGrupos::class)->filterTable('estado', EstadoRegistro::Inactivo->value)
                ->callTableBulkAction('activarSeleccionados', [$group], ['grupos' => [['grupo_id' => $group->id] + $data]])
                ->assertHasNoTableBulkActionErrors();
        } finally {
            $restoreRepeater();
        }
    }

    expect($group->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($group->clientes()->count())->toBe(2)
        ->and($group->clientes()->wherePivot('rol', GrupoCliente::ROL_LIDER)->pluck('clientes.id')->all())->toBe([$clients[0]->id])
        ->and($group->clientes()->wherePivot('fecha_ingreso', '2026-03-01')->count())->toBe(2)
        ->and($history->fresh()->getRawOriginal())->toBe($before)
        ->and($group->todosLosIntegrantes()->count())->toBe(3);
})->with(['edit', 'table', 'bulk']);

it('rejects invalid reactivation without changing the group or memberships', function (string $invalid): void {
    $group = Grupo::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $clients = Cliente::factory()->count(2)->create(['asesor_id' => $group->asesor_id]);
    $history = GrupoCliente::factory()->create([
        'grupo_id' => $group->id, 'cliente_id' => $clients[0]->id,
        'fecha_ingreso' => '2026-01-01', 'fecha_salida' => '2026-02-01', 'estado' => EstadoRegistro::Inactivo,
    ]);
    $before = $history->fresh()->getRawOriginal();
    $groupBefore = $group->fresh()->getRawOriginal();
    $ids = $clients->modelKeys();
    $leader = $clients[0]->id;
    if ($invalid === 'minimum') {
        $ids = [$clients[0]->id];
    } elseif ($invalid === 'leader') {
        $leader = Cliente::factory()->create()->id;
    } elseif ($invalid === 'portfolio') {
        $clients[1]->update(['asesor_id' => Asesor::factory()->create()->id]);
    } else {
        GrupoCliente::factory()->create(['grupo_id' => Grupo::factory()->create()->id, 'cliente_id' => $clients[1]->id]);
    }
    $count = GrupoCliente::count();

    expect(fn () => app(GrupoMembershipService::class)->activateGroup($group, $ids, $leader, '2026-03-01'))
        ->toThrow(DomainException::class);

    expect($group->fresh()->getRawOriginal())->toBe($groupBefore)
        ->and($history->fresh()->getRawOriginal())->toBe($before)
        ->and($group->clientes()->count())->toBe(0)
        ->and(GrupoCliente::count())->toBe($count);
})->with(['minimum', 'leader', 'portfolio', 'membership']);

it('reactivates selected groups with separate member choices for each portfolio', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $groups = Grupo::factory()->count(2)->create(['estado' => EstadoRegistro::Inactivo]);
    $rows = $groups->map(function (Grupo $group): array {
        $clients = Cliente::factory()->count(2)->create(['asesor_id' => $group->asesor_id]);

        return ['grupo_id' => $group->id, 'clientes' => $clients->modelKeys(), 'lider_grupal' => $clients[1]->id, 'fecha_ingreso' => '2026-03-01'];
    })->all();
    $restoreRepeater = \Filament\Forms\Components\Repeater::fake();

    try {
        Livewire::actingAs($admin)->test(ListGrupos::class)->filterTable('estado', EstadoRegistro::Inactivo->value)
            ->callTableBulkAction('activarSeleccionados', $groups, ['grupos' => $rows])
            ->assertHasNoTableBulkActionErrors();
    } finally {
        $restoreRepeater();
    }

    foreach ($groups as $index => $group) {
        expect($group->fresh()->estado)->toBe(EstadoRegistro::Activo)
            ->and($group->clientes()->orderBy('clientes.id')->pluck('clientes.id')->all())->toBe($rows[$index]['clientes'])
            ->and($group->clientes()->wherePivot('rol', GrupoCliente::ROL_LIDER)->value('clientes.id'))->toBe($rows[$index]['lider_grupal']);
    }
});

it('rolls back a whole activation batch if a later group has an unavailable member', function (): void {
    $groups = Grupo::factory()->count(2)->create(['estado' => EstadoRegistro::Inactivo]);
    $activations = [];
    foreach ($groups as $group) {
        $clients = Cliente::factory()->count(2)->create(['asesor_id' => $group->asesor_id]);
        $activations[$group->id] = ['clientes' => $clients->modelKeys(), 'lider_grupal' => $clients[0]->id, 'fecha_ingreso' => '2026-03-01'];
    }
    GrupoCliente::factory()->create([
        'grupo_id' => Grupo::factory()->create()->id, 'cliente_id' => $activations[$groups[1]->id]['clientes'][1],
    ]);
    $before = GrupoCliente::query()->get()->map(fn (GrupoCliente $membership): array => $membership->getRawOriginal())->all();

    expect(fn () => app(GrupoMembershipService::class)->activateGroups($activations))->toThrow(DomainException::class);

    expect($groups->map(fn (Grupo $group): EstadoRegistro => $group->fresh()->estado)->all())
        ->toBe([EstadoRegistro::Inactivo, EstadoRegistro::Inactivo])
        ->and(GrupoCliente::query()->get()->map(fn (GrupoCliente $membership): array => $membership->getRawOriginal())->all())->toBe($before);
});

it('validates departure chronology in each membership action form', function (string $entry): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $group = Grupo::factory()->create();
    $destination = Grupo::factory()->create(['asesor_id' => $group->asesor_id]);
    $client = Cliente::factory()->create(['asesor_id' => $group->asesor_id]);
    $membership = GrupoCliente::factory()->create([
        'grupo_id' => $group->id, 'cliente_id' => $client->id, 'fecha_ingreso' => '2026-02-10',
    ]);
    $before = $membership->fresh()->getRawOriginal();
    $data = ['cliente_id' => $client->id, 'fecha_salida' => '2026-02-09', 'grupo_destino_id' => $destination->id];

    if ($entry === 'edit-remove' || $entry === 'edit-transfer') {
        Livewire::actingAs($admin)->test(EditGrupo::class, ['record' => $group->getRouteKey()])
            ->callAction($entry === 'edit-remove' ? 'removerIntegrante' : 'transferirIntegrante', $data)
            ->assertHasActionErrors(['fecha_salida']);
    } else {
        $data['grupo_id'] = $group->id;
        $data['grupo_origen_id'] = $group->id;
        if ($entry === 'list-remove') {
            $data['cliente_id'] = [$client->id];
        }
        Livewire::actingAs($admin)->test(ListGrupos::class)
            ->callAction($entry === 'list-remove' ? 'removerIntegrantes' : 'transferirIntegrante', $data)
            ->assertHasActionErrors(['fecha_salida']);
    }

    expect($membership->fresh()->getRawOriginal())->toBe($before)
        ->and($client->fresh()->asesor_id)->toBe($group->asesor_id);
})->with(['edit-remove', 'edit-transfer', 'list-remove', 'list-transfer']);

it('rolls back earlier batch removals when a later leader removal is rejected', function (string $entry): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $group = Grupo::factory()->create();
    $clients = Cliente::factory()->count(3)->create(['asesor_id' => $group->asesor_id]);
    $memberships = $clients->map(fn (Cliente $client, int $index): GrupoCliente => GrupoCliente::factory()->create([
        'grupo_id' => $group->id, 'cliente_id' => $client->id,
        'fecha_ingreso' => '2026-11-01',
        'rol' => $index === 1 ? GrupoCliente::ROL_LIDER : GrupoCliente::ROL_MIEMBRO,
    ]));
    $before = $memberships->map(fn (GrupoCliente $membership): array => $membership->fresh()->getRawOriginal())->all();
    $groupBefore = $group->fresh()->getRawOriginal();
    $clientBefore = $clients->map(fn (Cliente $client): array => $client->fresh()->getRawOriginal())->all();
    $ids = [$clients[0]->id, $clients[1]->id];

    if ($entry === 'service') {
        expect(fn () => app(GrupoMembershipService::class)->removeMembers($group, $ids, '2026-11-17'))
            ->toThrow(DomainException::class);
    } else {
        Livewire::actingAs($admin)->test(ListGrupos::class)
            ->callAction('removerIntegrantes', ['grupo_id' => $group->id, 'cliente_id' => $ids, 'fecha_salida' => '2026-11-17'])
            ->assertNotified('No se pudieron remover los integrantes');
    }

    expect($memberships->map(fn (GrupoCliente $membership): array => $membership->fresh()->getRawOriginal())->all())->toBe($before)
        ->and($group->fresh()->getRawOriginal())->toBe($groupBefore)
        ->and($clients->map(fn (Cliente $client): array => $client->fresh()->getRawOriginal())->all())->toBe($clientBefore);
})->with(['service', 'action']);

it('closes a batch in supplied order and preserves its history', function (): void {
    $group = Grupo::factory()->create();
    $clients = Cliente::factory()->count(2)->create(['asesor_id' => $group->asesor_id]);
    $memberships = $clients->map(fn (Cliente $client, int $index): GrupoCliente => GrupoCliente::factory()->create([
        'grupo_id' => $group->id, 'cliente_id' => $client->id,
        'fecha_ingreso' => '2026-11-01',
        'rol' => $index === 1 ? GrupoCliente::ROL_LIDER : GrupoCliente::ROL_MIEMBRO,
    ]));

    app(GrupoMembershipService::class)->removeMembers($group, $clients->modelKeys(), '2026-11-17');

    expect($group->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($group->clientes()->count())->toBe(0)
        ->and($group->exIntegrantes()->count())->toBe(2);
    foreach ($memberships as $index => $membership) {
        expect($membership->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
            ->and($membership->fresh()->fecha_salida->toDateString())->toBe('2026-11-17')
            ->and($membership->fresh()->rol)->toBe($index === 1 ? GrupoCliente::ROL_LIDER : GrupoCliente::ROL_MIEMBRO)
            ->and($clients[$index]->fresh()->asesor_id)->toBe($group->asesor_id);
    }
});

it('reassigns current members but preserves former membership on an ordinary group save', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $old = Asesor::factory()->create();
    $new = Asesor::factory()->create();
    $group = Grupo::factory()->create(['asesor_id' => $old->id]);
    $current = Cliente::factory()->create(['asesor_id' => $old->id]);
    $former = Cliente::factory()->create(['asesor_id' => $old->id]);
    GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $current->id]);
    $history = GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $former->id, 'fecha_salida' => '2025-01-01']);
    $snapshot = $history->fresh()->getAttributes();

    Livewire::actingAs($admin)->test(EditGrupo::class, ['record' => $group->getRouteKey()])
        ->fillForm(['asesor_id' => $new->id, 'nombre' => 'Grupo actualizado'])
        ->call('save')->assertHasNoFormErrors();

    expect($group->fresh()->asesor_id)->toBe($new->id)
        ->and($group->fresh()->nombre)->toBe('Grupo actualizado')
        ->and($current->fresh()->asesor_id)->toBe($new->id)
        ->and($former->fresh()->asesor_id)->toBe($old->id)
        ->and($history->fresh()->getAttributes())->toBe($snapshot);
});

it('rejects invalid creation input without writing a group or memberships', function (string $invalid): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $inactive = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);
    $outsider = Cliente::factory()->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Inactivo]);
    $data = [
        'asesor_id' => $advisor->id,
        'nombre' => 'Grupo de prueba',
        'fecha_registro' => '2026-01-01',
        'clientes' => $members->modelKeys(),
        'lider_grupal' => $members[0]->id,
    ];
    if ($invalid === 'advisor') {
        $data['asesor_id'] = $inactive->id;
    } elseif ($invalid === 'member') {
        $data['clientes'][1] = $outsider->id;
    } elseif ($invalid === 'leader') {
        $data['lider_grupal'] = $outsider->id;
    } elseif ($invalid === 'single member') {
        $data['clientes'] = [$members[0]->id];
    } else {
        $otherGroup = Grupo::factory()->create(['asesor_id' => $advisor->id]);
        GrupoCliente::factory()->create(['grupo_id' => $otherGroup->id, 'cliente_id' => $members[1]->id]);
    }
    $groups = Grupo::count();
    $memberships = GrupoCliente::count();

    $form = Livewire::actingAs($admin)->test(CreateGrupo::class)->fillForm($data)->call('create');
    $invalid === 'single member' ? $form->assertHasFormErrors(['clientes']) : $form->assertHasFormErrors();

    expect(Grupo::count())->toBe($groups)->and(GrupoCliente::count())->toBe($memberships);
})->with(['advisor', 'member', 'leader', 'conflict', 'single member']);

it('creates a group with active initial memberships and its selected leader', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);

    Livewire::actingAs($admin)->test(CreateGrupo::class)->fillForm([
        'asesor_id' => $advisor->id,
        'nombre' => 'Grupo probado',
        'fecha_registro' => '2026-02-01',
        'clientes' => $members->modelKeys(),
        'lider_grupal' => $members[0]->id,
    ])->call('create')->assertHasNoFormErrors();

    $group = Grupo::query()->where('nombre', 'Grupo probado')->sole();
    $rows = GrupoCliente::query()->where('grupo_id', $group->id)->orderBy('cliente_id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->where('cliente_id', $members[0]->id)->sole()->rol)->toBe(GrupoCliente::ROL_LIDER)
        ->and($rows->every(fn (GrupoCliente $row): bool => $row->estado === EstadoRegistro::Activo
            && $row->fecha_salida === null
            && $row->fecha_ingreso?->toDateString() === '2026-02-01'))->toBeTrue()
        ->and($group->asesor_id)->toBe($advisor->id);
});

it('rolls back group creation and the first membership when a later member conflicts', function (): void {
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $other = Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $taken = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    GrupoCliente::factory()->create(['grupo_id' => $other->id, 'cliente_id' => $taken->id]);
    $fresh = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    $groups = Grupo::count();
    $rows = GrupoCliente::count();

    expect(fn () => app(GrupoMembershipService::class)->createGroup(
        ['asesor_id' => $advisor->id, 'creado_por_id' => $advisor->user_id, 'asesor_desde' => '2026-02-01', 'nombre' => 'Rollback', 'fecha_registro' => '2026-02-01', 'estado' => EstadoRegistro::Activo],
        [$fresh->id, $taken->id],
        $fresh->id,
    ))->toThrow(DomainException::class);

    expect(Grupo::count())->toBe($groups)->and(GrupoCliente::count())->toBe($rows);
});

it('rejects a leader outside the member list at the service level', function (): void {
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);
    $outsider = Cliente::factory()->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);
    $data = ['asesor_id' => $advisor->id, 'creado_por_id' => $advisor->user_id, 'nombre' => 'Sin líder válido', 'fecha_registro' => '2026-02-01'];

    expect(fn () => app(GrupoMembershipService::class)->createGroup($data, $members->modelKeys(), $outsider->id))
        ->toThrow(DomainException::class, 'El líder grupal debe ser uno de los integrantes seleccionados.')
        ->and(fn () => app(GrupoMembershipService::class)->createGroup($data, [$members[0]->id, $members[0]->id], $members[0]->id))
        ->toThrow(DomainException::class, 'El grupo requiere al menos 2 integrantes distintos.')
        ->and(Grupo::count())->toBe(0)
        ->and(GrupoCliente::count())->toBe(0);
});

it('rejects an inactive advisor at the service level without writing rows', function (): void {
    $inactive = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $inactive->id, 'estado' => EstadoRegistro::Activo]);

    expect(fn () => app(GrupoMembershipService::class)->createGroup(
        ['asesor_id' => $inactive->id, 'creado_por_id' => $inactive->user_id, 'nombre' => 'Asesor inactivo', 'fecha_registro' => '2026-02-01'],
        $members->modelKeys(),
        $members[0]->id,
    ))->toThrow(DomainException::class, 'El asesor asignado no existe o está inactivo.')
        ->and(Grupo::count())->toBe(0)
        ->and(GrupoCliente::count())->toBe(0);
});

it('enforces the product member range when the group is born from a solicitud', function (): void {
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $producto = ProductoFinanciero::factory()->grupal()->create(['integrantes_min' => 4, 'integrantes_max' => 6]);
    $data = ['asesor_id' => $advisor->id, 'creado_por_id' => $advisor->user_id, 'asesor_desde' => '2026-02-01', 'nombre' => 'Desde solicitud', 'fecha_registro' => '2026-02-01'];
    $few = Cliente::factory()->count(3)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);
    $many = Cliente::factory()->count(7)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);
    $right = Cliente::factory()->count(4)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);

    expect(fn () => app(GrupoMembershipService::class)->createGroup($data, $few->modelKeys(), $few[0]->id, $producto))
        ->toThrow(DomainException::class, 'entre 4 y 6 integrantes')
        ->and(fn () => app(GrupoMembershipService::class)->createGroup($data, $many->modelKeys(), $many[0]->id, $producto))
        ->toThrow(DomainException::class, 'entre 4 y 6 integrantes')
        ->and(Grupo::count())->toBe(0)
        ->and(GrupoCliente::count())->toBe(0);

    $grupo = app(GrupoMembershipService::class)->createGroup($data, $right->modelKeys(), $right[0]->id, $producto);

    expect($grupo->clientes()->count())->toBe(4)
        ->and($grupo->clientes()->wherePivot('rol', GrupoCliente::ROL_LIDER)->pluck('clientes.id')->all())->toBe([$right[0]->id]);
});

it('rejects an individual product for a group born from a solicitud', function (): void {
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $producto = ProductoFinanciero::factory()->individual()->create();
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);

    expect(fn () => app(GrupoMembershipService::class)->createGroup(
        ['asesor_id' => $advisor->id, 'creado_por_id' => $advisor->user_id, 'nombre' => 'Producto individual', 'fecha_registro' => '2026-02-01'],
        $members->modelKeys(),
        $members[0]->id,
        $producto,
    ))->toThrow(DomainException::class, 'El producto de un grupo debe ser de tipo grupal.')
        ->and(Grupo::count())->toBe(0);
});

it('creates the group as active regardless of the submitted state', function (): void {
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);

    $grupo = app(GrupoMembershipService::class)->createGroup(
        ['asesor_id' => $advisor->id, 'creado_por_id' => $advisor->user_id, 'asesor_desde' => '2026-02-01', 'nombre' => 'Nace activo', 'fecha_registro' => '2026-02-01', 'estado' => EstadoRegistro::Inactivo->value],
        $members->modelKeys(),
        $members[0]->id,
    );

    expect($grupo->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($grupo->clientes()->count())->toBe(2)
        ->and($grupo->clientes()->wherePivot('rol', GrupoCliente::ROL_LIDER)->pluck('clientes.id')->all())->toBe([$members[0]->id])
        ->and(GrupoCliente::query()->where('grupo_id', $grupo->id)->pluck('estado')->unique()->values()->all())->toBe([EstadoRegistro::Activo]);
});

it('binds a forged advisor on group creation to the authenticated advisor portfolio', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $advisor = Asesor::factory()->create(['user_id' => $user->id, 'estado' => EstadoRegistro::Activo]);
    $other = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $members = Cliente::factory()->count(2)->create(['asesor_id' => $advisor->id, 'estado' => EstadoRegistro::Activo]);

    Livewire::actingAs($user)->test(CreateGrupo::class)->fillForm([
        'asesor_id' => $other->id,
        'nombre' => 'Grupo del asesor',
        'fecha_registro' => '2026-02-01',
        'clientes' => $members->modelKeys(),
        'lider_grupal' => $members[0]->id,
    ])->call('create')->assertHasNoFormErrors();

    $group = Grupo::query()->where('nombre', 'Grupo del asesor')->sole();
    expect($group->asesor_id)->toBe($advisor->id)
        ->and($members->fresh()->pluck('asesor_id')->unique()->all())->toBe([$advisor->id]);
});

it('rejects an inactive advisor in bulk reassignment without changing the portfolio', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $inactive = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $group = Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $member = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $member->id]);

    Livewire::actingAs($admin)->test(ListGrupos::class)
        ->callTableBulkAction('cambiar_asesor', [$group], ['asesor_id' => $inactive->id])
        ->assertHasTableBulkActionErrors(['asesor_id']);

    expect($group->fresh()->asesor_id)->toBe($advisor->id)
        ->and($member->fresh()->asesor_id)->toBe($advisor->id);
});

it('lets an advisor reassign their own group and its members', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $advisor = Asesor::factory()->create(['user_id' => $user->id, 'estado' => EstadoRegistro::Activo]);
    $other = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $group = Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $member = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $member->id]);

    Livewire::actingAs($user)->test(EditGrupo::class, ['record' => $group->getRouteKey()])
        ->fillForm(['asesor_id' => $other->id, 'nombre' => 'Grupo propio'])
        ->call('save')->assertHasNoFormErrors();

    expect($group->fresh()->asesor_id)->toBe($other->id)
        ->and($group->fresh()->nombre)->toBe('Grupo propio')
        ->and($member->fresh()->asesor_id)->toBe($other->id);
});

it('rejects inactive advisors on ordinary edits without changing the portfolio', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    $advisor = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $inactive = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $group = Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $member = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $member->id]);
    $name = $group->nombre;

    Livewire::actingAs($admin)->test(EditGrupo::class, ['record' => $group->getRouteKey()])
        ->fillForm(['asesor_id' => $inactive->id, 'nombre' => 'No guardar'])
        ->call('save')->assertHasFormErrors(['asesor_id']);

    expect($group->fresh()->asesor_id)->toBe($advisor->id)
        ->and($group->fresh()->nombre)->toBe($name)
        ->and($member->fresh()->asesor_id)->toBe($advisor->id);
});

it('renders the group table within a flat query budget', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super_admin');
    for ($i = 0; $i < 8; $i++) {
        $group = Grupo::factory()->create(['nombre' => "Grupo presupuesto {$i}"]);
        $lider = Cliente::factory()->create(['asesor_id' => $group->asesor_id]);
        $miembro = Cliente::factory()->create(['asesor_id' => $group->asesor_id]);
        $ex = Cliente::factory()->create(['asesor_id' => $group->asesor_id]);
        GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $lider->id, 'rol' => GrupoCliente::ROL_LIDER]);
        GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $miembro->id]);
        GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $ex->id, 'fecha_salida' => '2026-01-01']);
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    Livewire::actingAs($admin)->test(ListGrupos::class)->assertSuccessful()->assertSeeText('Grupo presupuesto 7');

    expect($queries)->toBeLessThan(45);
});

it('denies an advisor transferring into a foreign portfolio with 403', function (string $entry): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole('Asesor');
    $advisor = Asesor::factory()->create(['user_id' => $user->id, 'estado' => EstadoRegistro::Activo]);
    $foreign = Asesor::factory()->create(['estado' => EstadoRegistro::Activo]);
    $origen = Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $destino = Grupo::factory()->create(['asesor_id' => $foreign->id]);
    $member = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $origen->id, 'cliente_id' => $member->id, 'rol' => GrupoCliente::ROL_LIDER, 'fecha_ingreso' => '2026-01-02']);
    $before = $membership->fresh()->getRawOriginal();
    $data = ['cliente_id' => $member->id, 'grupo_destino_id' => $destino->id, 'fecha_salida' => '2026-02-02'];

    // Raw callMountedAction keeps the 403 response inspectable via invade();
    // Filament's callAction helper would abort on the null component.
    $page = $entry === 'edit'
        ? Livewire::actingAs($user)->test(EditGrupo::class, ['record' => $origen->getRouteKey()])
        : Livewire::actingAs($user)->test(ListGrupos::class);
    if ($entry === 'list') {
        $data['grupo_origen_id'] = $origen->id;
    }
    $page->mountAction('transferirIntegrante');
    $page->setActionData($data);
    $page->call('callMountedAction');

    // After the aborted run the component instance is null; the response
    // is still reachable through the protected lastState of the Testable.
    $status = \Livewire\invade($page)->lastState->getResponse()->status();

    expect($status)->toBe(403)
        ->and($membership->fresh()->getRawOriginal())->toBe($before)
        ->and($origen->clientes()->count())->toBe(1)
        ->and($destino->todosLosIntegrantes()->count())->toBe(0)
        ->and($member->fresh()->asesor_id)->toBe($advisor->id);
})->with(['edit', 'list']);

it('lets a credit supervisor transfer between portfolios from the list page', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    Role::firstOrCreate(['name' => 'Jefe de creditos', 'guard_name' => 'web']);
    $jefe = User::factory()->create();
    $jefe->assignRole('Jefe de creditos');
    $origen = Grupo::factory()->create();
    $destino = Grupo::factory()->create();
    $member = Cliente::factory()->create(['asesor_id' => $origen->asesor_id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $origen->id, 'cliente_id' => $member->id, 'fecha_ingreso' => '2026-01-02']);

    Livewire::actingAs($jefe)->test(ListGrupos::class)
        ->callAction('transferirIntegrante', [
            'grupo_origen_id' => $origen->id,
            'cliente_id' => $member->id,
            'grupo_destino_id' => $destino->id,
            'fecha_salida' => '2026-02-02',
        ])
        ->assertHasNoActionErrors();

    expect($membership->fresh()->fecha_salida?->toDateString())->toBe('2026-02-02')
        ->and($membership->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($origen->clientes()->count())->toBe(0)
        ->and($destino->clientes()->whereKey($member->id)->exists())->toBeTrue()
        ->and($member->fresh()->asesor_id)->toBe($destino->asesor_id)
        ->and($member->fresh()->asesor_asignado_por_id)->toBe($jefe->id);
});

it('preserves the portfolio when a service update omits the advisor', function () {
    $advisor = Asesor::factory()->create();
    $group = Grupo::factory()->create(['asesor_id' => $advisor->id]);
    $member = Cliente::factory()->create(['asesor_id' => $advisor->id]);
    $membership = GrupoCliente::factory()->create(['grupo_id' => $group->id, 'cliente_id' => $member->id]);
    $memberBefore = $member->fresh()->getRawOriginal();
    $membershipBefore = $membership->fresh()->getRawOriginal();

    app(\App\Aplicacion\Grupos\GrupoMembershipService::class)->updateGroup($group, ['nombre' => 'Nombre actualizado']);

    expect($group->fresh()->nombre)->toBe('Nombre actualizado');
    expect($group->fresh()->asesor_id)->toBe($advisor->id);
    expect($member->fresh()->getRawOriginal())->toBe($memberBefore);
    expect($membership->fresh()->getRawOriginal())->toBe($membershipBefore);
});
