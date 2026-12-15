<?php

namespace App\Console\Commands;

use App\Models\Appointment;
use App\Models\Salon;
use App\Models\User;
use App\Models\WaitEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CloseSalonDay extends Command
{
    protected $signature = 'salon:close-day {--history= : E-mail administratora salonu do jednorazowego uzupełnienia historii}';

    protected $description = 'Zamknij zakończone dni według czasu polskiego';

    public function handle(): int
    {
        $today = today('Europe/Warsaw')->toDateString();
        $email = $this->option('history');
        $salons = Salon::query();
        if ($email !== null) {
            $admin = User::where('email', $email)->sole();
            if (! $admin->isAdmin() || ! $admin->salon_id) {
                $this->error('Brak administratora przypisanego do salonu.');

                return self::FAILURE;
            }
            $salons->whereKey($admin->salon_id);
        }
        $count = 0;
        foreach ($salons->cursor() as $salon) {
            DB::transaction(function () use ($salon, $today, $email, &$count) {
                $visits = Appointment::where('salon_id', $salon->id)
                    ->whereIn('status', ['planned', 'confirmed'])
                    ->when($email === null, fn ($q) => $q->where('starts_at', '>=', $salon->close_from.' 00:00:00'))
                    ->where('starts_at', '<', $today.' 00:00:00');
                $visits->lockForUpdate()->chunkById(100, function ($batch) use (&$count) {
                    $ids = $batch->modelKeys();
                    DB::table('sms_jobs')->whereIn('appointment_id', $ids)->where('status', 'pending')->update(['status' => 'cancelled']);
                    $count += Appointment::whereKey($ids)->update(['status' => 'completed']);
                    WaitEntry::whereIn('appointment_id', $ids)->whereIn('state', ['waiting', 'offered'])->update(['state' => 'expired']);
                });
            });
        }
        if ($email !== null) {
            $this->info("Zrealizowane wizyty: {$count}. Uwzględniono dni przed {$today}.");

            return self::SUCCESS;
        }
        WaitEntry::whereIn('state', ['waiting', 'offered'])->where('to_date', '<', $today)->update(['state' => 'expired']);

        return self::SUCCESS;
    }
}
