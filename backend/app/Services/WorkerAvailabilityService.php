<?php

namespace App\Services;

use App\Models\Worker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class WorkerAvailabilityService
{
    public function validate(Worker $worker, CarbonImmutable $startsAt, int $durationMin, bool $allowOutsideSchedule = false): ?string
    {
        if (! $worker->active) {
            return 'Ten pracownik jest nieaktywny. Wybierz inną osobę.';
        }

        $endsAt = $startsAt->addMinutes($durationMin);

        if (! $startsAt->isSameDay($endsAt->subSecond())) {
            return 'Wizyta kończy się następnego dnia. Wybierz wcześniejszą godzinę lub skróć wizytę.';
        }

        if (! $allowOutsideSchedule) {
            $schedule = $this->scheduleForDay($worker, $startsAt);
            if (! $schedule['is_working'] ||
                $startsAt < $startsAt->setTimeFromTimeString($schedule['start_time']) ||
                $endsAt > $startsAt->setTimeFromTimeString($schedule['end_time'])) {
                return 'Termin poza planowanym grafikiem pracy.';
            }
        }

        $hasTimeOff = $worker->timeOffs()
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($hasTimeOff) {
            return 'W tym czasie pracownik ma przerwę lub nieobecność. Wybierz inny termin.';
        }

        return null;
    }

    public function scheduleForDay(Worker $worker, CarbonImmutable $date): array
    {
        $dayOfWeek = (int) $date->dayOfWeekIso;
        $schedule = $worker->relationLoaded('schedules')
            ? $worker->schedules->firstWhere('day_of_week', $dayOfWeek)
            : $worker->schedules()->where('day_of_week', $dayOfWeek)->first();

        $salon = $worker->salon;
        $prefix = match ($dayOfWeek) {
            6 => 'saturday_', 7 => 'sunday_', default => '',
        };
        $closed = $prefix !== '' && $salon->{$prefix.'closed'};
        $opening = $salon->{$prefix.'opening_time'} ?: ($salon->opening_time ?: '09:00');
        $closing = $salon->{$prefix.'closing_time'} ?: ($salon->closing_time ?: '17:00');
        $start = max(substr($schedule?->start_time ?? '07:00', 0, 5), substr($opening, 0, 5));
        $end = min(substr($schedule?->end_time ?? '22:00', 0, 5), substr($closing, 0, 5));

        return [
            'is_working' => ! $closed && ($schedule?->is_working ?? true) && $start < $end,
            'start_time' => $start,
            'end_time' => $end,
        ];
    }

    public function weeklyHours(Collection $workers): array
    {
        $workers->loadMissing(['salon', 'schedules']);
        $monday = CarbonImmutable::now()->startOfWeek(CarbonImmutable::MONDAY);

        return $workers->mapWithKeys(function ($worker) use ($monday) {
            $week = [];
            for ($day = 1; $day <= 7; $day++) {
                $week[$day] = $this->scheduleForDay($worker, $monday->addDays($day - 1));
            }

            return [$worker->id => $week];
        })->all();
    }

    public function unavailableCalendarEvents(Collection $workers, CarbonImmutable $day): array
    {
        $calendarStart = $day->startOfDay();
        $calendarEnd = $calendarStart->addDay();
        $events = [];

        foreach ($workers as $worker) {
            $schedule = $this->scheduleForDay($worker, $day);

            if (! $schedule['is_working']) {
                $events[] = $this->backgroundEvent($worker->id, $calendarStart, $calendarEnd);
            } else {
                $workStart = $day->setTimeFromTimeString($schedule['start_time']);
                $workEnd = $day->setTimeFromTimeString($schedule['end_time']);

                if ($workStart->gt($calendarStart)) {
                    $events[] = $this->backgroundEvent($worker->id, $calendarStart, $workStart);
                }

                if ($workEnd->lt($calendarEnd)) {
                    $events[] = $this->backgroundEvent($worker->id, $workEnd, $calendarEnd);
                }
            }

            $timeOffs = $worker->relationLoaded('timeOffs')
                ? $worker->timeOffs
                : $worker->timeOffs()->get();

            foreach ($timeOffs as $timeOff) {
                $startsAt = CarbonImmutable::parse($timeOff->starts_at)->max($calendarStart);
                $endsAt = CarbonImmutable::parse($timeOff->ends_at)->min($calendarEnd);

                if ($startsAt->lt($endsAt) && $startsAt->isSameDay($day)) {
                    $events[] = $this->backgroundEvent($worker->id, $startsAt, $endsAt, [
                        'title' => $timeOff->type,
                        'overlap' => false,
                        'classNames' => ['fc-unavailable-slot', 'fc-time-off'],
                    ]);
                }
            }
        }

        return $events;
    }

    protected function backgroundEvent(int $workerId, CarbonImmutable $startsAt, CarbonImmutable $endsAt, array $extra = []): array
    {
        return array_merge([
            'resourceId' => (string) $workerId,
            'start' => $startsAt->format('Y-m-d\TH:i:s'),
            'end' => $endsAt->format('Y-m-d\TH:i:s'),
            'display' => 'background',
            'classNames' => ['fc-off-hours'],
            'overlap' => true,
            'editable' => false,
        ], $extra);
    }
}
