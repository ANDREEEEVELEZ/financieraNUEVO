<?php

use App\Aplicacion\Cartera\AsesorCarteraQuery;
use App\Enums\EstadoRegistro;
use App\Filament\Dashboard\Resources\AsesorResource;
use App\Filament\Dashboard\Resources\AsesorResource\Pages\ListAsesors;
use App\Models\Asesor;
use App\Models\Cliente;
use App\Models\Grupo;
use App\Models\GrupoCliente;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));

    foreach (['super_admin', 'Asesor', 'Jefe de operaciones', 'Jefe de creditos'] as $role) {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
    }

    $this->crearAsesor = function (string $sufijo): array {
        $user = User::factory()->create(['email' => "cartera.{$sufijo}@example.test"]);
        $user->assignRole('Asesor');

        $asesor = Asesor::factory()->create([
            'user_id' => $user->id,
            'codigo_asesor' => 'ASR-'.$sufijo,
            'estado' => EstadoRegistro::Activo->value,
        ]);

        return compact('user', 'asesor');
    };

    $this->crearJefatura = function (string $rol): User {
        $user = User::factory()->create(['email' => 'cartera.'.str($rol)->slug().'@example.test']);
        $user->assignRole($rol);

        return $user;
    };
});

it('fails closed for a user without an authorized role', function (): void {
    $user = User::factory()->create();

    expect(app(AsesorCarteraQuery::class)->for($user)->count())->toBe(0);
});

it('fails closed for an advisor without an asesor row', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Asesor');

    expect(app(AsesorCarteraQuery::class)->for($user)->count())->toBe(0);
});

it('limits an advisor to their own row', function (): void {
    ['user' => $ownUser, 'asesor' => $ownAsesor] = ($this->crearAsesor)('A');
    ($this->crearAsesor)('B');

    $rows = app(AsesorCarteraQuery::class)->for($ownUser)->get();

    expect($rows->modelKeys())->toBe([$ownAsesor->id]);
});

it('lets operations and credit supervisors see every advisor', function (string $rol): void {
    ($this->crearAsesor)('A');
    ($this->crearAsesor)('B');
    $supervisor = ($this->crearJefatura)($rol);

    expect(app(AsesorCarteraQuery::class)->for($supervisor)->count())->toBe(2);
})->with(['super_admin', 'Jefe de operaciones', 'Jefe de creditos']);

it('derives group and current member counts without counting former members', function (): void {
    ['asesor' => $asesor] = ($this->crearAsesor)('A');
    $supervisor = ($this->crearJefatura)('Jefe de creditos');

    $grupo = Grupo::factory()->create(['asesor_id' => $asesor->id]);
    $activo = Cliente::factory()->create(['asesor_id' => $asesor->id]);
    $salido = Cliente::factory()->create(['asesor_id' => $asesor->id]);

    GrupoCliente::factory()->create([
        'grupo_id' => $grupo->id,
        'cliente_id' => $activo->id,
        'fecha_salida' => null,
    ]);
    GrupoCliente::factory()->create([
        'grupo_id' => $grupo->id,
        'cliente_id' => $salido->id,
        'fecha_salida' => '2026-01-01',
    ]);

    $row = app(AsesorCarteraQuery::class)->for($supervisor)->whereKey($asesor->id)->sole();

    expect($row->grupos_count)->toBe(1)
        ->and($row->integrantes_count)->toBe(1);
});

it('does not grow the query count with the number of advisors', function (): void {
    $supervisor = ($this->crearJefatura)('Jefe de creditos');
    Asesor::factory()->count(2)->create();

    $baseline = app(AsesorCarteraQuery::class)->for($supervisor);
    DB::enableQueryLog();
    $baseline->get();
    $twoAdvisors = count(DB::getQueryLog());
    DB::flushQueryLog();

    Asesor::factory()->count(6)->create();
    DB::flushQueryLog();

    $growing = app(AsesorCarteraQuery::class)->for($supervisor);
    $growing->get();
    $eightAdvisors = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($twoAdvisors)->toBe(1)
        ->and($eightAdvisors)->toBe($twoAdvisors);
});

it('lists only the advisor own row on the panel', function (): void {
    ['user' => $ownUser, 'asesor' => $ownAsesor] = ($this->crearAsesor)('A');
    ['asesor' => $other] = ($this->crearAsesor)('B');

    Livewire::actingAs($ownUser)->test(ListAsesors::class)
        ->assertCanSeeTableRecords([$ownAsesor])
        ->assertCanNotSeeTableRecords([$other]);
});

it('lets a credit supervisor list every advisor on the panel', function (): void {
    ['asesor' => $first] = ($this->crearAsesor)('A');
    ['asesor' => $second] = ($this->crearAsesor)('B');
    $supervisor = ($this->crearJefatura)('Jefe de creditos');

    Livewire::actingAs($supervisor)->test(ListAsesors::class)
        ->assertCanSeeTableRecords([$first, $second]);
});

it('does not expose personal data in the advisor listing', function (): void {
    ['asesor' => $asesor] = ($this->crearAsesor)('A');
    $supervisor = ($this->crearJefatura)('Jefe de creditos');

    $page = Livewire::actingAs($supervisor)->test(ListAsesors::class);

    $columns = collect($page->instance()->getTable()->getColumns())
        ->map(fn ($column): string => $column->getName());

    expect($columns)->not->toContain('persona.dni')
        ->not->toContain('persona.celular')
        ->not->toContain('persona.correo')
        ->and($page->html())->not->toContain($asesor->persona->dni)
        ->not->toContain($asesor->persona->correo);
});

it('answers not found when an advisor opens another advisor record by URL', function (): void {
    ['user' => $ownUser] = ($this->crearAsesor)('A');
    ['asesor' => $other] = ($this->crearAsesor)('B');

    $this->actingAs($ownUser)
        ->get(AsesorResource::getUrl('edit', ['record' => $other]))
        ->assertNotFound();
});

it('keeps the advisor record closed to its own advisor', function (): void {
    ['user' => $ownUser, 'asesor' => $ownAsesor] = ($this->crearAsesor)('A');

    $this->actingAs($ownUser)
        ->get(AsesorResource::getUrl('edit', ['record' => $ownAsesor]))
        ->assertForbidden();
});
