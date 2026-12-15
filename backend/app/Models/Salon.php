<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Salon extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'address',
        'phone',
        'email',
        'default_visit_length_min',
        'sms_sender',
        'sms_reminder_hours',
        'opening_time',
        'closing_time',
        'saturday_opening_time',
        'saturday_closing_time',
        'saturday_closed',
        'sunday_opening_time',
        'sunday_closing_time',
        'sunday_closed',
    ];

    public const MODULES = ['waitlist' => 'Lista rezerwowa', 'labels' => 'Automatyczne oznaczenia', 'recipes' => 'Receptury i produkty', 'discounts' => 'Rabaty indywidualne'];

    public function options(): array
    {
        return ($this->features ?? []) + ['waitlist' => false, 'labels' => true, 'recipes' => true, 'discounts' => true,
            'regular' => 5, 'vip' => 3000, 'inactive' => 90, 'absences' => 2];
    }

    protected $casts = [
        'features' => 'array',
        'default_visit_length_min' => 'integer',
        'sms_reminder_hours' => 'integer',
        'saturday_closed' => 'boolean',
        'sunday_closed' => 'boolean',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function workers()
    {
        return $this->hasMany(Worker::class);
    }

    public function clients()
    {
        return $this->hasMany(Client::class);
    }

    public function services()
    {
        return $this->hasMany(Service::class);
    }
}
