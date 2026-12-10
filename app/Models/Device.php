<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Credential of one team's robot (ESP32).
 *
 * Devices authenticate to `/api/v1/device/*` with a bearer API key. Only the
 * SHA-256 hash of the key is stored, so the plain key is shown exactly once
 * when it is issued. Revoking sets `revoked_at`, which the middleware checks
 * on every request.
 *
 * The key belongs to a team, not an arena: a robot carries the key through the
 * whole event and the arena only becomes known after the heat draw. It also
 * keeps attribution honest -- a team's robot can only ever report its own
 * runs, never another team's.
 *
 * SHA-256 (not bcrypt) is deliberate: a robot sends several requests per run
 * and bcrypt would add hundreds of milliseconds to each one, while a
 * 48-character random key already has enough entropy to resist brute force.
 */
class Device extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid', 'team_id', 'name', 'username', 'api_key_hash', 'api_key_prefix',
        'last_seen_at', 'last_auth_at', 'revoked_at', 'created_by',
    ];

    protected $hidden = ['api_key_hash'];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'last_auth_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Team, Device> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<User, Device> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /** The username shown in the UI and audit trail, e.g. `tim-alpha-sd-1`. */
    public static function usernameFor(Team $team): string
    {
        $base = 'tim-'.Str::slug((string) ($team->short_name ?: $team->name));
        $base = $base !== 'tim-' ? $base : 'tim-'.$team->id;

        return Str::limit($base, 60, '');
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

        return self::with('team')
            ->where('api_key_hash', self::hashKey($plain))
            ->first();
    }
}
