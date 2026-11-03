<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Permissions;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'lastname',
        'dni',
        'birthdate',
        'license',
        'address',
        'phone',
        'email',
        'password',
        'usertype_id',
        'profile_id',
        'status',
        'profile_photo_path',
    ];

    /** Permisos efectivos ya calculados en esta petición (el Gate pregunta muchas veces por usuario). */
    protected ?array $permissionCache = null;

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'birthdate' => 'date',
            'password' => 'hashed',
            'status' => 'boolean',
        ];
    }

    /** Tipo de personal (conductor, ayudante, ...). Nulo en cuentas de sistema. */
    public function usertype(): BelongsTo
    {
        return $this->belongsTo(UserType::class, 'usertype_id');
    }

    /** Perfil de acceso (tipo de usuario) de las cuentas de sistema. Nulo en el personal y en cuentas sin permisos. */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    /** Ajustes individuales sobre los permisos del perfil. */
    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** ¿Es personal operativo (conductor, ayudante, ...)? Las cuentas de sistema (administradores) no tienen tipo. */
    public function isPersonnel(): bool
    {
        return $this->usertype_id !== null;
    }

    /** Personal operativo (tiene tipo de personal); excluye las cuentas de sistema. */
    public function scopePersonnel(Builder $query): Builder
    {
        return $query->whereNotNull('usertype_id');
    }

    /** Cuentas de sistema: las que usan el panel (no tienen tipo de personal). */
    public function scopeAccounts(Builder $query): Builder
    {
        return $query->whereNull('usertype_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /** ¿Tiene el perfil de administrador? Puede todo y sus permisos no se restringen. */
    public function isAdministrator(): bool
    {
        return $this->profile?->is_admin === true;
    }

    /**
     * Permisos efectivos: los de su perfil, más los que se le añadieron y menos los que se le quitaron. Un
     * administrador los tiene todos.
     *
     * @return array<int, string>
     */
    public function permissionKeys(): array
    {
        if ($this->permissionCache !== null) {
            return $this->permissionCache;
        }

        if ($this->isAdministrator()) {
            return $this->permissionCache = Permissions::all();
        }

        $keys = $this->profile?->permissionKeys() ?? [];

        foreach ($this->permissionOverrides as $override) {
            $keys = $override->granted
                ? array_merge($keys, [$override->permission])
                : array_diff($keys, [$override->permission]);
        }

        return $this->permissionCache = Permissions::prune(Permissions::known(array_values(array_unique($keys))));
    }

    public function hasPermission(string $key): bool
    {
        return in_array($key, $this->permissionKeys(), true);
    }

    /**
     * Guarda el conjunto final de permisos como ajustes sobre su perfil: lo que el perfil ya da no se repite, lo
     * que falta se anota como quitado y lo que sobra, como añadido. Así, si el perfil cambia después, el usuario
     * hereda el cambio salvo en lo que se le ajustó a propósito.
     */
    public function setPermissions(array $final): void
    {
        $base = $this->profile?->permissionKeys() ?? [];
        $final = Permissions::complete($final);

        $rows = [];
        foreach (array_diff($final, $base) as $key) {
            $rows[] = ['permission' => $key, 'granted' => true];
        }
        foreach (array_diff($base, $final) as $key) {
            $rows[] = ['permission' => $key, 'granted' => false];
        }

        DB::transaction(function () use ($rows) {
            $this->permissionOverrides()->delete();
            $this->permissionOverrides()->createMany($rows);
        });

        $this->flushPermissions();
    }

    /** Descarta lo calculado (tras cambiar su perfil o sus permisos). */
    public function flushPermissions(): void
    {
        $this->permissionCache = null;
        $this->unsetRelation('profile');
        $this->unsetRelation('permissionOverrides');
    }

    /** Busca por DNI, nombres o apellidos; cada palabra escrita debe aparecer en alguno de los tres. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        foreach (preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . $word . '%';

            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('lastname', 'like', $like)
                ->orWhere('dni', 'like', $like));
        }

        return $query;
    }

    /** Nombres y apellidos. */
    public function getFullNameAttribute(): string
    {
        return trim($this->name . ' ' . $this->lastname);
    }

    /**
     * Contrato activo que cubre la fecha (hoy por defecto). La programación solo puede asignar
     * a personal que tenga uno.
     */
    public function contractOn(CarbonInterface|string|null $date = null): ?Contract
    {
        return $this->contracts()->activeOn($date ?? now())->latest('start_date')->first();
    }

    public function vacations(): HasMany
    {
        return $this->hasMany(Vacation::class);
    }

    /** ¿Tiene vacaciones APROBADAS en la fecha? Las pendientes y rechazadas no lo sacan de la programación. */
    public function isOnVacationOn(CarbonInterface|string|null $date = null): bool
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : ($date ?? now()->toDateString());

        return $this->vacations()->approved()
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists();
    }

    /**
     * ¿Se lo puede asignar en la programación ese día? Necesita un contrato activo y no estar de vacaciones.
     * (La asistencia se valida aparte: es la del día en que se inicia el recorrido.)
     */
    public function isAvailableOn(CarbonInterface|string|null $date = null): bool
    {
        return $this->contractOn($date) !== null && ! $this->isOnVacationOn($date);
    }

    /** ¿Marcó asistencia (presente) ese día? De esto depende que su vehículo pueda iniciar el recorrido. */
    public function hasAttendedOn(CarbonInterface|string|null $date = null): bool
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : ($date ?? now()->toDateString());

        return $this->attendances()->present()->whereDate('marked_at', $date)->exists();
    }

    public function getPhotoUrlAttribute(): string
    {
        return $this->profile_photo_path
            ? asset('storage/' . $this->profile_photo_path)
            : asset('images/no_user.svg');
    }
}
