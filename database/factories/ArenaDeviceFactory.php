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
        $key = ArenaDevice::generateKey();

        return [
            'arena_id' => Arena::factory(),
            'name' => 'Perangkat '.fake()->word(),
            'username' => 'arena-'.Str::lower(Str::random(8)),
            'api_key_hash' => ArenaDevice::hashKey($key),
            'api_key_prefix' => ArenaDevice::prefixFor($key),
        ];
    }

    /** A revoked credential. */
    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}
