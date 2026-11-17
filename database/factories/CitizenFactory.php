<?php

namespace Database\Factories;

use App\Models\Citizen;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<Citizen> */
class CitizenFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            // Ocho dígitos distintos en cada llamada (el DNI es único).
            'dni' => (string) fake()->unique()->numerify('4#######'),
            'name' => fake()->firstName(),
            'lastname' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'zone_id' => null,
            'status' => true,
        ];
    }
}
