<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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
        'status',
        'profile_photo_path',
    ];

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

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /** Personal con asistencia (presente) registrada ese día: el que ya está trabajando. */
    public function scopeAttendedOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query->whereHas('attendances', fn (Builder $q) => $q->present()->whereDate('marked_at', $date));
    }

    /** Personal que se puede asignar ese día: con contrato activo que cubra la fecha y sin vacaciones aprobadas. */
    public function scopeAvailableOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $query
            ->whereHas('contracts', fn (Builder $q) => $q->activeOn($date))
            ->whereDoesntHave('vacations', fn (Builder $q) => $q->approved()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date));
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
