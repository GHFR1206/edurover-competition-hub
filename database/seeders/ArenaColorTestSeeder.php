<?php

namespace Database\Seeders;

use App\Enums\Level;
use App\Enums\RunStatus;
use App\Enums\ScoreObjectType;
use App\Models\Arena;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\TelemetryAttribute;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Arena colour test wiring: one robot event per colour pad.
 *
 * Hitam (start) and hijau (finish) are deliberately NOT mapped: they are
 * timing signals handled by `POST /start` and `POST /finish`, so a robot must
 * never send them to `/events`. Sending them there would create an `unmapped`
 * achievement that a judge has to settle by hand.
 *
 * The five mapped colours each trigger exactly one score object of the SMA
 * challenge, because two objects sharing one attribute makes the server refuse
 * to guess (the event is stored `unmapped`).
 *
 *   kuning  checkpoint  +10  maks 2 instance (seq 1..2)
 *   biru    achievement  +5  tanpa batas (EDUROVER_V28_23: +5 poin)
 *   merah   penalty      -5  tanpa batas (EDUROVER_V28_23: -5 poin, disimpan positif)
 *   ungu    object      +10  maks 1 instance (seq 1, gripper grip)
 *   pink    object      +10  maks 1 instance (seq 1, gripper ungrip)
 *
 * `max_quantity` only bites when the robot sends `seq`; without it the ingest
 * layer skips the limit. Firmware must send `seq=1,2` for checkpoints and
 * `seq=1` for the gripper pads.
 *
 * Idempotent: safe to run repeatedly. Run after `DemoSeeder`:
 *   php artisan db:seed --class=ArenaColorTestSeeder
 */
class ArenaColorTestSeeder extends Seeder
{
    /**
     * Colour pads that are not a score object.
     *
     * @return array<int, array{sensor:string, value:string, label:string, description:string}>
     */
    public static function timingColours(): array
    {
        return [
            ['sensor' => 'color', 'value' => 'black', 'label' => 'Hitam (start)',
                'description' => 'Penanda start misi. Dikirim lewat POST /start, bukan /events.'],
            ['sensor' => 'color', 'value' => 'green', 'label' => 'Hijau (finish)',
                'description' => 'Penanda finish misi. Dikirim lewat POST /finish, bukan /events.'],
        ];
    }

    /**
     * Colour pad -> score object mapping for the SMA challenge.
     *
     * @return array<int, array{sensor:string, value:string, label:string, description:string, code:string, name:string, type:string, points:int, max:?int, bonus:bool}>
     */
    public static function mapping(): array
    {
        return [
            ['sensor' => 'color', 'value' => 'yellow', 'code' => 'UJI-CHECKPOINT',
                'label' => 'Kuning (checkpoint)', 'description' => 'Robot melewati checkpoint kuning.',
                'name' => 'Checkpoint kuning', 'type' => 'checkpoint', 'points' => 10, 'max' => 2, 'bonus' => false],
            ['sensor' => 'color', 'value' => 'blue', 'code' => 'UJI-BONUS',
                'label' => 'Biru (bonus +5)', 'description' => 'Robot melewati penanda biru (+5 poin).',
                'name' => 'Bonus biru (+5)', 'type' => 'achievement', 'points' => 5, 'max' => null, 'bonus' => true],
            ['sensor' => 'color', 'value' => 'red', 'code' => 'UJI-PENALTI',
                'label' => 'Merah (penalti -5)', 'description' => 'Robot melewati penanda merah (-5 poin).',
                'name' => 'Penalti merah (-5)', 'type' => 'penalty', 'points' => 5, 'max' => null, 'bonus' => false],
            ['sensor' => 'color', 'value' => 'purple', 'code' => 'UJI-JEPIT',
                'label' => 'Ungu (gripper jepit)', 'description' => 'Robot menjepit objek di pad ungu.',
                'name' => 'Gripper jepit', 'type' => 'object', 'points' => 10, 'max' => 1, 'bonus' => false],
            ['sensor' => 'color', 'value' => 'pink', 'code' => 'UJI-LEPAS',
                'label' => 'Pink (gripper lepas)', 'description' => 'Robot melepas objek di pad pink.',
                'name' => 'Gripper lepas', 'type' => 'object', 'points' => 10, 'max' => 1, 'bonus' => false],
        ];
    }

    public function run(): void
    {
        $category = Category::where('level', Level::Sma)->first();

        if (! $category) {
            $this->command?->warn('Kategori SLTA tidak ada. Jalankan DemoSeeder dulu.');

            return;
        }

        // The ingest service only reads the first challenge of the run's
        // category, so the objects must live on that exact challenge.
        $challenge = Challenge::where('category_id', $category->id)->orderBy('position')->orderBy('id')->first();

        if (! $challenge) {
            $this->command?->warn('Tantangan SLTA belum ada. Jalankan DemoSeeder dulu.');

            return;
        }

        $challenge->update([
            'name' => 'Uji Arena Warna SLTA (EDUROVER V28)',
            'description' => 'Skenario pengujian SLTA sesuai firmware EDUROVER_V28_23: hitam = start, kuning = checkpoint (2x), biru = bonus (+5), merah = penalti (-5), ungu = gripper grip, pink = gripper ungrip, hijau = finish.',
        ]);

        $mappedCodes = array_column(self::mapping(), 'code');
        ScoreObject::where('challenge_id', $challenge->id)
            ->whereNotIn('code', $mappedCodes)
            ->delete();

        $position = 200;

        foreach (self::timingColours() as $item) {
            TelemetryAttribute::updateOrCreate(
                ['sensor' => $item['sensor'], 'value' => $item['value']],
                [
                    'label' => $item['label'],
                    'unit' => null,
                    'description' => $item['description'],
                    'is_active' => true,
                    'position' => $position++,
                ],
            );
        }

        $rows = [];

        foreach (self::mapping() as $item) {
            $attribute = TelemetryAttribute::updateOrCreate(
                ['sensor' => $item['sensor'], 'value' => $item['value']],
                [
                    'label' => $item['label'],
                    'unit' => null,
                    'description' => $item['description'],
                    'is_active' => true,
                    'position' => $position++,
                ],
            );

            $object = ScoreObject::updateOrCreate(
                ['challenge_id' => $challenge->id, 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'type' => ScoreObjectType::from($item['type']),
                    'telemetry_attribute_id' => $attribute->id,
                    'points_per_unit' => $item['points'],
                    'max_quantity' => $item['max'],
                    'requires_evidence' => true,
                    'is_bonus' => $item['bonus'],
                    'position' => $position++,
                ],
            );

            $rows[] = [
                $item['value'],
                $attribute->key(),
                $object->code,
                $item['points'],
                $item['max'] ?? '-',
            ];
        }

        // Pastikan tim SLTA memiliki run berstatus `ready` agar robot bisa langsung
        // memanggil GET /current-run -> POST /start tanpa perlu ubah status manual.
        $existingRunArenaId = Run::where('category_id', $category->id)->value('arena_id');
        $arena = $existingRunArenaId
            ? Arena::find($existingRunArenaId)
            : Arena::where('event_id', $category->event_id)->orderByDesc('id')->first();

        $readyRows = [];

        if ($arena) {
            $teams = Team::where('category_id', $category->id)->orderBy('id')->get();

            foreach ($teams as $team) {
                $readyRun = Run::where('team_id', $team->id)
                    ->where('status', RunStatus::Ready)
                    ->first();

                if (! $readyRun) {
                    $scheduled = Run::where('team_id', $team->id)
                        ->where('status', RunStatus::Scheduled)
                        ->orderBy('attempt_no')
                        ->first();

                    if ($scheduled) {
                        $scheduled->update([
                            'arena_id' => $arena->id,
                            'status' => RunStatus::Ready,
                            'scheduled_at' => now(),
                        ]);
                        $readyRun = $scheduled;
                    } else {
                        $nextAttempt = ((int) Run::where('team_id', $team->id)->max('attempt_no')) + 1;
                        $readyRun = Run::create([
                            'uuid' => (string) Str::uuid(),
                            'event_id' => $category->event_id,
                            'category_id' => $category->id,
                            'arena_id' => $arena->id,
                            'team_id' => $team->id,
                            'attempt_no' => $nextAttempt,
                            'status' => RunStatus::Ready,
                            'scheduled_at' => now(),
                        ]);
                    }
                }

                $readyRows[] = [$team->name, $arena->name, $readyRun->attempt_no, $readyRun->status->value, $readyRun->uuid];
            }
        }

        $this->command?->info("Pemetaan warna uji pada tantangan \"{$challenge->name}\":");
        $this->command?->table(['Warna', 'Atribut', 'Objek skor', 'Poin', 'Maks'], $rows);
        if ($readyRows !== []) {
            $this->command?->info('Run SLTA siap uji (status = ready, accepts_start = true):');
            $this->command?->table(['Tim', 'Arena', 'Percobaan', 'Status', 'Run UUID'], $readyRows);
        }
        $this->command?->line('Hitam (start) dan hijau (finish) tidak dipetakan: pakai POST /start dan /finish.');
    }
}
