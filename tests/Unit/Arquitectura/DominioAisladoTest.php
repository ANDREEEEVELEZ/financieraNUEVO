<?php

use Illuminate\Support\Facades\File;

uses(Tests\TestCase::class);

it('keeps app/Dominio free of framework and adapter imports', function (): void {
    $root = app_path('Dominio');

    expect(File::isDirectory($root))->toBeTrue();

    $forbidden = [
        'App\\Models\\',
        'App\\Aplicacion\\',
        'App\\Services\\',
        'App\\Filament\\',
        'App\\Http\\',
        'App\\Policies\\',
        'Illuminate\\',
        'Laravel\\',
        'Filament\\',
    ];

    $violations = [];

    foreach (File::allFiles($root) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all('/^use\s+([^;]+);/m', File::get($file->getPathname()), $matches);

        foreach ($matches[1] as $import) {
            foreach ($forbidden as $prefix) {
                if (str_starts_with(trim($import), $prefix)) {
                    $violations[] = $file->getRelativePathname().' imports '.trim($import);
                }
            }
        }
    }

    expect($violations)->toBe([]);
});
