<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\WaitEntry;
use App\Models\Worker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Waitlist
{
    public function add(Client $client, array $data, ?Appointment $visit = null): void
    {
        DB::transaction(function () use ($client, $data, $visit) {
            Client::lockForUpdate()->findOrFail($client->id);
            $entries = WaitEntry::where('client_id', $client->id)->whereIn('state', ['waiting', 'offered']);
            (clone $entries)->where('to_date', '<', today('Europe/Warsaw')->toDateString())->update(['state' => 'expired']);
            if ($entries->exists()) {
                throw ValidationException::withMessages(['client_id' => 'Klient ma już aktywne zgłoszenie.']);
            }
            if ($visit && (! in_array($visit->status, ['planned', 'confirmed']) || $visit->starts_at->format('Y-m-d H:i') <= now('Europe/Warsaw')->format('Y-m-d H:i'))) {
                throw ValidationException::withMessages(['appointment' => 'Wybierz przyszłą, aktywną wizytę.']);
            }
            WaitEntry::create($data + [
                'client_id' => $client->id, 'appointment_id' => $visit?->id,
                'worker_id' => $visit?->worker_id, 'service_id' => $visit?->service_id,
                'from_date' => today('Europe/Warsaw')->toDateString(), 'to_date' => $visit?->starts_at->toDateString(),
                'days' => range(1, 7), 'earliest' => '00:00', 'latest' => '23:59', 'priority' => 0,
            ]);
        });
    }

    public function sync(Appointment $visit, bool $earlier): void
    {
        $entry = WaitEntry::where('appointment_id', $visit->id)->active()->first();
        if ($entry && (! $earlier || $entry->client_id !== $visit->client_id || ! in_array($visit->status, ['planned', 'confirmed']))) {
            $entry->update(['state' => 'withdrawn']);
            $entry = null;
        }
        if (! $earlier || ! in_array($visit->status, ['planned', 'confirmed'])) {
            return;
        }
        if (! $entry) {
            $this->add($visit->client, [], $visit);
        } else {
            $entry->update(['worker_id' => $visit->worker_id, 'service_id' => $visit->service_id, 'to_date' => $visit->starts_at->toDateString()]);
        }
    }

    public function matches(Worker $worker, CarbonImmutable $start, int $minutes)
    {
        $date = $start->toDateString();
        $end = $start->addMinutes($minutes);
        $busy = Appointment::where('worker_id', $worker->id)->where('status', '!=', 'cancelled')
            ->where('starts_at', '>=', $start->startOfDay())->where('starts_at', '<', $end)->get();
        $entries = WaitEntry::active()->with(['appointment', 'service', 'client'])
            ->where('from_date', '<=', $date)->where('to_date', '>=', $date)
            ->where(fn ($q) => $q->whereNull('worker_id')->orWhere('worker_id', $worker->id))
            ->orderByDesc('priority')->orderBy('id')->get();
        $results = collect();
        foreach ($entries as $entry) {
            $original = $entry->appointment;
            if (! $entry->client || ! $entry->service?->active || ! in_array($start->dayOfWeekIso, $entry->days)) {
                continue;
            }
            if ($original && (! in_array($original->status, ['planned', 'confirmed']) || $original->client_id !== $entry->client_id)) {
                continue;
            }
            $duration = $original?->duration_min ?? $entry->service->duration_min;
            $slot = $start->max($start->setTimeFromTimeString($entry->earliest));
            $until = $end->min($start->setTimeFromTimeString($entry->latest));
            $now = now('Europe/Warsaw')->format('Y-m-d H:i');
            while ($slot->addMinutes($duration) <= $until) {
                if ($original && $slot >= $original->starts_at) {
                    break;
                }
                $finish = $slot->addMinutes($duration);
                if ($slot->format('Y-m-d H:i') > $now &&
                    ! $busy->contains(fn ($a) => $a->starts_at < $finish && $a->starts_at->addMinutes($a->duration_min) > $slot)
                    && ! app(WorkerAvailabilityService::class)->validate($worker, $slot, $duration)) {
                    $results->push(compact('entry', 'slot', 'duration'));
                    break;
                }
                $slot = $slot->addMinutes(15);
            }
        }

        return $results;
    }
}
