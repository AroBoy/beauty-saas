<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Salon;
use App\Models\Service;
use App\Models\User;
use App\Models\WaitEntry;
use App\Models\Worker;
use App\Services\AppointmentService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalonCrmTest extends TestCase
{
    use RefreshDatabase;

    private Salon $salon;

    private Client $client;

    private Worker $worker;

    private Service $service;

    private string $date;

    protected function setUp(): void
    {
        parent::setUp();
        $this->salon = Salon::factory()->create(['features' => ['waitlist' => true]]);
        $id = $this->salon->id;
        Tenant::set($id);
        $this->actingAs(User::factory()->admin()->create(['salon_id' => $id]));
        $this->client = Client::create(['name' => 'Ola']);
        $this->worker = Worker::create(['name' => 'Anna', 'appointment_limit' => 0]);
        $this->service = Service::create(['name' => 'Test', 'duration_min' => 30, 'price' => 120]);
        $this->date = today()->addDays(3)->toDateString();
    }

    protected function tearDown(): void
    {
        Tenant::clear();
        parent::tearDown();
    }

    private function visit(string $time = '12:00'): array
    {
        return ['worker_id' => $this->worker->id, 'service_id' => $this->service->id, 'client_id' => $this->client->id,
            'duration_min' => 30, 'starts_at' => $this->date.' '.$time, 'price_charged' => 125];
    }

    private function window(): array
    {
        return ['worker' => $this->worker->id, 'minutes' => 30, 'start' => $this->date.' 10:00', 'slot' => $this->date.' 10:00'];
    }

    public function test_card_and_settings_render(): void
    {
        $this->get('/settings')->assertOk()->assertSee('Funkcjonalności salonu');
        $this->get('/appointments')->assertOk()->assertSee('edit-status')->assertSee('find-waiting');
        $this->get('/waitlist')->assertOk();
        $this->post('/clients/'.$this->client->id.'/entries', ['kind' => 'recipe', 'body' => 'Farba 30g'])->assertSessionHasNoErrors();
        $this->get('/clients/'.$this->client->id.'/card')->assertOk()->assertSee('Farba 30g');
    }

    public function test_move_keeps_original_id_and_closes_entry(): void
    {
        $this->postJson('/appointments', $this->visit() + ['earlier' => true])->assertNoContent();
        $visit = Appointment::firstOrFail();
        $entry = WaitEntry::firstOrFail();
        $this->get('/waitlist/suggestions?'.http_build_query($this->window()))->assertOk()->assertSee('Przenieś wizytę');
        $this->post('/waitlist/'.$entry->id.'/book', $this->window())->assertSessionHasNoErrors();
        $this->assertSame('10:00', $visit->fresh()->starts_at->format('H:i'));
        $this->assertSame('booked', $entry->fresh()->state);
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_no_overbooking_and_single_active_request(): void
    {
        $payload = ['worker_id' => null, 'service_id' => $this->service->id, 'client_id' => $this->client->id, 'priority' => 1,
            'days' => range(1, 7), 'from_date' => $this->date, 'to_date' => $this->date, 'earliest' => '09:00', 'latest' => '14:00'];
        $this->postJson('/waitlist', $payload)->assertRedirect();
        $this->postJson('/waitlist', $payload)->assertJsonValidationErrors('client_id');
        $url = '/waitlist/suggestions?'.http_build_query($this->window());
        $this->get($url)->assertSee('Ola');
        app(AppointmentService::class)->create($this->visit('10:00'));
        $this->get($url)->assertDontSee('Ola');
        $this->postJson('/waitlist/'.WaitEntry::first()->id.'/book', $this->window())->assertJsonValidationErrors('slot');
        app(AppointmentService::class)->cancel(Appointment::firstOrFail());
        $this->post('/waitlist/'.WaitEntry::first()->id.'/book', $this->window())->assertSessionHasNoErrors();
        $this->assertSame('booked', WaitEntry::first()->state);
        $this->assertSame(1, Appointment::where('status', 'planned')->count());
    }

    public function test_disabled_and_foreign_salon(): void
    {
        $other = Salon::factory()->create();
        $this->actingAs(User::factory()->create(['salon_id' => $other->id]));
        $this->get('/waitlist')->assertNotFound();
        $this->get('/clients/'.$this->client->id)->assertNotFound();
        $this->get('/clients/'.$this->client->id.'/card')->assertNotFound();
    }

    public function test_close_preserves_old_and_manual_statuses_and_limits_finances(): void
    {
        $this->salon->close_from = today()->subDays(3);
        $this->salon->save();
        foreach ([[-5, 'planned'], [-2, 'confirmed'], [-1, 'no_show'], [0, 'planned']] as [$days,$status]) {
            Appointment::create(array_replace($this->visit(), ['starts_at' => today('Europe/Warsaw')->addDays($days)->setTime(12, 0), 'status' => $status]));
        }
        $this->artisan('salon:close-day')->assertSuccessful();
        $this->artisan('salon:close-day')->assertSuccessful();
        $this->assertSame(['planned', 'completed', 'no_show', 'planned'], Appointment::orderBy('id')->pluck('status')->all());
        $url = '/clients/'.$this->client->id.'/card';
        $this->get($url)->assertSee('125,00 zł');
        $this->actingAs(User::factory()->create(['salon_id' => $this->salon->id, 'role' => 'operator']));
        $this->get($url)->assertOk()->assertDontSee('Wydatki')->assertDontSee('125.00 zł');
    }

    public function test_confirm_and_cancel_do_not_duplicate_messages(): void
    {
        $this->postJson('/appointments', $this->visit() + ['earlier' => true])->assertNoContent();
        $visit = Appointment::firstOrFail();
        $this->putJson('/appointments/'.$visit->id, $this->visit() + ['status' => 'confirmed'])->assertNoContent();
        $this->assertSame(2, $visit->smsJobs()->count());
        $this->putJson('/appointments/'.$visit->id, $this->visit() + ['status' => 'cancelled'])->assertNoContent();
        $this->assertSame(0, $visit->smsJobs()->where('status', 'pending')->count());
        $this->assertSame(0, WaitEntry::active()->count());
        $this->assertSame('cancelled', $visit->fresh()->status);
    }

    public function test_history_only_closes_prior_days_for_selected_salon(): void
    {
        $today = today('Europe/Warsaw');
        foreach (['planned', 'confirmed', 'cancelled', 'no_show', 'completed'] as $status) {
            Appointment::create(array_replace($this->visit(), ['starts_at' => $today->copy()->subYear(), 'status' => $status]));
        }
        Appointment::create(array_replace($this->visit(), ['starts_at' => $today]));
        Appointment::create($this->visit());
        $email = auth()->user()->email;
        Tenant::clear();
        Appointment::create(array_replace($this->visit(), ['salon_id' => Salon::factory()->create()->id, 'starts_at' => $today->copy()->subYear()]));
        foreach ([2, 0] as $count) {
            $this->artisan('salon:close-day', ['--history' => $email])->expectsOutputToContain("Zrealizowane wizyty: {$count}.")->assertSuccessful();
        }
        $this->assertSame(['completed', 'completed', 'cancelled', 'no_show', 'completed', 'planned', 'planned', 'planned'], Appointment::orderBy('id')->pluck('status')->all());
    }

    public function test_avatar_is_visible_on_card_and_only_in_its_salon(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('public');
        $disk->put('avatars/test.jpg', 'sample');
        $this->client->update(['avatar_path' => 'avatars/test.jpg']);
        $url = '/clients/'.$this->client->id.'/avatar';
        $this->get('/clients/'.$this->client->id.'/card')->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertStreamedContent('sample');
        $this->actingAs(User::factory()->create(['salon_id' => Salon::factory()->create()->id]));
        $this->get($url)->assertNotFound();
    }

    public function test_calendar_validation_explains_what_to_correct_in_polish(): void
    {
        $this->postJson('/appointments', ['duration_min' => 0, 'price_charged' => -5])
            ->assertUnprocessable()
            ->assertJsonPath('errors.client_id.0', 'Wybierz klienta z listy podpowiedzi.')
            ->assertJsonPath('errors.worker_id.0', 'Wybierz pracownika.')
            ->assertJsonPath('errors.service_id.0', 'Wybierz usługę.')
            ->assertJsonPath('errors.duration_min.0', 'Wizyta musi trwać co najmniej minutę.')
            ->assertJsonPath('errors.price_charged.0', 'Cena wizyty nie może być ujemna.');
    }
}
