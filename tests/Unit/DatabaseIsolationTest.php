<?php

use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class);

it('rejects a cached configuration pointing tests at the application database', function () {
    config(['database.connections.mysql.database' => 'emprendeconmigo']);
    DB::purge('mysql');

    expect(fn () => $this->assertTestDatabase())->toThrow(RuntimeException::class);
});
