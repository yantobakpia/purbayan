<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'is_admin', 'password'];
    protected $hidden   = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_admin'          => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'admin') {
            return $this->canAccessAdminPanel();
        }
        return true; // semua user bisa akses panel user
    }

    /**
     * Panel admin terbuka untuk admin bawaan dan pengguna yang punya role
     * dengan minimal satu permission.
     */
    public function canAccessAdminPanel(): bool
    {
        return $this->isSuperAdmin() || $this->getAllPermissions()->isNotEmpty();
    }

    /**
     * Admin bawaan (is_admin / akun admin@ruangan.com) selalu punya akses penuh.
     */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_admin || $this->email === 'admin@ruangan.com';
    }

    /**
     * Penerima notifikasi admin: admin bawaan plus pengguna yang mendapat
     * permission terkait (langsung maupun lewat role).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, static>
     */
    public static function adminsWithPermission(string $permission)
    {
        return static::query()
            ->where(function ($query) use ($permission) {
                $query->where('is_admin', true)
                    ->orWhere('email', 'admin@ruangan.com')
                    ->orWhereHas('roles.permissions', fn ($sub) => $sub->where('name', $permission))
                    ->orWhereHas('permissions', fn ($sub) => $sub->where('name', $permission));
            })
            ->get();
    }

    /**
     * Label tab dashboard di navbar publik, mengikuti role pengguna.
     * Null berarti pengguna tidak berhak melihat tab dashboard.
     */
    public function adminDashboardLabel(): ?string
    {
        if ($this->isSuperAdmin()) {
            return 'Dashboard Admin';
        }

        if (! $this->can('dashboard.view')) {
            return null;
        }

        $role = $this->roles
            ->first(fn ($role) => $role->permissions->contains('name', 'dashboard.view'))
            ?? $this->roles->first();

        if (! $role) {
            return 'Dashboard';
        }

        return 'Dashboard ' . ucwords($role->name);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    public function passwordHistories()
    {
        return $this->hasMany(PasswordHistory::class);
    }
}
