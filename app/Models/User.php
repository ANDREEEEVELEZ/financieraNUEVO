<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\EstadoRegistro;
use App\Models\Builders\DomainBuilder;
use Filament\Models\Contracts\FilamentUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public function newEloquentBuilder($query): DomainBuilder
    {
        return new DomainBuilder($query);
    }

    public function delete()
    {
        return $this->update(['active' => false]);
    }

    public function forceDelete()
    {
        throw new \LogicException('Account identities are retained for audit history.');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->hasOne(User::class, 'persona_id');
    }

    public function asesor()
    {
        return $this->hasOne(Asesor::class);
    }

    /**
     * Determines whether the user may reach the Filament dashboard panel.
     */
    public function canAccessPanel(\Filament\Panel $panel): bool
    {
        return $this->hasActiveAccess();
    }

    public function hasActiveAccess(): bool
    {
        if (! $this->active) {
            return false;
        }

        if ($this->hasAnyRole(['super_admin', 'Jefe de operaciones', 'Jefe de creditos'])) {
            return true;
        }

        return $this->hasRole('Asesor') && $this->asesor?->estado === EstadoRegistro::Activo;
    }
}
