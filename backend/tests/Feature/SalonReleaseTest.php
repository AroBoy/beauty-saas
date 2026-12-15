<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Salon;
use App\Models\Service;
use App\Models\SmsJob;
use App\Models\User;
use App\Models\WaitEntry;
use App\Models\Worker;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\ValueObjects\SmsResult;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalonReleaseTest extends TestCase
{
    use RefreshDatabase;

    private function salon(string $sender = 'ALFA'): array
    {
        $salon = Salon::factory()->create(['sms_sender' => $sender, 'features' => ['waitlist' => true]]);
        Tenant::set($salon->id);
        $worker = Worker::create(['name' => 'Anna']);
        $client = Client::create(['name' => 'Ola', 'phone' => '000000000']);
        $service = Service::create(['name' => 'Test', 'duration_min' => 30]);
        $admin = User::factory()->admin()->create(['salon_id' => $salon->id]);
        $data = ['worker_id' => $worker->id, 'client_id' => $client->id, 'service_id' => $service->id,
            'starts_at' => today('Europe/Warsaw')->addDays(4)->format('Y-m-d').' 12:00', 'duration_min' => 30];
        Tenant::clear();

        return [$admin, $data];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Tenant::clear();
        $this->travelTo(now('Europe/Warsaw')->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        Tenant::clear();
        parent::tearDown();
    }

    public function test_one_dispatch_handles_two_salons_and_does_not_repeat_messages(): void
    {
        $senders = [];
        $gateway = $this->mock(SmsGateway::class);
        $gateway->shouldReceive('send')->andReturnUsing(function ($message) use (&$senders) {
            $senders[] = $message->from;

            return SmsResult::ok();
        });
        foreach (['ALFA', 'BETA'] as $name) {
            [$admin,$data] = $this->salon($name);
            $this->actingAs($admin)->postJson('/appointments', $data)->assertNoContent();
        }
        $this->artisan('sms:dispatch-due')->assertSuccessful();
        $this->assertEqualsCanonicalizing(['ALFA', 'BETA'], $senders);
        $this->assertFalse(Tenant::has());
        $this->artisan('sms:dispatch-due')->assertSuccessful();
        $this->assertCount(2, $senders);
        $this->assertSame(2, SmsJob::where('status', 'pending')->count());
    }

    public function test_other_salon_cannot_change_or_read_calendar_data(): void
    {
        [$admin,$data] = $this->salon();
        $this->actingAs($admin)->postJson('/appointments', $data + ['earlier' => true])->assertNoContent();
        $visit = Appointment::firstOrFail();
        $entry = WaitEntry::firstOrFail();
        [$other,$foreign] = $this->salon('BETA');
        $this->actingAs($other)->deleteJson('/appointments/'.$visit->id)->assertNotFound();
        $this->patchJson('/waitlist/'.$entry->id, ['state' => 'withdrawn'])->assertNotFound();
        $this->postJson('/appointments', $data)->assertJsonValidationErrors(['worker_id', 'service_id', 'client_id']);
        $this->getJson('/appointments/feed?date='.substr($data['starts_at'], 0, 10))->assertOk()->assertJsonMissing(['client_id' => $data['client_id']]);
        $this->assertSame('planned', $visit->fresh()->status);
        $this->assertSame('waiting', $entry->fresh()->state);
    }

    public function test_duplicate_wait_request_rolls_back_visit_and_sms(): void
    {
        [$admin,$data] = $this->salon();
        $this->actingAs($admin)->postJson('/appointments', $data + ['earlier' => true])->assertNoContent();
        $data['starts_at'] = substr($data['starts_at'], 0, 10).' 14:00';
        $this->postJson('/appointments', $data + ['earlier' => true])->assertJsonValidationErrors('client_id');
        $this->assertDatabaseCount('appointments', 1);
        $this->assertDatabaseCount('sms_jobs', 2);
        $this->assertDatabaseCount('wait_entries', 1);
    }

    public function test_operator_cannot_change_discounts_features_or_completed_price(): void
    {
        [$admin,$data] = $this->salon();
        $this->actingAs($admin)->postJson('/appointments', $data + ['status' => 'completed', 'price_charged' => 170])->assertNoContent();
        $visit = Appointment::firstOrFail();
        $this->actingAs(User::factory()->create(['salon_id' => $admin->salon_id, 'role' => 'operator']));
        $this->patchJson('/clients/'.$data['client_id'].'/discount', ['discount' => 90])->assertForbidden();
        $this->patchJson('/settings/features', [])->assertForbidden();
        $this->putJson('/appointments/'.$visit->id, $data + ['status' => 'completed', 'price_charged' => 1])->assertNoContent();
        $this->assertEquals(170, $visit->fresh()->price_charged);
        $this->assertDatabaseCount('sms_jobs', 0);
    }

    public function test_day_close_processes_multiple_batches_and_preserves_today(): void
    {
        [$admin,$data] = $this->salon();
        $today = today('Europe/Warsaw');
        $admin->salon->forceFill(['close_from' => $today->copy()->subWeek()->toDateString()])->save();
        $data['salon_id'] = $admin->salon_id;
        $data['starts_at'] = $today->copy()->subDay()->setTime(23, 30);
        Appointment::insert(array_fill(0, 205, $data));
        $data['starts_at'] = $today;
        Appointment::create($data);
        $this->artisan('salon:close-day')->assertSuccessful();
        $this->assertSame(205, Appointment::where('status', 'completed')->count());
        $this->assertSame(1,Appointment::where('status','planned')->count());
    }
}
