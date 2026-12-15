<?php

namespace App\Http\Controllers;

use App\Http\Requests\AppointmentRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\WaitEntry;
use App\Models\Worker;
use App\Services\AppointmentService;
use App\Services\Waitlist;
use App\Services\WorkerAvailabilityService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $service,
        private readonly WorkerAvailabilityService $availabilityService
    ) {}

    public function index(Request $request): View
    {
        $date = $request->date ? now()->parse($request->date) : now();
        $salon = $request->user()?->salon;
        [$slotMinTime, $slotMaxTime] = $this->resolveCalendarHours($salon, $date);

        $appointments = Appointment::with(['client', 'worker', 'service'])
            ->whereDate('starts_at', $date->toDateString())
            ->orderBy('starts_at')
            ->get();

        $workers = Worker::orderBy('name')->get();

        return view('appointments.index', [
            'appointments' => $appointments,
            'workers' => $workers,
            'weeklyHours' => $this->availabilityService->weeklyHours($workers),
            'date' => $date->toDateString(),
            'clients' => Client::orderBy('name')->get(),
            'services' => Service::orderBy('name')->get(),
            'slotMinTime' => $slotMinTime,
            'slotMaxTime' => $slotMaxTime,
            'weekdaySlotMinTime' => substr((string) ($salon?->opening_time ?? '09:00:00'), 0, 8),
            'weekdaySlotMaxTime' => substr((string) ($salon?->closing_time ?? '17:00:00'), 0, 8),
            'saturdaySlotMinTime' => substr((string) ($salon?->saturday_opening_time ?: ($salon?->opening_time ?? '09:00:00')), 0, 8),
            'saturdaySlotMaxTime' => substr((string) ($salon?->saturday_closing_time ?: ($salon?->closing_time ?? '17:00:00')), 0, 8),
            'sundaySlotMinTime' => substr((string) ($salon?->sunday_opening_time ?: ($salon?->opening_time ?? '09:00:00')), 0, 8),
            'sundaySlotMaxTime' => substr((string) ($salon?->sunday_closing_time ?: ($salon?->closing_time ?? '17:00:00')), 0, 8),
            'saturdayClosed' => (bool) ($salon?->saturday_closed),
            'sundayClosed' => (bool) ($salon?->sunday_closed),
        ]);
    }

    public function create(): View
    {
        return $this->formView(new Appointment);
    }

    public function store(AppointmentRequest $request)
    {
        DB::transaction(function () use ($request) {
            $visit = $this->service->create($request->validated());
            if ($request->user()->salon->options()['waitlist']) {
                if ($request->boolean('earlier')) {
                    app(Waitlist::class)->sync($visit, true);
                } elseif (in_array($visit->status, ['planned', 'confirmed'])) {
                    WaitEntry::active()->whereNull('appointment_id')->where('client_id', $visit->client_id)->where('service_id', $visit->service_id)->update(['state' => 'booked']);
                }
            }
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('appointments.index')->with('status', 'Wizyta dodana.');
    }

    public function edit(Appointment $appointment): View
    {
        return $this->formView($appointment);
    }

    public function update(AppointmentRequest $request, Appointment $appointment)
    {
        $this->saveVisit($request, $appointment, $request->validated());

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('appointments.index')->with('status', 'Wizyta zaktualizowana.');
    }

    private function saveVisit(Request $request, Appointment $appointment, array $data): void
    {
        DB::transaction(function () use ($request, $appointment, $data) {
            if (! $request->user()->isAdmin() && $appointment->status === 'completed') {
                unset($data['price_charged']);
            }
            $visit = $this->service->update($appointment, $data);
            $enabled = $request->user()->salon->options()['waitlist'];
            $linked = WaitEntry::active()->where('appointment_id', $visit->id)->exists();
            $earlier = $enabled && $request->has('earlier') ? $request->boolean('earlier') : $linked;
            if ($linked || $earlier) {
                app(Waitlist::class)->sync($visit, $earlier);
            }
        });
    }

    public function destroy(Request $request, Appointment $appointment): Response|RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($appointment) {
            WaitEntry::active()->where('appointment_id', $appointment->id)->update(['state' => 'withdrawn']);
            $appointment->delete();
        });

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->route('appointments.index')->with('status', 'Wizyta anulowana.');
    }

    public function resources(): array
    {
        return Worker::orderBy('name')
            ->get()
            ->map(fn (Worker $w) => [
                'id' => (string) $w->id,
                'title' => $w->name,
                'limit' => $w->appointment_limit,
                'baseColor' => $w->color_hex,
                'eventColor' => $w->color_hex ?: null,
            ])
            ->toArray();
    }

    public function events(Request $request): array
    {
        $start = $request->date ? Carbon::parse($request->date)->startOfDay() : Carbon::today();
        $end = (clone $start)->endOfDay();
        $options = $request->user()->salon->options();
        $waiting = $options['waitlist'] ? WaitEntry::active()->whereNotNull('appointment_id')->pluck('appointment_id')->flip() : collect();
        $appointments = Appointment::with(['client', 'worker', 'service'])
            ->whereBetween('starts_at', [$start, $end])
            ->where('status', '!=', 'cancelled')
            ->get()
            ->map(function (Appointment $a) use ($waiting, $options) {
                $end = (clone $a->starts_at)->addMinutes($a->duration_min);

                return [
                    'id' => (string) $a->id,
                    'resourceId' => (string) $a->worker_id,
                    'title' => ($a->client?->name ?? 'Klient').' — '.($a->service?->name ?? ''),
                    'start' => $a->starts_at->format('Y-m-d\TH:i:s'),
                    'end' => $end->format('Y-m-d\TH:i:s'),
                    'editable' => true,
                    'extendedProps' => [
                        'status' => $a->status,
                        'earlier' => $waiting->has($a->id),
                        'discount' => $options['discounts'] ? $a->client?->discount : 0,
                        'price' => $a->status === 'completed' && ! auth()->user()->isAdmin() ? null : $a->price_charged,
                        'duration_min' => $a->duration_min,
                        'service_id' => $a->service_id,
                        'client_id' => $a->client_id,
                        'client_name' => $a->client?->name,
                    ],
                ];
            })
            ->toArray();

        $workers = Worker::with(['schedules', 'timeOffs','salon'])->get();
        $unavailableSlots = $this->availabilityService->unavailableCalendarEvents(
            $workers,
            CarbonImmutable::parse($start)
        );

        return array_merge($appointments, $unavailableSlots);
    }

    public function move(Request $request, Appointment $appointment): Response
    {
        $data = $request->validate([
            'worker_id' => ['required', 'integer', 'exists:workers,id'],
            'starts_at' => ['required', 'date'],
            'duration_min' => ['required', 'integer', 'min:1'],
        ]);

        $this->saveVisit($request, $appointment, $data);

        return response()->noContent();
    }

    protected function formView(Appointment $appointment): View
    {
        $workers = Worker::orderBy('name')->get();
        return view('appointments.form', [
            'appointment' => $appointment,
            'workers' => $workers,
            'weeklyHours' => $this->availabilityService->weeklyHours($workers),
            'clients' => Client::orderBy('name')->get(),
            'services' => Service::orderBy('name')->get(),
        ]);
    }

    protected function resolveCalendarHours($salon, Carbon $date): array
    {
        $defaultOpening = substr((string) ($salon?->opening_time ?? '09:00:00'), 0, 8);
        $defaultClosing = substr((string) ($salon?->closing_time ?? '17:00:00'), 0, 8);

        if (! $salon) {
            return [$defaultOpening, $defaultClosing];
        }

        if ($date->isSaturday()) {
            return [
                substr((string) ($salon->saturday_opening_time ?: $defaultOpening), 0, 8),
                substr((string) ($salon->saturday_closing_time ?: $defaultClosing), 0, 8),
            ];
        }

        if ($date->isSunday()) {
            return [
                substr((string) ($salon->sunday_opening_time ?: $defaultOpening), 0, 8),
                substr((string) ($salon->sunday_closing_time ?: $defaultClosing), 0, 8),
            ];
        }

        return [$defaultOpening, $defaultClosing];
    }
}
