<?php

namespace App\Models;

use Database\Factories\UserFactory;
use App\Support\PublicStorageUrl;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'company', 'warehouse_id', 'status', 'is_prog', 'avatar_path', 'empno', 'old_user_id', 'city'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public const DEFAULT_CITY = 'درنه';

    protected $attributes = [
        'city' => self::DEFAULT_CITY,
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ((! $user->exists || $user->isDirty('city')) && trim((string) $user->city) === '') {
                $user->city = self::DEFAULT_CITY;
            }
        });
    }

    /**
     * Users live on the central auth database, not the active company connection.
     */
    public function getConnectionName(): ?string
    {
        return (string) config('erp.central_connection', config('database.default'));
    }

    public function can($ability, $arguments = []): bool
    {
        if ((bool) $this->is_prog || $this->hasRole('admin')) {
            return true;
        }

        return parent::can($ability, $arguments);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ((int) $this->status === 0) {
            return false;
        }

        if ($panel->getId() === 'admin') {
            return (bool) $this->is_prog || $this->hasRole('admin');
        }

        return filled($this->company);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        if (! filled($this->avatar_path)) {
            return null;
        }

        return PublicStorageUrl::url($this->avatar_path);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_prog' => 'boolean',
        ];
    }
}
