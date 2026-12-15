<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\WaitEntry;
use App\Models\Worker;
use App\Services\AppointmentService;
use App\Services\Waitlist;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WaitlistController extends Controller
{
    public function __construct(private Waitlist $list) {}

    private function check(Request $request): void
    {
        abort_unless($request->user()->salon->options()['waitlist'], 404);
    }

    public function index(Request $request)
    {
        $this->check($request);
        $entries = WaitEntry::with(['client', 'service', 'worker', 'appointment'])->orderByDesc('priority')->orderBy('id');
        if (! $request->boolean('history')) {
            $entries->active();
        }

        return view('waitlist', [
            'entries' => $entries->paginate(30)->withQueryString(),
            'clients' => Client::orderBy('name')->get(),
            'workers' => Worker::where('active', true)->get(),
            'services' => Service::where('active', true)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->check($request);
        $data = $request->validate([
            'client_id' => 'required|integer', 'worker_id' => 'nullable|integer', 'service_id' => 'required|integer',
            'from_date' => 'required|date_format:Y-m-d', 'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date|after_or_equal:'.today('Europe/Warsaw')->toDateString(),
            'earliest' => 'required|date_format:H:i', 'latest' => 'required|date_format:H:i|after:earliest',
            'days' => 'required|array|min:1', 'days.*' => 'integer|between:1,7', 'priority' => 'required|integer|between:0,2', 'notes' => 'nullable|string|max:1000',
        ]);
        if (! empty($data['worker_id'])) {
            Worker::where('active', true)->findOrFail($data['worker_id']);
        }
        Service::where('active', true)->findOrFail($data['service_id']);
        $this->list->add(Client::findOrFail($data['client_id']), $data);

        return redirect()->route('wait.index')->with('status', 'Dodano zgłoszenie.');
    }

    public function state(Request $request, int $id)
    {
        $this->check($request);
        $data = $request->validate(['state' => 'required|in:offered,withdrawn,waiting']);
        abort_unless(WaitEntry::active()->whereKey($id)->update($data), 404);

        return back();
    }

    private function window(Request $request)
    {
        $this->check($request);
        $data = $request->validate(['worker' => 'required|integer', 'start' => 'required|date_format:Y-m-d H:i', 'minutes' => 'required|integer|between:1,1440']);

        return [Worker::with('schedules')->lockForUpdate()->findOrFail($data['worker']), CarbonImmutable::parse($data['start']), (int) $data['minutes']];
    }

    public function suggestions(Request $request)
    {
        [$worker,$start,$minutes] = $this->window($request);
        $matches = $this->list->matches($worker, $start, $minutes);

        return view('suggestions', compact('matches', 'worker', 'start', 'minutes'));
    }

    public function book(Request $request, int $id, AppointmentService $service)
    {
        DB::transaction(function () use ($request, $id, $service) {
            [$worker,$start,$minutes] = $this->window($request);
            $entry = WaitEntry::active()->lockForUpdate()->findOrFail($id);
            $original = $entry->appointment_id ? Appointment::lockForUpdate()->findOrFail($entry->appointment_id) : null;
            $match = $this->list->matches($worker, $start, $minutes)->first(fn ($m) => $m['entry']->id === $id);
            if (! $match || $match['slot']->format('Y-m-d H:i') !== $request->input('slot') || $match['duration'] != $minutes) {
                throw ValidationException::withMessages(['slot' => 'Termin jest już niedostępny. Odśwież kalendarz.']);
            }
            $data = ['worker_id' => $worker->id, 'starts_at' => $match['slot'], 'duration_min' => $minutes];
            $entry->update(['state' => 'booked']);
            if ($original) {
                $service->update($original, $data + ['status' => 'planned']);
            } else {
                $service->create($data + ['client_id' => $entry->client_id, 'service_id' => $entry->service_id,
                    'price_charged' => $entry->service->price, 'created_by_user_id' => $request->user()->id]);
            }
        });

        return redirect()->route('appointments.index', ['date' => substr($request->input('slot'), 0, 10)])->with('status','Zapisano wizytę z listy.');
    }
}
