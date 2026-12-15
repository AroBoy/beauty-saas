<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SalonSamplesSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new \RuntimeException('Dane testowe są dostępne wyłącznie lokalnie.');
        }

        $salon = User::where('email', 'owner@demo.test')->sole()->salon()->firstOrFail();
        $names = [
            'Alicja Wrzos', 'Marta Lisowska', 'Julia Brzozowa', 'Kamil Wierzbicki',
            'Ewa Słowik', 'Oliwia Dębicka', 'Paweł Malinowski', 'Nadia Zawadzka',
            'Iga Sosnowska', 'Tomasz Orłowski',
        ];
        $services = [
            ['Balayage z tonowaniem', 180, 420],
            ['Refleksy przy twarzy', 75, 190],
            ['Tonowanie włosów', 45, 140],
            ['Keratynowe prostowanie', 150, 450],
            ['Upięcie wieczorowe', 60, 200],
            ['Próbna fryzura ślubna', 90, 280],
            ['Masaż skóry głowy', 15, 45],
            ['Peeling skóry głowy', 30, 80],
            ['Podcięcie grzywki', 15, 35],
            ['Strzyżenie i modelowanie brody', 30, 70],
        ];

        [$clients, $items] = DB::transaction(function () use ($salon, $names, $services) {
            $clients = $items = 0;
            foreach ($names as $name) {
                $client = Client::firstOrCreate([
                    'salon_id' => $salon->id,
                    'email' => Str::slug($name, '.').'@example.test',
                ], ['name' => $name, 'notes' => 'Fikcyjny klient testowy']);
                $clients += (int) $client->wasRecentlyCreated;
            }
            foreach ($services as [$name, $minutes, $price]) {
                $service = Service::firstOrCreate([
                    'salon_id' => $salon->id, 'name' => $name.' (demo)',
                ], ['duration_min' => $minutes, 'price' => $price, 'active' => true]);
                $items += (int) $service->wasRecentlyCreated;
            }
            return [$clients, $items];
        });
        $this->command->info("Dodano klientów: $clients, usług: $items.");
    }
}
