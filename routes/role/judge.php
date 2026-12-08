<?php

use App\Http\Controllers\Judge\AchievementController;
use App\Http\Controllers\Judge\ScoringController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', [ScoringController::class, 'dashboard'])->name('dashboard');
Route::get('/tugas', [ScoringController::class, 'index'])->name('tasks.index');

// Voting queue (the only scoring flow): judge confirms physical events
// reported by the robot, one photo per judge per achievement.
Route::get('/pencapaian', [AchievementController::class, 'index'])->name('achievements.index');
Route::get('/pencapaian/{event:uuid}', [AchievementController::class, 'show'])->name('achievements.show');
Route::post('/pencapaian/{event:uuid}/foto', [AchievementController::class, 'upload'])->name('achievements.upload');
Route::post('/pencapaian/{event:uuid}/suara', [AchievementController::class, 'vote'])->name('achievements.vote');
Route::post('/pencapaian/{event:uuid}/target', [AchievementController::class, 'target'])->name('achievements.target');
