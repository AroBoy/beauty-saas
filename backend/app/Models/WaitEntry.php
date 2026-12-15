<?php

namespace App\Models;

use App\Models\Concerns\HasSalon;
use Illuminate\Database\Eloquent\Model;

class WaitEntry extends Model
{
    use HasSalon;

    protected $guarded = ['id'];

    protected $casts = ['days' => 'array'];

    public const STATES = ['waiting' => 'Oczekuje', 'offered' => 'Zaproponowano', 'booked' => 'Umówiono', 'withdrawn' => 'Rezygnacja', 'expired' => 'Wygasło'];

    public const PRIORITIES = ['Normalny', 'Wysoki', 'Pilny'];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function worker()
    {
        return $this->belongsTo(Worker::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function appointment()
    {
        return $this->belongsTo(Appointment::class);
    }

    public function scopeActive($query)
    {
        return $query->whereIn('state', ['waiting', 'offered'])->where('to_date', '>=', today('Europe/Warsaw')->toDateString());
    }
}
