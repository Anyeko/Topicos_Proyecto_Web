<?php

namespace Tests\Feature\Admin;

use App\Models\Profile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración del Avance 07 crea los perfiles y deja a las cuentas que ya existían como administradoras (hasta ahora
 * toda cuenta de sistema podía todo). Quien viene del Avance 06 la ejecuta con `php artisan migrate`.
 */
class ProfilesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_11_03_000001_create_profiles_and_permissions_tables';

    private function migrate(): void
    {
        Artisan::call('migrate', ['--path' => 'database/migrations/' . self::MIGRATION . '.php']);
    }

    /** Deja la base como la tenía el Avance 06: sin perfiles ni la columna de perfil. */
    private function asAvance06(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 100, '--path' => 'database/migrations/' . self::MIGRATION . '.php']);
    }

    private function user(string $email, ?int $usertypeId = null): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Cuenta', 'email' => $email, 'password' => 'x', 'usertype_id' => $usertypeId, 'status' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_rollback_leaves_the_avance_06_structure(): void
    {
        $this->asAvance06();

        $this->assertFalse(Schema::hasTable('profiles'));
        $this->assertFalse(Schema::hasTable('profile_permissions'));
        $this->assertFalse(Schema::hasTable('user_permissions'));
        $this->assertFalse(Schema::hasColumn('users', 'profile_id'));
    }

    public function test_the_accounts_that_already_existed_become_administrators_and_the_personnel_does_not(): void
    {
        $this->asAvance06();
        $typeId = DB::table('usertypes')->insertGetId(['name' => 'Conductor', 'created_at' => now(), 'updated_at' => now()]);
        $account = $this->user('admin@rsu.test');
        $second = $this->user('otra@rsu.test');
        $person = $this->user('conductor@rsu.test', $typeId);

        $this->migrate();

        $adminId = Profile::administrator()->id;
        $this->assertSame($adminId, (int) DB::table('users')->where('id', $account)->value('profile_id'));
        $this->assertSame($adminId, (int) DB::table('users')->where('id', $second)->value('profile_id'));
        $this->assertNull(DB::table('users')->where('id', $person)->value('profile_id'));
    }

    public function test_it_creates_the_administrator_and_the_proposed_profiles_with_their_permissions(): void
    {
        $this->asAvance06();
        $this->migrate();

        $this->assertSame(
            ['Administrador', 'Gestión vehicular', 'Control de personal', 'Programación y cambios', 'Solo consulta'],
            Profile::orderBy('id')->pluck('name')->all()
        );
        $this->assertSame(1, Profile::where('is_admin', true)->count());
        $this->assertGreaterThan(0, Profile::where('name', 'Control de personal')->first()->permissions()->count());
        $this->assertSame(0, Profile::administrator()->permissions()->count(), 'El administrador no guarda permisos: los tiene todos');
    }

    public function test_running_it_again_does_not_duplicate_anything(): void
    {
        $this->asAvance06();
        $this->user('admin@rsu.test');
        $this->migrate();
        $profiles = Profile::count();
        $permissions = DB::table('profile_permissions')->count();
        $profileOfAccount = DB::table('users')->value('profile_id');

        DB::table('migrations')->where('migration', self::MIGRATION)->delete(); // como si se hubiera perdido el registro
        $this->migrate();

        $this->assertSame($profiles, Profile::count());
        $this->assertSame($permissions, DB::table('profile_permissions')->count());
        $this->assertEquals($profileOfAccount, DB::table('users')->value('profile_id'));
    }

    /** Lo que deja una ejecución interrumpida en MySQL (la estructura no se deshace): una tabla creada y la migración sin registrar. */
    public function test_a_half_applied_migration_is_finished_instead_of_failing(): void
    {
        $this->asAvance06();
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->timestamps();
        });
        $this->user('admin@rsu.test');

        $this->migrate(); // antes de ser tolerante habría fallado con «table profiles already exists»

        $this->assertTrue(Schema::hasTable('profile_permissions'));
        $this->assertTrue(Schema::hasTable('user_permissions'));
        $this->assertTrue(Schema::hasColumn('users', 'profile_id'));
        $this->assertTrue(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
        $this->assertSame(Profile::administrator()->id, (int) DB::table('users')->value('profile_id'));
    }

    public function test_the_default_profiles_are_not_overwritten_when_they_are_ensured_again(): void
    {
        $profile = Profile::where('name', 'Solo consulta')->first();
        $profile->update(['description' => 'Descripción propia']);
        $profile->syncPermissions(['colors.view']);

        Profile::ensureDefaults();

        $profile->refresh();
        $this->assertSame('Descripción propia', $profile->description);
        $this->assertSame(['colors.view'], $profile->permissionKeys());
        $this->assertSame(5, Profile::count());
    }

    public function test_a_deleted_default_profile_is_created_again(): void
    {
        Profile::where('name', 'Gestión vehicular')->delete();

        Profile::ensureDefaults();

        $this->assertSame(5, Profile::count());
        $this->assertGreaterThan(0, Profile::where('name', 'Gestión vehicular')->first()->permissions()->count());
    }

    public function test_the_administrator_profile_is_never_duplicated_even_if_it_was_renamed(): void
    {
        Profile::administrator()->update(['name' => 'Jefatura']);

        Profile::ensureDefaults();

        $this->assertSame(1, Profile::where('is_admin', true)->count());
        $this->assertSame('Jefatura', Profile::administrator()->name);
        $this->assertSame(0, Profile::where('name', 'Administrador')->count());
    }
}
