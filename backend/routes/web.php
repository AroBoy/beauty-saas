<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AppSettingsController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SalonUserController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\WaitlistController;
use App\Http\Controllers\WorkerController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'tenant', 'verified'])->group(function () {
    Route::patch('settings/features', [CrmController::class, 'settings'])->middleware('admin')->name('features.update');
    Route::get('clients/{id}/card', [CrmController::class, 'show'])->name('clients.card');
    Route::post('clients/{id}/entries', [CrmController::class, 'entry'])->name('clients.entry');
    Route::patch('clients/{id}/discount', [CrmController::class, 'discount'])->name('clients.discount');
    Route::get('waitlist', [WaitlistController::class, 'index'])->name('wait.index');
    Route::post('waitlist', [WaitlistController::class, 'store'])->name('wait.store');
    Route::patch('waitlist/{id}', [WaitlistController::class, 'state'])->name('wait.state');
    Route::get('waitlist/suggestions', [WaitlistController::class, 'suggestions'])->name('wait.suggestions');
    Route::post('waitlist/{id}/book', [WaitlistController::class, 'book'])->name('wait.book');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::resource('workers', WorkerController::class)->except('show');
    Route::get('clients/search', [ClientController::class, 'search'])->name('clients.search');
    Route::get('clients/{client}/avatar', [ClientController::class, 'avatar'])->whereNumber('client')->name('clients.avatar');
    Route::resource('clients', ClientController::class)->except('show');
    Route::get('clients/{client}', [ClientController::class, 'show'])
        ->whereNumber('client')
        ->name('clients.show');
    Route::resource('services', ServiceController::class)->except('show');
    Route::get('appointments/resources', [AppointmentController::class, 'resources'])->name('appointments.resources');
    Route::get('appointments/feed', [AppointmentController::class, 'events'])->name('appointments.feed');
    Route::patch('appointments/{appointment}/move', [AppointmentController::class, 'move'])->name('appointments.move');
    // Fallback gdy klient wyśle PUT /appointments bez /{id} ale z appointment_id w payloadzie.
    Route::put('appointments', function (\App\Http\Requests\AppointmentRequest $request) {
        $id = $request->input('appointment_id');
        abort_unless($id, 400, 'Brak appointment_id');
        $appointment = \App\Models\Appointment::query()->whereKey($id)->firstOrFail();

        return app(AppointmentController::class)->update($request, $appointment);
    })->name('appointments.update.fallback');
    Route::resource('appointments', AppointmentController::class)
        ->except('show')
        ->whereNumber('appointment');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware('admin')->group(function () {
        Route::resource('users', SalonUserController::class)->except('show');
        Route::get('/settings', [AppSettingsController::class, 'edit'])->name('settings.edit');
        Route::patch('/settings', [AppSettingsController::class, 'update'])->name('settings.update');
    });
});

require __DIR__.'/auth.php';
