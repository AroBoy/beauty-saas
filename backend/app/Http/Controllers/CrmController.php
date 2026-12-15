<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientEntry;
use App\Models\Salon;
use App\Models\SmsJob;
use App\Models\WaitEntry;
use Illuminate\Http\Request;

class CrmController extends Controller
{
    public function settings(Request $request)
    {
        $options = $request->validate(['regular' => 'required|integer|min:2|max:10000', 'vip' => 'required|integer|min:1|max:10000000',
            'inactive' => 'required|integer|min:1|max:3650', 'absences' => 'required|integer|min:1|max:1000']);
        foreach (Salon::MODULES as $key => $name) {
            $options[$key] = $request->boolean($key);
        }
        $salon = $request->user()->salon;
        $salon->features = $options;
        $salon->save();

        return back()->with('status', 'Zapisano ustawienia funkcji.');
    }

    private function client(Request $request, int $id): Client
    {
        return $request->user()->salon->clients()->findOrFail($id);
    }

    public function entry(Request $request, int $id)
    {
        $client = $this->client($request, $id);
        $data = $request->validate(['kind' => 'required|in:note,recipe', 'body' => 'required|string|max:5000']);
        abort_if($data['kind'] === 'recipe' && ! $request->user()->salon->options()['recipes'], 403);
        ClientEntry::create($data + ['client_id' => $id, 'user_id' => $request->user()->id]);

        return back()->with('status', 'Zapisano wpis.');
    }

    public function discount(Request $request, int $id)
    {
        abort_unless($request->user()->isAdmin() && $request->user()->salon->options()['discounts'], 403);
        $client = $this->client($request, $id);
        $client->discount = $request->validate(['discount' => 'required|numeric|between:0,100'])['discount'];
        $client->save();

        return back()->with('status', 'Zapisano rabat.');
    }

    public function show(Request $request, int $id)
    {
        $client = $this->client($request, $id);
        $options = $request->user()->salon->options();
        $admin = $request->user()->isAdmin();
        $done = $client->appointments()->where('status', 'completed');
        $count = $done->count();
        $last = $done->max('starts_at');
        $interval = $count > 1 ? round(\Carbon\Carbon::parse($done->min('starts_at'))->diffInDays($last) / ($count - 1), 1) : null;
        $favorite = (clone $done)->selectRaw('worker_id, count(*) as visits')->groupBy('worker_id')->orderByDesc('visits')->first()?->worker?->name;
        $absent = $client->appointments()->where('status', 'no_show')->count();
        $waiting = $options['waitlist'] && WaitEntry::active()->where('client_id', $id)->exists();
        $labels = [];
        if ($options['labels']) {
            if ($count <= 1) {
                $labels[] = 'Nowy klient';
            }
            if ($count >= $options['regular']) {
                $labels[] = 'Stały klient';
            }
            if ((clone $done)->where('starts_at', '>=', now()->subYear())->sum('price_charged') >= $options['vip']) {
                $labels[] = 'VIP';
            }
            if ($last && $last < now()->subDays($options['inactive'])->toDateTimeString()) {
                $labels[] = 'Nieaktywny';
            }
            if ($client->appointments()->where('status', 'no_show')->where('starts_at', '>=', now()->subMonths(6))->count() >= $options['absences']) {
                $labels[] = 'Częste nieobecności';
            }
        }
        if ($waiting) {
            $labels[] = 'Lista rezerwowa';
        }
        $visits = $client->appointments()->with('worker', 'service')->latest('starts_at')->paginate(25);
        $entries = ClientEntry::where('client_id', $id)->with('user')->latest()->get()->groupBy('kind');
        $sms = SmsJob::whereIn('appointment_id', $client->appointments()->select('id'))->latest('send_at')->paginate(20, ['*'], 'sms');
        $total = $admin ? $done->sum('price_charged') : null;
        $avg = $admin ? $done->avg('price_charged') : null;

        return view('clients.card', compact('client', 'options', 'admin', 'count', 'last', 'interval', 'favorite', 'absent', 'waiting', 'labels', 'visits', 'entries', 'sms', 'total', 'avg'));
    }
}
