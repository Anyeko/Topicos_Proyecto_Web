<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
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
            ChangeReasonSeeder::class,
            UbigeoSeeder::class,
            ZoneSeeder::class,
        ]);

        // Cuenta de sistema para ingresar al panel (credenciales en .env).
        // Sin ADMIN_PASSWORD se genera una clave aleatoria y se muestra una sola vez.
        $password = env('ADMIN_PASSWORD') ?: Str::random(16);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn('ADMIN_PASSWORD no está definido en .env. Clave generada para el administrador: ' . $password);
        }

        $admin = User::firstOrNew(['email' => env('ADMIN_EMAIL', 'admin@rsu.test')]);
        $admin->name = 'Administrador RSU';
        $admin->email_verified_at ??= now();
        $admin->profile_id = Profile::administrator()->id; // acceso total al panel

        // Solo se regraba la clave si cambió: un hash nuevo invalida las sesiones abiertas del administrador.
        if (! $admin->exists || ! Hash::check($password, $admin->password)) {
            $admin->password = $password;
        }

        $admin->save();

        if (app()->environment('local')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
