<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    public function definition(): array
    {
        $key = Device::generateKey();

        return [
            'team_id' => Team::factory(),
            'name' => 'Robot '.fake()->word(),
            'username' => 'tim-'.Str::lower(Str::random(8)),
            'api_key_hash' => Device::hashKey($key),
            'api_key_prefix' => Device::prefixFor($key),
        ];
    }

    /** A revoked credential. */
    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}
