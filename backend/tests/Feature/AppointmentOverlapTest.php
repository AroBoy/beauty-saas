<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Salon;
use App\Models\Service;
use App\Models\Worker;
use App\Services\AppointmentService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AppointmentOverlapTest extends TestCase
{
    use RefreshDatabase;

    private Worker $worker;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        Tenant::set(Salon::factory()->create()->id);
        $this->worker = Worker::create(['name' => 'Anna']);
        $this->data = [
            'worker_id' => $this->worker->id,
            'client_id' => Client::create(['name' => 'Jan'])->id,
            'service_id' => Service::create(['name' => 'Test', 'duration_min' => 30])->id,
        ];
    }

    protected function tearDown(): void
    {
        Tenant::clear();
        parent::tearDown();
    }

    private function book(string $time, int $duration = 30): Appointment
    {
        return app(AppointmentService::class)->create($this->data + [
            'starts_at' => "2030-05-06 $time", 'duration_min' => $duration,
        ]);
    }

    public function test_worker_settings_and_calendar_feed_share_the_limit(): void
    {
        $this->actingAs(\App\Models\User::factory()->admin()->create(['salon_id' => Tenant::id()]));
        $this->get(route('workers.edit', $this->worker))->assertOk()->assertSee('Wizyty na zakładkę');
        foreach ([2, 3, 0, 1] as $limit) {
            $this->put(route('workers.update', $this->worker), [
                'name' => 'Anna', 'active' => 1, 'appointment_limit' => (string) $limit,
            ])->assertSessionHasNoErrors();
            $this->getJson(route('appointments.resources'))->assertJsonPath('0.limit', $limit);
        }
        $this->putJson(route('workers.update', $this->worker), [
            'name' => 'Anna', 'appointment_limit' => 4,
        ])->assertJsonValidationErrors('appointment_limit');
    }

    public function test_default_allows_back_to_back_but_blocks_overlaps(): void
    {
        $this->book('10:00');
        $this->book('10:30');
        $this->expectException(ValidationException::class);
        $this->book('10:29');
    }

    public function test_limit_applies_to_peak_and_ignores_cancelled_visits(): void
    {
        $this->worker->update(['appointment_limit' => 2]);
        $this->book('10:00');
        $this->book('10:30');
        $full = $this->book('10:00', 60);
        app(AppointmentService::class)->cancel($full);
        $this->book('10:00', 60);
        $this->expectException(ValidationException::class);
        $this->book('09:45', 20);
    }

    public function test_reduced_limit_keeps_existing_bookings_editable(): void
    {
        $this->worker->update(['appointment_limit' => 0]);
        for ($i = 0; $i < 6; $i++) {
            $visit = $this->book('10:00');
        }
        $this->worker->update(['appointment_limit' => 1]);
        app(AppointmentService::class)->update($visit, ['notes' => 'ok', 'worker_id' => (string) $this->worker->id]);
        $this->assertSame(6, Appointment::count());
        $this->expectException(ValidationException::class);
        $this->book('10:15');
    }

    public function test_move_checks_destination_and_excludes_self(): void
    {
        $this->worker->update(['appointment_limit' => 3]);
        $this->book('10:00');
        $this->book('10:00');
        $third = $this->book('10:00');
        app(AppointmentService::class)->update($third, ['duration_min' => 45]);
        $other = Worker::create(['name' => 'Basia']);
        $this->data['worker_id'] = $other->id;
        $this->book('10:15');
        $this->expectException(ValidationException::class);
        app(AppointmentService::class)->update($third, ['worker_id' => $other->id]);
    }

    public function test_manual_visits_can_cross_work_hours_but_not_explicit_time_off(): void
    {
        $this->worker->schedules()->create(['day_of_week' => 1, 'is_working' => true, 'start_time' => '10:00', 'end_time' => '15:00']);
        $this->book('09:30');
        $this->book('14:45');
        $late = $this->book('17:00');
        app(AppointmentService::class)->update($late, ['starts_at' => '2030-05-06 19:00']);
        $this->assertSame(3, Appointment::count());
        $this->worker->timeOffs()->create(['type' => 'vacation', 'starts_at' => '2030-05-06 06:00', 'ends_at' => '2030-05-06 08:00']);
        $this->expectException(ValidationException::class);
        $this->book('07:45');
    }

    public function test_free_day_and_closed_weekend_are_manual_only(): void
    {
        $this->worker->schedules()->create(['day_of_week' => 1, 'is_working' => false]);
        $this->worker->salon->update(['sunday_closed' => true]);
        $this->book('12:00');
        $sunday = \Carbon\CarbonImmutable::parse('2030-05-12 10:00');
        app(AppointmentService::class)->create($this->data + ['starts_at' => $sunday, 'duration_min' => 30]);
        $availability = app(\App\Services\WorkerAvailabilityService::class);
        $this->assertNotNull($availability->validate($this->worker, $sunday, 30));
        $hours = $availability->weeklyHours(Worker::all());
        $this->assertFalse($hours[$this->worker->id][1]['is_working']);
        $this->assertFalse($hours[$this->worker->id][7]['is_working']);
        $this->assertTrue($availability->unavailableCalendarEvents(Worker::all(), $sunday)[0]['overlap']);
    }

    public function test_limit_still_applies_after_hours(): void
    {
        $this->book('21:00');
        $this->expectException(ValidationException::class);
        $this->book('21:15');
    }
}
