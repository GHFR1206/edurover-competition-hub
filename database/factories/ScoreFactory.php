<?php

namespace Database\Factories;

use App\Enums\ScoreStatus;
use App\Models\Run;
use App\Models\Score;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Score>
 */
class ScoreFactory extends Factory
{
    public function definition(): array
    {
        return [
            'run_id' => Run::factory(),
            // One score per run, computed by the system (not by a judge).
            'judge_id' => null,
            'version' => 1,
            'status' => ScoreStatus::Draft,
            'source' => 'voting',
            'subtotal' => 0,
            'penalty_total' => 0,
            'total' => 0,
        ];
    }
}
