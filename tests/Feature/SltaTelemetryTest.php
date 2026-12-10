<?php

use App\Enums\AchievementStatus;
use App\Enums\Level;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Category;
use App\Models\Device;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\TelemetryAttribute;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SltaTelemetrySeeder;
use Database\Seeders\TelemetryAttributeSeeder;

/**
 * The SLTA bench-test sketch reports pairs like `route/checkpoint` and
 * `hazard/touched`. Without a mapping in the database every event would be
 * stored as `unmapped` and a judge would have to pick the target by hand, so
 * the demo dataset wires each pair to exactly one SMA score object.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(TelemetryAttributeSeeder::class);
    $this->seed(DemoSeeder::class);
});

it('maps every pair the SLTA sketch reports to one SMA score object', function () {
    $this->seed(SltaTelemetrySeeder::class);

    foreach (SltaTelemetrySeeder::mapping() as $item) {
        $attribute = TelemetryAttribute::where('sensor', $item['sensor'])
            ->where('value', $item['value'])
            ->first();

        expect($attribute)->not->toBeNull()
            ->and($attribute->is_active)->toBeTrue();

        $objects = ScoreObject::where('telemetry_attribute_id', $attribute->id)->get();

        expect($objects)->toHaveCount(1)
            ->and($objects->first()->code)->toBe($item['code']);
    }
});

it('turns a sketch event into a pending SLTA achievement', function () {
    $this->seed(SltaTelemetrySeeder::class);

    $category = Category::where('level', Level::Sma)->firstOrFail();
    $team = Team::where('category_id', $category->id)->firstOrFail();

    // DemoSeeder already gave the first teams a run; reuse it so the unique
    // (category, team, attempt) constraint is not violated.
    $run = Run::where('team_id', $team->id)->firstOrFail();
    $run->update([
        'status' => RunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);

    $key = Device::generateKey();
    Device::create([
        'team_id' => $team->id,
        'name' => 'Robot uji SLTA',
        'username' => 'robot-uji-slta',
        'api_key_hash' => Device::hashKey($key),
        'api_key_prefix' => Device::prefixFor($key),
    ]);

    $this->withHeader('Authorization', 'Bearer '.$key)
        ->postJson('/api/v1/device/events', [
            'run' => $run->uuid,
            'sensor' => 'hazard',
            'value' => 'detected',
            'device_seq' => 1,
            'seq' => 1,
            'device' => 'slta-bench',
            'at_ms' => 1500,
        ])
        ->assertOk()
        ->assertJson(['outcome' => 'accepted', 'status' => 'pending']);

    $event = AchievementEvent::firstOrFail();

    expect($event->status)->toBe(AchievementStatus::Pending)
        ->and($event->scoreObject?->code)->toBe('SMA-HAZARD')
        ->and($event->occurred_ms)->toBe(1500);
});

it('maps a touched hazard to the penalty object, not the avoidance object', function () {
    $this->seed(SltaTelemetrySeeder::class);

    $touched = TelemetryAttribute::where('sensor', 'hazard')->where('value', 'touched')->firstOrFail();
    $detected = TelemetryAttribute::where('sensor', 'hazard')->where('value', 'detected')->firstOrFail();

    expect(ScoreObject::where('telemetry_attribute_id', $touched->id)->value('code'))
        ->toBe('SMA-PENALTY-HAZARD')
        ->and(ScoreObject::where('telemetry_attribute_id', $detected->id)->value('code'))
        ->toBe('SMA-HAZARD');
});

it('is safe to run twice', function () {
    $this->seed(SltaTelemetrySeeder::class);
    $this->seed(SltaTelemetrySeeder::class);

    $codes = SltaTelemetrySeeder::mapping();

    foreach ($codes as $item) {
        expect(TelemetryAttribute::where('sensor', $item['sensor'])
            ->where('value', $item['value'])
            ->count())->toBe(1);
    }
});
