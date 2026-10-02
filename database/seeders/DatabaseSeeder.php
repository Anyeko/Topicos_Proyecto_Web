<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            UserTypeSeeder::class,
            VehicleCatalogSeeder::class,
            ScheduleSeeder::class,
        ]);

        // Cuenta de sistema para ingresar al panel (credenciales en .env).
        // Sin ADMIN_PASSWORD se genera una clave aleatoria y se muestra una sola vez.
        $password = env('ADMIN_PASSWORD') ?: Str::random(16);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn('ADMIN_PASSWORD no está definido en .env. Clave generada para el administrador: ' . $password);
        }

        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@rsu.test')],
            [
                'name' => 'Administrador RSU',
                'password' => $password,
                'email_verified_at' => now(),
            ]
        );

        if (app()->environment('local')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
