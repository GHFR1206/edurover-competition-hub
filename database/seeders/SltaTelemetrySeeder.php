<?php

namespace Database\Seeders;

use App\Enums\Level;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\ScoreObject;
use App\Models\TelemetryAttribute;
use Illuminate\Database\Seeder;

/**
 * Demo wiring: robot events -> SLA (SMK/SLTA) score objects.
 *
 * Without this seeder the `telemetry_attributes` catalog is empty and every
 * event sent by the test sketch is stored as `unmapped`, so judges see no
 * points. The mapping lives in the database (attribute row + score object
 * trigger), never in code: a real event edits both from the panel instead.
 *
 * Only the example `SMA-*` objects created by `DemoSeeder` are touched. Each
 * pair is claimed by exactly one object, because two objects sharing one
 * attribute would make the server refuse to guess (an event that is stored
 * as `unmapped`).
 *
 * Run after `DemoSeeder`:
 *   php artisan db:seed --class=SltaTelemetrySeeder
 */
class SltaTelemetrySeeder extends Seeder
{
    /**
     * One row per (sensor, value) pair the test sketch reports.
     *
     * @return array<int, array{sensor:string, value:string, label:string, description:string, code:string}>
     */
    public static function mapping(): array
    {
        return [
            ['sensor' => 'route', 'value' => 'checkpoint', 'code' => 'SMA-ROUTE',
                'label' => 'Checkpoint rute tercapai', 'description' => 'Robot melewati satu checkpoint rute.'],
            ['sensor' => 'pid', 'value' => 'stable', 'code' => 'SMA-PID',
                'label' => 'PID stabil', 'description' => 'Galat PID jalur berada di ambang stabil.'],
            ['sensor' => 'encoder', 'value' => 'ok', 'code' => 'SMA-ENCODER',
                'label' => 'Encoder tepat', 'description' => 'Jarak tempuh encoder cocok dengan target.'],
            ['sensor' => 'hazard', 'value' => 'detected', 'code' => 'SMA-HAZARD',
                'label' => 'Hazard terdeteksi', 'description' => 'Robot mendeteksi hazard tanpa menyentuhnya.'],
            ['sensor' => 'hazard', 'value' => 'touched', 'code' => 'SMA-PENALTY-HAZARD',
                'label' => 'Hazard tersentuh', 'description' => 'Robot menyentuh hazard (penalti).'],
            ['sensor' => 'target', 'value' => 'identified', 'code' => 'SMA-TARGET',
                'label' => 'Target teridentifikasi', 'description' => 'Robot mengenali objek target.'],
            ['sensor' => 'supply', 'value' => 'dropped', 'code' => 'SMA-SUPPLY',
                'label' => 'Supply dikirim', 'description' => 'Paket supply diletakkan di titik tujuan.'],
            ['sensor' => 'base', 'value' => 'reached', 'code' => 'SMA-RETURN',
                'label' => 'Kembali ke base', 'description' => 'Robot kembali ke zona start.'],
        ];
    }

    public function run(): void
    {
        $category = Category::where('level', Level::Sma)->first();

        if (! $category) {
            $this->command?->warn('Kategori SLTA tidak ada. Jalankan DemoSeeder dulu.');

            return;
        }

        $challengeIds = Challenge::where('category_id', $category->id)->pluck('id');

        if ($challengeIds->isEmpty()) {
            $this->command?->warn('Tantangan SLTA belum ada. Jalankan DemoSeeder dulu.');

            return;
        }

        $rows = [];
        $missing = [];

        foreach (self::mapping() as $position => $item) {
            $attribute = TelemetryAttribute::updateOrCreate(
                ['sensor' => $item['sensor'], 'value' => $item['value']],
                [
                    'label' => $item['label'],
                    'unit' => null,
                    'description' => $item['description'],
                    'is_active' => true,
                    'position' => 100 + $position,
                ],
            );

            $object = ScoreObject::whereIn('challenge_id', $challengeIds)
                ->where('code', $item['code'])
                ->first();

            if (! $object) {
                $missing[] = $item['code'];

                continue;
            }

            $object->update(['telemetry_attribute_id' => $attribute->id]);
            $rows[] = [$item['code'], $attribute->key(), $object->name];
        }

        $this->command?->info('Pemetaan kejadian robot ke objek skor SLTA:');
        $this->command?->table(['Objek skor', 'Atribut (sensor.nilai)', 'Nama'], $rows);

        if ($missing !== []) {
            $this->command?->warn('Objek skor tidak ditemukan: '.implode(', ', $missing));
        }
    }
}
