<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * One demo API key per team, so the device API can be exercised right after
 * `migrate:fresh --seed`.
 *
 * Keys are derived from the team UUID instead of random bytes, so re-running
 * this seeder on the same database keeps the keys a tester already flashed into
 * a robot. They are obviously demo-only: the `nrb_demo_` prefix is not a format
 * the UI ever issues, and production keys are 48 random characters.
 *
 * The plain key is printed at the end of the seed so it can be flashed into a
 * robot or pasted into curl.
 */
class DemoDeviceSeeder extends Seeder
{
    public function run(): void
    {
        $teams = Team::with('category')->orderBy('category_id')->orderBy('name')->get();

        if ($teams->isEmpty()) {
            return;
        }

        $rows = [];

        foreach ($teams as $team) {
            $key = $this->demoKey($team);

            // A reseed may run over an existing database; replace the previous
            // demo credential instead of failing the unique index.
            $team->devices()->delete();

            $device = Device::create([
                'team_id' => $team->id,
                'name' => "Robot {$team->name}",
                'username' => $this->uniqueUsername($team),
                'api_key_hash' => Device::hashKey($key),
                'api_key_prefix' => Device::prefixFor($key),
            ]);

            $rows[] = [$team->name, $device->username, $key];
        }

        $this->command?->newLine();
        $this->command?->info('Kunci API demo per tim (hanya untuk pengujian):');
        $this->command?->table(['Tim', 'Nama perangkat', 'Kunci API'], $rows);
        $this->command?->warn('Jangan pakai kunci demo di event sungguhan. Terbitkan ulang dari halaman Perangkat Tim.');
    }

    /**
     * Deterministic 48-character key: readable team slug plus a stable hash so
     * every team gets a distinct, reproducible value.
     */
    private function demoKey(Team $team): string
    {
        $slug = Str::limit(Str::slug((string) ($team->short_name ?: $team->name), '_'), 20, '');
        $suffix = substr(hash('sha256', 'demo-device:'.$team->uuid), 0, 48 - strlen($slug) - 10);

        return 'nrb_demo_'.$slug.'_'.$suffix;
    }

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
