<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Perfil de acceso («tipo de usuario»): un conjunto de permisos que se asigna de una vez a quien lo recibe, p. ej.
 * «Control de personal». El perfil de administrador (is_admin) lo puede todo y no se restringe ni se elimina.
 */
class Profile extends Model
{
    public const ADMINISTRATOR = 'Administrador';

    protected $fillable = ['name', 'description', 'is_admin'];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(ProfilePermission::class);
    }

    /** El perfil de administrador (siempre existe: lo crea la migración). */
    public static function administrator(): ?self
    {
        return static::where('is_admin', true)->first();
    }

    /** Permisos del perfil; el administrador tiene todos. @return array<int, string> */
    public function permissionKeys(): array
    {
        if ($this->is_admin) {
            return Permissions::all();
        }

        $rows = $this->relationLoaded('permissions') ? $this->permissions : $this->permissions()->get();

        return Permissions::known($rows->pluck('permission')->all());
    }

    /** Reemplaza los permisos del perfil por los indicados (con «Ver» añadido donde haga falta). */
    public function syncPermissions(array $keys): void
    {
        $keys = Permissions::complete($keys);

        DB::transaction(function () use ($keys) {
            $this->permissions()->delete();
            $this->permissions()->createMany(array_map(fn (string $key) => ['permission' => $key], $keys));
        });

        $this->unsetRelation('permissions');
    }

    /**
     * Crea los perfiles que trae el sistema. Se puede repetir sin riesgo: los que ya existen no se tocan (el
     * administrador solo se asegura de seguir marcado como tal), así que no se pisan los cambios que alguien les hizo.
     */
    public static function ensureDefaults(): void
    {
        foreach (Permissions::defaultProfiles() as $name => $definition) {
            $profile = $definition['admin']
                ? (static::administrator() ?? static::firstOrNew(['name' => $name]))
                : static::firstOrNew(['name' => $name]);
            $isNew = ! $profile->exists;

            if ($isNew) {
                $profile->description = $definition['description'];
            }

            $profile->is_admin = $definition['admin'];
            $profile->save();

            if ($isNew && ! $definition['admin']) {
                $profile->syncPermissions($definition['permissions']);
            }
        }
    }
}
