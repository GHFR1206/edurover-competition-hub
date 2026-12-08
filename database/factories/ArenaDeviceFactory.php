<?php

namespace Database\Factories;

use App\Models\Arena;
use App\Models\ArenaDevice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ArenaDevice>
 */
class ArenaDeviceFactory extends Factory
{
    public function definition(): array
    {
        $password = Str::password(24, symbols: false);

        return [
            'arena_id' => Arena::factory(),
            'name' => 'Perangkat '.fake()->word(),
            'username' => 'arena-'.Str::lower(Str::random(8)),
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'password_prefix' => Str::substr($password, 0, 6).'…',
        ];
    }

    /** A revoked credential. */
    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}
