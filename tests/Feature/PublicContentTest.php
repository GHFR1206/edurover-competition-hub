<?php

use App\Enums\CategoryStatus;
use App\Models\Category;
use App\Models\Event;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Support\CompetitionGuide;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoSeeder::class);

    $this->user = fn (string $role) => User::where('email', "{$role}@nanorobotic.test")->firstOrFail();
});

/** Open the demo event and return its category for a level. */
function openLevel(string $level): Category
{
    $event = Event::firstOrFail();
    $event->update(['status' => 'running']);

    $category = Category::where('event_id', $event->id)->where('level', $level)->firstOrFail();
    $category->update(['status' => CategoryStatus::Registration]);

    return $category;
}

/* -------------------------------------------------- Public content pages */

it('renders the guidebook and faq pages', function () {
    $this->get('/panduan')
        ->assertOk()
        ->assertSee('Guidebook kompetisi')
        ->assertSee('Dari pendaftaran sampai podium')
        ->assertSee('Satu sekolah hanya boleh mendaftarkan satu tim per jenjang');

    $this->get('/faq')
        ->assertOk()
        ->assertSee('Berapa banyak tim yang boleh didaftarkan satu sekolah?')
        ->assertSee('Satu sekolah boleh mendaftarkan maksimal satu tim di setiap jenjang');
});

it('describes the competition and its organiser on the landing page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('TENTANG EDUROVER')
        ->assertSee(CompetitionGuide::ORGANIZER)
        ->assertSee('Color Delivery Adventure')
        ->assertSee('Smart Warehouse')
        ->assertSee('Disaster Response');
});

it('shows visual documentation on the landing page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('DOKUMENTASI VISUAL')
        ->assertSee('doc-arena.svg', false)
        ->assertSee('doc-line-follower.svg', false)
        ->assertSee('doc-cube-mission.svg', false)
        ->assertSee('Misi pemindahan cube');
});

it('shows the estimated duration and run-down on the event page', function () {
    $this->get('/event')
        ->assertOk()
        ->assertSee('Estimasi durasi')
        ->assertSee('DURASI &amp; PELAKSANAAN', false)
        ->assertSee('PANDUAN PELAKSANAAN')
        ->assertSee('Alur singkat hari lomba');
});

it('shows organiser contact details in the footer', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Kontak penyelenggara')
        ->assertSee(config('nanorobotic.organizer.email'))
        ->assertSee(config('nanorobotic.organizer.name'));
});

it('hides provisional standings until the chief publishes the category', function () {
    $this->get('/leaderboard')
        ->assertOk()
        ->assertSee('Penilaian terakhir diperbarui')
        // No published category yet, so the empty state shows and the
        // timestamp stays blank.
        ->assertSee('belum ada penilaian')
        ->assertSee('akan tampil setelah Chief Judge');

    // A computed score alone is not enough: it must not leak to the public.
    $score = Score::firstOrFail();
    $score->update(['total' => 120, 'subtotal' => 120]);

    $this->get('/leaderboard')
        ->assertOk()
        ->assertDontSee('<time datetime=', false);

    // Publish the category, then the official timestamp appears.
    $category = $score->run->category;
    $category->update(['status' => CategoryStatus::Published]);
    $category->publication()->create([
        'uuid' => (string) Str::uuid(),
        'published_at' => now()->subMinutes(5),
        'published_by' => User::where('email', 'chief@nanorobotic.test')->firstOrFail()->id,
    ]);

    $this->get('/leaderboard')
        ->assertOk()
        ->assertSee('<time datetime=', false)
        ->assertSee('WIB');
});

/* ------------------------------------------------- Registration format help */

it('shows a password toggle on both password fields', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('data-password-toggle="register-password"', false)
        ->assertSee('data-password-toggle="register-password-confirmation"', false);
});

it('shows email and password format warnings on the registration form', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('Gunakan format email yang valid')
        ->assertSee('Ketentuan kata sandi')
        ->assertSee('Wajib minimal 8 karakter');
});

it('rejects a password shorter than eight characters', function () {
    $this->post('/register', [
        'name' => 'Rani',
        'school' => 'SMP Baru',
        'email' => 'rani@baru.test',
        'password' => 'pendek',
        'password_confirmation' => 'pendek',
    ])->assertSessionHasErrors('password');
});

/* --------------------------------------------------- One team per category */

it('lets a school enter one team per level', function () {
    $coach = ($this->user)('coach');
    $schoolId = $coach->coachProfile->school_id;

    // Remove the seeded teams so the school starts empty.
    Team::where('school_id', $schoolId)->get()->each(function (Team $team) {
        $team->registrations()->delete();
        $team->participants()->delete();
        $team->delete();
    });

    $sd = openLevel('sd');
    $smp = openLevel('smp');

    $payload = fn (Category $category, string $name, string $nisn) => [
        'category_id' => $category->id,
        'name' => $name,
        'members' => [['name' => 'Ani', 'nisn' => $nisn, 'role' => 'leader']],
    ];

    $this->actingAs($coach)->post('/coach/tim', $payload($sd, 'Tim SD', '0011111111'))->assertRedirect();
    $this->actingAs($coach)->post('/coach/tim', $payload($smp, 'Tim SMP', '0022222222'))->assertRedirect();

    expect(Team::where('school_id', $schoolId)->count())->toBe(2);
});

it('rejects a second team from the same school in the same category', function () {
    $coach = ($this->user)('coach');
    $category = openLevel('sd');

    // The seeded school already has an SD team; a second one must be refused.
    expect(Team::where('school_id', $coach->coachProfile->school_id)
        ->where('category_id', $category->id)->exists())->toBeTrue();

    $this->actingAs($coach)->post('/coach/tim', [
        'category_id' => $category->id,
        'name' => 'Tim SD Kedua',
        'members' => [['name' => 'Budi', 'nisn' => '0033333333', 'role' => 'leader']],
    ])->assertSessionHasErrors('category_id');

    expect(Team::where('name', 'Tim SD Kedua')->exists())->toBeFalse();
});

it('hides a category that the school already entered from the registration form', function () {
    $coach = ($this->user)('coach');
    $category = openLevel('sd');

    $this->actingAs($coach)
        ->get('/coach/tim/baru')
        ->assertOk()
        // The SD category is taken by the seeded team, so it must not be offered.
        ->assertDontSee('value="'.$category->id.'"', false);
});

/* ------------------------------------------------------------ Profile edit */

it('lets a user change their name and email', function () {
    $user = ($this->user)('publik');

    $this->actingAs($user)->patch('/profile', [
        'name' => 'Nama Baru',
        'email' => 'nama.baru@nanorobotic.test',
    ])->assertRedirect('/profile');

    expect($user->fresh()->name)->toBe('Nama Baru')
        ->and($user->fresh()->email)->toBe('nama.baru@nanorobotic.test');
});

it('lets a user upload a profile photo', function () {
    Storage::fake('public');

    $user = ($this->user)('publik');

    $this->actingAs($user)->patch('/profile', [
        'name' => $user->name,
        'email' => $user->email,
        'avatar' => UploadedFile::fake()->image('foto.jpg', 200, 200),
    ])->assertRedirect('/profile');

    $user->refresh();

    expect($user->avatar_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->avatar_path);
});

it('rejects a non-image avatar upload', function () {
    Storage::fake('public');

    $user = ($this->user)('publik');

    $this->actingAs($user)->patch('/profile', [
        'name' => $user->name,
        'email' => $user->email,
        'avatar' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
    ])->assertSessionHasErrors('avatar');

    expect($user->fresh()->avatar_path)->toBeNull();
});

it('lets a user remove their profile photo', function () {
    Storage::fake('public');

    $user = ($this->user)('publik');
    $user->forceFill(['avatar_path' => 'avatars/lama.jpg'])->save();
    Storage::disk('public')->put('avatars/lama.jpg', 'x');

    $this->actingAs($user)->delete('/profile/avatar')->assertRedirect('/profile');

    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing('avatars/lama.jpg');
});

it('renders the profile page with the photo section', function () {
    $this->actingAs(($this->user)('publik'))
        ->get('/profile')
        ->assertOk()
        ->assertSee('Foto profil')
        ->assertSee('Unggah foto')
        ->assertSee('Informasi profil');
});
