<?php

namespace Database\Seeders;

use App\Models\TelemetryAttribute;
use Illuminate\Database\Seeder;

/**
 * Starter catalog of telemetry attributes.
 *
 * These rows are only a starting point: an administrator can rename, disable
 * or add attributes from the panel without touching code. The encoder row is
 * seeded inactive because the firmware is not wired yet; activating it later
 * needs no migration.
 */
class TelemetryAttributeSeeder extends Seeder
{
    /** @return array<int, array{sensor:string, value:?string, label:string, unit:?string, description:?string, is_active:bool, position:int}> */
    public static function attributes(): array
    {
        return [
            ['sensor' => 'color', 'value' => 'yellow', 'label' => 'Kuning', 'unit' => null, 'description' => 'Checkpoint / objek berwarna kuning.', 'is_active' => true, 'position' => 10],
            ['sensor' => 'color', 'value' => 'blue', 'label' => 'Biru', 'unit' => null, 'description' => 'Checkpoint / objek berwarna biru.', 'is_active' => true, 'position' => 20],
            ['sensor' => 'color', 'value' => 'red', 'label' => 'Merah', 'unit' => null, 'description' => 'Checkpoint / objek berwarna merah.', 'is_active' => true, 'position' => 30],
            ['sensor' => 'color', 'value' => 'purple', 'label' => 'Ungu (gripper)', 'unit' => null, 'description' => 'Objek yang diambil gripper.', 'is_active' => true, 'position' => 40],
            ['sensor' => 'color', 'value' => 'black', 'label' => 'Hitam', 'unit' => null, 'description' => 'Checkpoint / garis hitam.', 'is_active' => true, 'position' => 50],
            ['sensor' => 'color', 'value' => 'green', 'label' => 'Hijau', 'unit' => null, 'description' => 'Checkpoint / objek berwarna hijau.', 'is_active' => true, 'position' => 60],
            ['sensor' => 'line', 'value' => 'black', 'label' => 'Garis Hitam', 'unit' => null, 'description' => 'Sensor garis mendeteksi hitam.', 'is_active' => true, 'position' => 70],
            ['sensor' => 'line', 'value' => 'white', 'label' => 'Latar Putih', 'unit' => null, 'description' => 'Sensor garis mendeteksi putih.', 'is_active' => true, 'position' => 80],
            ['sensor' => 'encoder', 'value' => null, 'label' => 'Encoder', 'unit' => 'tick', 'description' => 'Pulsa encoder roda. Nonaktif sampai firmware siap.', 'is_active' => false, 'position' => 90],
        ];
    }

    public function run(): void
    {
        foreach (self::attributes() as $attribute) {
            TelemetryAttribute::updateOrCreate(
                ['sensor' => $attribute['sensor'], 'value' => $attribute['value']],
                $attribute,
            );
        }
    }
}
