<?php

namespace App\Services\Device;

use App\Models\Device;
use App\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * Issue and revoke the API key of one team's robot.
 *
 * Both the Event Admin panel and the coach's own team page go through this
 * service, so the two screens can never drift: one active key per team,
 * rotating invalidates the previous one, and only the SHA-256 hash is stored.
 *
 * The plain key is returned once and never persisted in clear text. There is
 * no "show existing key" action anywhere: the only way to see a key again is
 * to rotate it, which kills the old one.
 *
 * A key must not be rotated while the team is on the track. The robot would be
 * refused `401` mid-mission and the readings of that run would be lost, so both
 * issue() and revoke() refuse a team with a live run. The check lives here, not
 * in the controllers, so no screen can skip it.
 */
class TeamDeviceKeyService
{
    /**
     * Rotate and return the plain key for one team.
     *
     * @return array{team:string, username:string, key:string}
     *
     * @throws ValidationException when the team is on the track
     */
    public function issue(Team $team, ?int $userId): array
    {
        $this->guardAgainstLiveRun($team, 'diputar');

        // One active key per team: rotating invalidates the old one.
        $team->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $key = Device::generateKey();

        $device = Device::create([
            'team_id' => $team->id,
            'name' => "Robot {$team->name}",
            'username' => $this->uniqueUsername($team),
            'api_key_hash' => Device::hashKey($key),
            'api_key_prefix' => Device::prefixFor($key),
            'created_by' => $userId,
        ]);

        $team->writeAudit('updated', null, ['device' => $device->username], 'Kunci API perangkat tim diterbitkan');

        return ['team' => $team->name, 'username' => $device->username, 'key' => $key];
    }

    /**
     * Revoke the key; the next request is refused.
     *
     * @throws ValidationException when the team is on the track
     */
    public function revoke(Team $team, ?int $userId): void
    {
        $this->guardAgainstLiveRun($team, 'dicabut');

        $team->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $team->writeAudit('updated', null, ['device' => null], 'Kunci API perangkat tim dicabut');
    }

    /**
     * True when the team is currently on the track.
     *
     * Rotating or revoking a key while a run is `ready` or `running` would
     * silently cut the robot off in the middle of a mission.
     */
    public function hasLiveRun(Team $team): bool
    {
        return $team->runs()
            ->whereIn('status', ['ready', 'running'])
            ->exists();
    }

    /**
     * Refuse the change while the team is on the track.
     *
     * @throws ValidationException
     */
    private function guardAgainstLiveRun(Team $team, string $action): void
    {
        if (! $this->hasLiveRun($team)) {
            return;
        }

        throw ValidationException::withMessages([
            'device' => "Kunci tidak dapat {$action} saat tim sedang di arena. "
                .'Minta operator menyelesaikan run dulu.',
        ]);
    }

    /**
     * Team short names repeat across categories (Alpha SD 1, Alpha SMP 1), and
     * the username is shown in the audit trail, so it must be unique globally.
     */
    private function uniqueUsername(Team $team): string
    {
        $base = Device::usernameFor($team);
        $username = $base;
        $suffix = 1;

        while (Device::where('username', $username)->exists()) {
            $username = $base.'-'.(++$suffix);
        }

        return $username;
    }
}
