<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Credential of one arena timing device (ESP32).
 *
 * The broker verifies `username`/`password` against this row via
 * `/api/mqtt/auth`. Only a hash is stored; the plain key is shown once when
 * it is issued. Revoking sets `revoked_at`, which the broker sees on the next
 * authentication.
 */
class ArenaDevice extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid', 'arena_id', 'name', 'username', 'password_hash',
        'password_prefix', 'last_seen_at', 'last_auth_at', 'revoked_at', 'created_by',
    ];

    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'last_auth_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Arena, ArenaDevice> */
    public function arena(): BelongsTo
    {
        return $this->belongsTo(Arena::class);
    }

    /** @return BelongsTo<User, ArenaDevice> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /** The username advertised to the operator, e.g. `arena-a1`. */
    public static function usernameFor(Arena $arena): string
    {
        $slug = Str::slug((string) ($arena->code ?: $arena->name));

        // Arena codes often already start with "arena" (ARENA-1); avoid
        // producing "arena-arena-1".
        $slug = preg_replace('/^arena-/', '', $slug) ?: '';

        return 'arena-'.($slug !== '' ? $slug : 'x'.$arena->id);
    }

    public function verifyPassword(string $plain): bool
    {
        return password_verify($plain, $this->password_hash);
    }
}
