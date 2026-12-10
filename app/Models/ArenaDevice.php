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
 * Devices authenticate to `/api/v1/arena/*` with a bearer API key. Only the
 * SHA-256 hash of the key is stored, so the plain key is shown exactly once
 * when it is issued. Revoking sets `revoked_at`, which the middleware checks
 * on every request.
 *
 * SHA-256 (not bcrypt) is deliberate: a timing device sends several requests
 * per run and bcrypt would add hundreds of milliseconds to each one, while a
 * 48-character random key already has enough entropy to resist brute force.
 */
class ArenaDevice extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid', 'arena_id', 'name', 'username', 'api_key_hash', 'api_key_prefix',
        'last_seen_at', 'last_auth_at', 'revoked_at', 'created_by',
    ];

    protected $hidden = ['api_key_hash', 'password_hash'];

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

    /** A new plain API key. Only its hash is stored by the caller. */
    public static function generateKey(): string
    {
        return 'nrb_'.Str::random(48);
    }

    public static function hashKey(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** First characters of a key, shown in the UI so a key can be recognised. */
    public static function prefixFor(string $plain): string
    {
        return Str::substr($plain, 0, 8).'…';
    }

    public function verifyApiKey(string $plain): bool
    {
        if (! is_string($this->api_key_hash) || $this->api_key_hash === '') {
            return false;
        }

        return hash_equals($this->api_key_hash, self::hashKey($plain));
    }

    /**
     * Resolve a device from a bearer token.
     *
     * Lookup is by hash, so the index does the work and no timing-safe
     * comparison over every row is needed.
     */
    public static function findByApiKey(string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        return self::with('arena')
            ->where('api_key_hash', self::hashKey($plain))
            ->first();
    }
}
