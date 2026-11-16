<?php

namespace Database\Factories;

use App\Enums\EstadoRegistro;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Persona>
 */
class PersonaFactory extends Factory
{
    public function definition(): array
    {
        $faker = FakerFactory::create('es_PE');
        $firstNames = ['Juan', 'María', 'Carlos', 'Ana', 'Luis', 'Carmen', 'José', 'Isabel'];
        $lastNames = ['García', 'López', 'Martínez', 'González'];

        return [
            'dni' => $faker->unique()->numerify('########'),
            'nombre' => $faker->randomElement($firstNames),
            'apellidos' => $faker->randomElement($lastNames).' '.$faker->randomElement($lastNames),
            'sexo' => $faker->randomElement(['Masculino', 'Femenino']),
            'fecha_nacimiento' => $faker->date('Y-m-d'),
            'celular' => '9'.$faker->numberBetween(10000000, 99999999),
            'correo' => 'user'.$faker->unique()->numberBetween(1, 9999).'@example.com',
            'direccion' => 'Calle '.$faker->numberBetween(1, 999),
            'distrito' => $faker->randomElement(['Lima', 'Surco']),
            'estado_civil' => $faker->randomElement(['Soltero', 'Casado']),
            'estado' => EstadoRegistro::Activo->value,
        ];
    }
}
