<?php

use App\Http\Controllers\Chief\AchievementController;
use App\Http\Controllers\Chief\AppealController;
use App\Http\Controllers\Chief\DashboardController;
use App\Http\Controllers\Chief\PublicationController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');

// Achievement queue: settle tied/unmapped events, add manual achievements and
// override a run total. Every action requires a reason.
Route::get('/pencapaian', [AchievementController::class, 'index'])->name('achievements.index');
Route::get('/pencapaian/{event:uuid}', [AchievementController::class, 'show'])->name('achievements.show');
Route::post('/pencapaian/{event:uuid}/putus', [AchievementController::class, 'decide'])->name('achievements.decide');
Route::post('/pencapaian/tambah', [AchievementController::class, 'storeManual'])->name('achievements.manual');
Route::post('/run/override', [AchievementController::class, 'overrideRun'])->name('runs.override');

Route::get('/publikasi', [PublicationController::class, 'index'])->name('publication.index');
Route::post('/publikasi/{category:uuid}', [PublicationController::class, 'publish'])->name('publication.publish');
Route::post('/publikasi/{category:uuid}/sertifikat', [PublicationController::class, 'issueCertificates'])->name('publication.certificates');
Route::get('/banding', [AppealController::class, 'index'])->name('appeals.index');
Route::patch('/banding/{appeal:uuid}', [AppealController::class, 'resolve'])->name('appeals.resolve');
