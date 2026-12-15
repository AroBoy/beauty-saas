<?php

namespace App\Models;

use App\Models\Concerns\HasSalon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Worker extends Model
{
    use HasFactory;
    use HasSalon;

    protected $fillable = [
        'salon_id',
        'user_id',
        'name',
        'active',
        'color_hex',
        'appointment_limit',
    ];

    protected $casts = [
        'active' => 'boolean',
        'appointment_limit' => 'integer',
    ];

    public function salon()
    {
        return $this->belongsTo(Salon::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function schedules()
    {
        return $this->hasMany(WorkerSchedule::class)->orderBy('day_of_week');
    }

    public function timeOffs()
    {
        return $this->hasMany(WorkerTimeOff::class)->orderBy('starts_at');
    }
}
