<?php

use App\Aplicacion\Cartera\AsesorService;
use App\Enums\EstadoPrestamo;
use App\Enums\EstadoRegistro;
use App\Models\Asesor;
use App\Models\Grupo;
use App\Models\Persona;
use App\Models\Prestamo;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('rejects direct retirement while groups remain assigned', function (EstadoRegistro $groupState) {
    $asesor = Asesor::factory()->create();
    $grupo = Grupo::factory()->create(['asesor_id' => $asesor->id, 'estado' => $groupState]);
    $advisorBefore = $asesor->fresh()->getRawOriginal();
    $accountBefore = $asesor->user->fresh()->getRawOriginal();
    $groupBefore = $grupo->fresh()->getRawOriginal();

    expect(fn () => app(AsesorService::class)->setActive($asesor, false))
        ->toThrow(DomainException::class);

    expect($asesor->fresh()->getRawOriginal())->toBe($advisorBefore);
    expect($asesor->user->fresh()->getRawOriginal())->toBe($accountBefore);
    expect($grupo->fresh()->getRawOriginal())->toBe($groupBefore);
})->with([EstadoRegistro::Activo, EstadoRegistro::Inactivo]);

it('rejects retirement while non-terminal loans remain in the portfolio', function (EstadoPrestamo $estado) {
    $asesor = Asesor::factory()->create();
    Prestamo::factory()->create(['asesor_id' => $asesor->id, 'estado' => $estado->value]);
    $asesorBefore = $asesor->fresh()->getRawOriginal();
    $accountBefore = $asesor->user->fresh()->getRawOriginal();

    expect(fn () => app(AsesorService::class)->setActive($asesor, false))
        ->toThrow(DomainException::class);

    expect($asesor->fresh()->getRawOriginal())->toBe($asesorBefore)
        ->and($asesor->user->fresh()->getRawOriginal())->toBe($accountBefore);
})->with([
    EstadoPrestamo::Pendiente,
    EstadoPrestamo::Observado,
    EstadoPrestamo::Aprobado,
    EstadoPrestamo::Firmado,
    EstadoPrestamo::Activo,
]);

it('allows retirement when only terminal loans remain', function (EstadoPrestamo $estado) {
    $asesor = Asesor::factory()->create();
    Prestamo::factory()->create(['asesor_id' => $asesor->id, 'estado' => $estado->value]);

    app(AsesorService::class)->setActive($asesor, false);

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Inactivo)
        ->and($asesor->user->fresh()->active)->toBeFalse();
})->with([
    EstadoPrestamo::Finalizado,
    EstadoPrestamo::Rechazado,
    EstadoPrestamo::Cancelado,
]);

it('retires an advisor and account through the service when no groups remain assigned', function () {
    $asesor = Asesor::factory()->create();

    app(AsesorService::class)->setActive($asesor, false);

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Inactivo);
    expect($asesor->user->fresh()->active)->toBeFalse();
    $this->assertDatabaseHas('asesores', ['id' => $asesor->id, 'estado' => 'inactivo']);
    $this->assertDatabaseHas('users', ['id' => $asesor->user_id, 'active' => false]);
});

it('allows activation with an assigned group without applying the retirement guard', function () {
    $asesor = Asesor::factory()->create(['estado' => EstadoRegistro::Inactivo]);
    $asesor->user->update(['active' => false]);
    $grupo = Grupo::factory()->create(['asesor_id' => $asesor->id]);
    $groupBefore = $grupo->fresh()->getRawOriginal();

    app(AsesorService::class)->setActive($asesor, true);

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo);
    expect($asesor->user->fresh()->active)->toBeTrue();
    expect($grupo->fresh()->getRawOriginal())->toBe($groupBefore);
});

it('creates persona, asesor and user with the advisor role in one transaction', function () {
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);

    $asesor = app(AsesorService::class)->create([
        'persona' => [
            'dni' => '11222333',
            'nombre' => 'Bruno',
            'apellidos' => 'Diaz',
            'sexo' => 'Masculino',
            'fecha_nacimiento' => '1990-01-01',
            'celular' => '987654321',
            'correo' => 'bruno@example.test',
            'direccion' => 'Calle Uno 123',
            'distrito' => 'Sullana',
            'estado_civil' => 'Soltero',
        ],
        'user' => [
            'name' => 'bruno',
            'email' => 'bruno.cuenta@example.test',
            'password' => 'secreto123',
        ],
        'codigo_asesor' => 'ASR-0100',
        'fecha_ingreso' => '2026-02-01',
    ]);

    expect($asesor->estado)->toBe(EstadoRegistro::Activo)
        ->and($asesor->fecha_ingreso->toDateString())->toBe('2026-02-01')
        ->and($asesor->persona->dni)->toBe('11222333')
        ->and($asesor->user->email)->toBe('bruno.cuenta@example.test')
        ->and($asesor->user->active)->toBeTrue()
        ->and($asesor->user->hasRole('Asesor'))->toBeTrue();
});

it('issues the dni as the initial password and demands a change at first login', function () {
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);

    $asesor = app(AsesorService::class)->create([
        'persona' => [
            'dni' => '66777888',
            'nombre' => 'Elena',
            'apellidos' => 'Prado',
            'sexo' => 'Femenino',
            'correo' => 'elena@example.test',
        ],
        'user' => [
            'name' => 'elena',
            'email' => 'elena.cuenta@example.test',
        ],
        'codigo_asesor' => 'ASR-0500',
        'fecha_ingreso' => '2026-02-01',
    ]);

    expect($asesor->user->must_change_password)->toBeTrue()
        ->and(Hash::check('66777888', $asesor->user->fresh()->password))->toBeTrue();
});

it('re-arms the change flag when an admin resets the password on edit', function () {
    $asesor = Asesor::factory()->create();
    $asesor->user->update(['must_change_password' => false]);

    app(AsesorService::class)->update($asesor, [
        'user' => ['password' => 'nueva-clave-99'],
    ]);

    expect($asesor->user->fresh()->must_change_password)->toBeTrue()
        ->and(Hash::check('nueva-clave-99', $asesor->user->fresh()->password))->toBeTrue();
});

it('rejects a duplicated dni or correo without leaving rows behind', function (string $campo) {
    $existente = Asesor::factory()->create();

    $personaData = [
        'dni' => '44555666',
        'nombre' => 'Carla',
        'apellidos' => 'Rojas',
        'sexo' => 'Femenino',
        'correo' => 'carla@example.test',
    ];
    $personaData[$campo] = $campo === 'dni'
        ? $existente->persona->dni
        : $existente->persona->correo;

    $antes = [Persona::count(), User::count(), Asesor::count()];

    expect(fn () => app(AsesorService::class)->create([
        'persona' => $personaData,
        'user' => [
            'name' => 'carla',
            'email' => 'carla.cuenta@example.test',
            'password' => 'secreto123',
        ],
        'codigo_asesor' => 'ASR-0200',
        'fecha_ingreso' => '2026-02-01',
    ]))->toThrow(QueryException::class);

    expect([Persona::count(), User::count(), Asesor::count()])->toBe($antes);
})->with(['dni', 'correo']);

it('leaves no partial rows when a later step of the alta fails', function (string $paso) {
    Role::firstOrCreate(['name' => 'Asesor', 'guard_name' => 'web']);

    if ($paso === 'correo de cuenta') {
        User::factory()->create(['email' => 'cuenta.tomada@example.test']);
    } else {
        Asesor::factory()->create(['codigo_asesor' => 'ASR-0300']);
    }

    $antes = [Persona::count(), User::count(), Asesor::count()];

    expect(fn () => app(AsesorService::class)->create([
        'persona' => [
            'dni' => '55666777',
            'nombre' => 'Dario',
            'apellidos' => 'Solis',
            'sexo' => 'Masculino',
            'correo' => 'dario@example.test',
        ],
        'user' => [
            'name' => 'dario',
            'email' => $paso === 'correo de cuenta' ? 'cuenta.tomada@example.test' : 'dario.cuenta@example.test',
            'password' => 'secreto123',
        ],
        'codigo_asesor' => $paso === 'codigo de asesor' ? 'ASR-0300' : 'ASR-0301',
        'fecha_ingreso' => '2026-02-01',
    ]))->toThrow(QueryException::class);

    expect([Persona::count(), User::count(), Asesor::count()])->toBe($antes);
})->with(['correo de cuenta', 'codigo de asesor']);

it('ignores lifecycle and identity keys when editing an advisor', function () {
    $asesor = Asesor::factory()->create();
    Grupo::factory()->create(['asesor_id' => $asesor->id]);
    $personaAjena = Persona::factory()->create();
    $cuentaAjena = User::factory()->create();
    $personaId = $asesor->persona_id;
    $userId = $asesor->user_id;

    app(AsesorService::class)->update($asesor, [
        'estado' => EstadoRegistro::Inactivo->value,
        'persona_id' => $personaAjena->id,
        'user_id' => $cuentaAjena->id,
    ]);

    expect($asesor->fresh()->estado)->toBe(EstadoRegistro::Activo)
        ->and($asesor->fresh()->persona_id)->toBe($personaId)
        ->and($asesor->fresh()->user_id)->toBe($userId);
});

it('keeps the dni immutable when editing an advisor', function () {
    $asesor = Asesor::factory()->create();
    $dniOriginal = $asesor->persona->dni;

    app(AsesorService::class)->update($asesor, [
        'persona' => ['dni' => '99888777'],
    ]);

    expect($asesor->persona->fresh()->dni)->toBe($dniOriginal);
});

it('updates persona, account and advisor fields and keeps a blank password', function () {
    $asesor = Asesor::factory()->create();
    $password = $asesor->user->getRawOriginal('password');

    app(AsesorService::class)->update($asesor, [
        'persona' => ['celular' => '911222333', 'correo' => 'editado@example.test'],
        'user' => ['name' => 'nuevo.nombre', 'email' => 'nueva.cuenta@example.test', 'password' => ''],
        'codigo_asesor' => 'ASR-0400',
        'fecha_ingreso' => '2026-03-01',
    ]);

    expect($asesor->persona->fresh()->celular)->toBe('911222333')
        ->and($asesor->persona->fresh()->correo)->toBe('editado@example.test')
        ->and($asesor->user->fresh()->name)->toBe('nuevo.nombre')
        ->and($asesor->user->fresh()->email)->toBe('nueva.cuenta@example.test')
        ->and($asesor->user->fresh()->getRawOriginal('password'))->toBe($password)
        ->and($asesor->user->fresh()->must_change_password)->toBeFalse()
        ->and($asesor->fresh()->codigo_asesor)->toBe('ASR-0400')
        ->and($asesor->fresh()->fecha_ingreso->toDateString())->toBe('2026-03-01');
});
