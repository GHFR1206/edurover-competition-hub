<?php

use App\Filament\Resources\SchoolResource\Pages\ManageSchoolRecords;
use App\Models\School;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('lets a super admin create, edit and remove a school in the management panel', function () {
    $this->actingAs(User::factory()->create()->assignRole('super_admin'));
    Livewire::test(ManageSchoolRecords::class)
        ->callAction('create', ['name' => 'Sekolah Latihan', 'level' => 'sma'])
        ->assertHasNoActionErrors();
    $school = School::whereName('Sekolah Latihan')->firstOrFail();
    Livewire::test(ManageSchoolRecords::class)
        ->callTableAction('edit', $school, ['name' => 'Sekolah Baru'])
        ->assertHasNoTableActionErrors();
    expect($school->fresh()->name)->toBe('Sekolah Baru');
    Livewire::test(ManageSchoolRecords::class)->callTableAction('delete', $school);
    $this->assertSoftDeleted($school);
});

it('allows competition administration and denies judging data in the panel', function () {
    $this->actingAs(User::factory()->create()->assignRole('event_admin'));
    foreach (['events','categories','challenges','teams','participants'] as $resource) {
        $this->get("/admin/{$resource}")->assertOk();
    }
    foreach (['scores','score-lines','achievement-votes','category-publications','users','audit-logs','runs'] as $resource) {
        $this->get("/admin/{$resource}")->assertForbidden();
    }
    $this->get('/event-admin/jadwal')->assertOk();
});

it('allocates the next attempt in the super admin create run modal', function () {
    $this->actingAs(User::factory()->create()->assignRole('super_admin'));
    $run = App\Models\Run::factory()->create(['attempt_no' => 2]);
    $run->delete();
    $data = $run->only(['event_id', 'category_id', 'arena_id', 'team_id']);
    Livewire::test(App\Filament\Resources\RunResource\Pages\ManageRunRecords::class)
        ->callAction('create', $data + ['status' => 'scheduled'])
        ->assertHasNoActionErrors();
    $this->assertDatabaseHas('runs', $data + ['attempt_no' => 3]);
});
