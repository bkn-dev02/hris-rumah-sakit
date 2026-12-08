<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\DailyReport\Models\DailyReport;
use Modules\Master\Models\Employee;
use Modules\Master\Models\EmploymentStatus;
use Modules\Master\Models\Shift;
use Modules\Schedule\Models\Schedule;
use Modules\Security\Models\User;

function makeEmployeeWithUser(string $name = 'Pegawai Uji'): array
{
    $user = User::factory()->create();

    $employmentStatus = EmploymentStatus::query()->firstOrCreate(
        ['code' => 'tetap'],
        ['name' => 'Tetap', 'is_active' => true]
    );

    $employee = Employee::query()->create([
        'user_id' => $user->id,
        'slug' => str($name)->slug('-')->append('-', $user->id)->toString(),
        'employee_number' => 'EMP-'.$user->id,
        'name' => $name,
        'gender' => 'male',
        'place_of_birth' => 'Bandung',
        'date_of_birth' => '1995-01-01',
        'hire_date' => '2020-01-01',
        'employment_status_id' => $employmentStatus->id,
        'is_active' => true,
    ]);

    return [$user, $employee];
}

function makeShift(string $code = 'P', string $name = 'Pagi'): Shift
{
    return Shift::query()->create([
        'code' => $code,
        'name' => $name,
        'start_time' => '08:00:00',
        'end_time' => '16:00:00',
        'effective_date' => '2026-01-01',
        'end_date' => null,
        'is_active' => true,
    ]);
}

function makeSchedule(Employee $employee, string $date, string $type = 'kerja', ?Shift $shift = null): Schedule
{
    return Schedule::query()->create([
        'employee_id' => $employee->id,
        'date' => $date,
        'type' => $type,
        'shift_id' => $type === 'kerja' ? ($shift?->id ?? makeShift()->id) : null,
        'created_by' => null,
    ]);
}

it('returns 401 json without token', function () {
    $this->getJson('/api/v1/daily-reports')
        ->assertStatus(401)
        ->assertJson([
            'success' => false,
        ])
        ->assertJsonStructure(['success', 'message']);
});

it('lists only own reports in the requested month ordered by date desc with the contract shape', function () {
    [$user, $employee] = makeEmployeeWithUser('Alice');
    [$otherUser, $otherEmployee] = makeEmployeeWithUser('Bob');

    $shift = makeShift();

    $scheduleOld = makeSchedule($employee, '2026-11-05', 'kerja', $shift);
    $scheduleNew = makeSchedule($employee, '2026-11-20', 'kerja', $shift);
    $scheduleOtherMonth = makeSchedule($employee, '2026-10-15', 'kerja', $shift);
    $scheduleOtherEmployee = makeSchedule($otherEmployee, '2026-11-10', 'kerja', $shift);

    $old = DailyReport::create(['schedule_id' => $scheduleOld->id, 'title' => 'Lama', 'submitted_at' => now()]);
    $new = DailyReport::create(['schedule_id' => $scheduleNew->id, 'title' => 'Baru', 'submitted_at' => now()]);
    DailyReport::create(['schedule_id' => $scheduleOtherMonth->id, 'title' => 'Bulan Lain', 'submitted_at' => now()]);
    DailyReport::create(['schedule_id' => $scheduleOtherEmployee->id, 'title' => 'Orang Lain', 'submitted_at' => now()]);

    $new->items()->createMany([
        ['type' => 'activity', 'sort_order' => 1, 'content' => 'Kegiatan A'],
        ['type' => 'activity', 'sort_order' => 2, 'content' => 'Kegiatan B'],
        ['type' => 'plan', 'sort_order' => 1, 'content' => 'Rencana besok'],
    ]);

    Sanctum::actingAs($user);

    $response = $this->getJson('/api/v1/daily-reports?year=2026&month=11')
        ->assertStatus(200)
        ->assertJsonPath('success', true)
        ->assertJsonCount(2, 'data');

    $response->assertJsonStructure([
        'success',
        'message',
        'data' => [
            [
                'id',
                'date',
                'title',
                'activities',
                'obstacles',
                'plans',
                'shift' => ['id', 'code', 'name', 'start_time', 'end_time'],
                'photos',
            ],
        ],
    ]);

    $data = $response->json('data');

    expect($data[0]['id'])->toBe($new->id)
        ->and($data[0]['date'])->toBe('2026-11-20')
        ->and($data[0]['activities'])->toBe(['Kegiatan A', 'Kegiatan B'])
        ->and($data[0]['obstacles'])->toBe([])
        ->and($data[0]['plans'])->toBe(['Rencana besok'])
        ->and($data[0]['shift']['start_time'])->toBe('08:00')
        ->and($data[0]['shift']['end_time'])->toBe('16:00')
        ->and($data[1]['id'])->toBe($old->id);
});

it('returns empty array when no reports in month', function () {
    [$user] = makeEmployeeWithUser();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/daily-reports?year=2026&month=11')
        ->assertStatus(200)
        ->assertJsonPath('success', true)
        ->assertJsonCount(0, 'data');
});

it('validates year and month query params', function () {
    [$user] = makeEmployeeWithUser();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/daily-reports?year=2026&month=13')
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('creates a report without photos and stores items with correct sort_order', function () {
    [$user, $employee] = makeEmployeeWithUser();
    $shift = makeShift();
    makeSchedule($employee, '2026-11-24', 'kerja', $shift);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/daily-reports', [
        'date' => '2026-11-24',
        'title' => 'Judul laporan',
        'activities' => ['  Kegiatan A  ', 'Kegiatan B'],
        'obstacles' => ['Kendala X'],
        'plans' => ['Rencana besok'],
    ])->assertStatus(201)->assertJsonPath('success', true);

    $report = DailyReport::first();

    expect($report->items()->where('type', 'activity')->orderBy('sort_order')->pluck('content')->all())
        ->toBe(['Kegiatan A', 'Kegiatan B'])
        ->and($report->items()->where('type', 'activity')->orderBy('sort_order')->pluck('sort_order')->all())
        ->toBe([1, 2])
        ->and($report->items()->where('type', 'obstacle')->pluck('content')->all())
        ->toBe(['Kendala X'])
        ->and($report->photos()->count())->toBe(0);

    $response->assertJsonPath('data.title', 'Judul laporan')
        ->assertJsonPath('data.activities', ['Kegiatan A', 'Kegiatan B'])
        ->assertJsonPath('data.obstacles', ['Kendala X'])
        ->assertJsonPath('data.plans', ['Rencana besok']);
});

it('creates a report with photos using storage fake', function () {
    Storage::fake('public');

    [$user, $employee] = makeEmployeeWithUser();
    $shift = makeShift();
    makeSchedule($employee, '2026-11-24', 'kerja', $shift);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/daily-reports', [
        'date' => '2026-11-24',
        'title' => 'Dengan foto',
        'activities' => ['Kegiatan A'],
        'photos' => [
            UploadedFile::fake()->create('foto1.jpg', 10, 'image/jpeg'),
            UploadedFile::fake()->create('foto2.jpg', 10, 'image/jpeg'),
        ],
    ])->assertStatus(201)->assertJsonPath('success', true);

    $report = DailyReport::first();

    expect($report->photos()->count())->toBe(2)
        ->and($response->json('data.photos'))->toHaveCount(2);

    Storage::disk('public')->assertExists($report->photos()->first()->file_path);
});

it('fails with 422 when no schedule exists for the date', function () {
    [$user] = makeEmployeeWithUser();

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/daily-reports', [
        'date' => '2026-11-24',
        'title' => 'Judul',
        'activities' => ['Kegiatan A'],
    ])->assertStatus(422)->assertJsonPath('success', false);
});

it('fails with 422 when schedule is libur', function () {
    [$user, $employee] = makeEmployeeWithUser();
    makeSchedule($employee, '2026-11-24', 'libur');

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/daily-reports', [
        'date' => '2026-11-24',
        'title' => 'Judul',
        'activities' => ['Kegiatan A'],
    ])->assertStatus(422)->assertJsonPath('success', false);
});

it('fails with 422 when report already exists for the schedule', function () {
    [$user, $employee] = makeEmployeeWithUser();
    $shift = makeShift();
    $schedule = makeSchedule($employee, '2026-11-24', 'kerja', $shift);
    DailyReport::create(['schedule_id' => $schedule->id, 'title' => 'Sudah ada', 'submitted_at' => now()]);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/daily-reports', [
        'date' => '2026-11-24',
        'title' => 'Judul',
        'activities' => ['Kegiatan A'],
    ])->assertStatus(422)->assertJsonPath('success', false);
});

it('fails with 422 when date is in the future', function () {
    [$user, $employee] = makeEmployeeWithUser();
    $shift = makeShift();
    makeSchedule($employee, now()->addDay()->format('Y-m-d'), 'kerja', $shift);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/daily-reports', [
        'date' => now()->addDay()->format('Y-m-d'),
        'title' => 'Judul',
        'activities' => ['Kegiatan A'],
    ])->assertStatus(422)->assertJsonPath('success', false);
});

it('fails with 422 when activities is empty', function () {
    [$user, $employee] = makeEmployeeWithUser();
    $shift = makeShift();
    makeSchedule($employee, '2026-11-24', 'kerja', $shift);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/daily-reports', [
        'date' => '2026-11-24',
        'title' => 'Judul',
        'activities' => [],
    ])->assertStatus(422)->assertJsonPath('success', false);
});

it('returns 404 for show of another employee report', function () {
    [$user] = makeEmployeeWithUser('Alice');
    [$otherUser, $otherEmployee] = makeEmployeeWithUser('Bob');
    $shift = makeShift();
    $schedule = makeSchedule($otherEmployee, '2026-11-10', 'kerja', $shift);
    $report = DailyReport::create(['schedule_id' => $schedule->id, 'title' => 'Orang lain', 'submitted_at' => now()]);

    Sanctum::actingAs($user);

    $this->getJson("/api/v1/daily-reports/{$report->id}")
        ->assertStatus(404)
        ->assertJsonPath('success', false);
});

it('rejects deleting a report and leaves it unchanged', function () {
    [$user, $employee] = makeEmployeeWithUser();
    $shift = makeShift();
    $schedule = makeSchedule($employee, '2026-11-24', 'kerja', $shift);

    $report = DailyReport::create(['schedule_id' => $schedule->id, 'title' => 'Tidak boleh dihapus', 'submitted_at' => now()]);

    Sanctum::actingAs($user);

    $this->deleteJson("/api/v1/daily-reports/{$report->id}")
        ->assertStatus(405);

    expect(DailyReport::find($report->id))->not->toBeNull();
});
