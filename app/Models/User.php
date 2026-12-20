<?php

namespace App\Models;

use App\Enums\Role as RoleEnum;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\MustVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, MustVerifyEmail, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'avatar_path',
        'phone',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only the seven allowed roles may enter the staff panel, and only the
     * staff subset. Judges and coaches use their own Blade/Livewire pages.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->isStaff();
    }

    /** @return HasOne<Coach> */
    public function coachProfile(): HasOne
    {
        return $this->hasOne(Coach::class);
    }

    /** @return HasMany<ArenaAssignment> */
    public function arenaAssignments(): HasMany
    {
        return $this->hasMany(ArenaAssignment::class);
    }

    /** @return HasMany<Score> */
    public function scores(): HasMany
    {
        return $this->hasMany(Score::class, 'judge_id');
    }

    /** Convenience: does the user hold the given platform role? */
    public function isRole(RoleEnum $role): bool
    {
        return $this->hasRole($role->value);
    }

    public function isSuperAdmin(): bool
    {
        return $this->isRole(RoleEnum::SuperAdmin);
    }

    /**
     * Arena ids this user may work on in the given arena role (`judge` or
     * `operator`). A Super Admin is not tied to assignments and sees every arena.
     *
     * @return Collection<int, int>
     */
    public function assignedArenaIds(string $role): Collection
    {
        if ($this->isSuperAdmin()) {
            return Arena::query()->pluck('id');
        }

        return $this->arenaAssignments()
            ->where('role', $role)
            ->where('is_active', true)
            ->pluck('arena_id');
    }

    /** Public URL for the uploaded avatar, or null when none was uploaded. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path
            ? Storage::disk('public')->url($this->avatar_path)
            : null;
    }

    /** First letter of the name, used as the avatar fallback. */
    public function initial(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 1));
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(array_map(fn (RoleEnum $r) => $r->value, RoleEnum::staff()));
    }
}
