<x-app-layout>
<div class="crm-wrap">
    <x-status />
    <section class="crm-box">
        <h1>Lista rezerwowa</h1>
        <p>Jedno aktywne zgłoszenie na klienta. Aby przyspieszyć istniejącą wizytę, zaznacz tę opcję w kalendarzu.</p>
        <div class="flex flex-wrap gap-3"><a href="{{ route('appointments.index') }}">Kalendarz</a><a href="{{ route('wait.index') }}">Aktywne</a><a href="?history=1">Wszystkie zgłoszenia</a></div>
        @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
        <details @if(request('client') || $errors->any()) open @endif>
            <summary class="cursor-pointer font-semibold">+ Dodaj osobę bez terminu</summary>
            <form class="grid gap-3 mt-4 sm:grid-cols-2" method="POST" action="{{ route('wait.store') }}">
                @csrf
                @foreach(['client_id'=>['Klient',$clients],'service_id'=>['Usługa',$services],'worker_id'=>['Pracownik',$workers]] as $key=>[$label,$items])
                    <label>{{ $label }}<select name="{{ $key }}" class="block w-full" @required($key!=='worker_id')>
                        <option value="">{{ $key==='worker_id'?'Dowolny':'Wybierz' }}</option>
                        @foreach($items as $item)<option value="{{ $item->id }}" @selected(old($key,$key==='client_id'?request('client'):null)==$item->id)>{{ $item->name }} {{ $item->phone ?? '' }}</option>@endforeach
                    </select></label>
                @endforeach
                <label>Priorytet<select class="block w-full" name="priority">@foreach(\App\Models\WaitEntry::PRIORITIES as $key=>$label)<option value="{{ $key }}" @selected(old('priority')==$key)>{{ $label }}</option>@endforeach</select></label>
                @foreach(['from_date'=>['Od',today('Europe/Warsaw')],'to_date'=>['Do',today('Europe/Warsaw')->addMonth()]] as $key=>[$label,$day])
                    <label>{{ $label }}<input class="block w-full" type="date" name="{{ $key }}" required value="{{ old($key,$day->toDateString()) }}"></label>
                @endforeach
                @foreach(['earliest'=>['Najwcześniejszy początek','08:00'],'latest'=>['Najpóźniejszy koniec','20:00']] as $key=>[$label,$time])
                    <label>{{ $label }}<input class="block w-full" type="time" name="{{ $key }}" required value="{{ old($key,$time) }}"></label>
                @endforeach
                <div class="flex flex-wrap gap-3 sm:col-span-2">
                    @foreach(['Pn','Wt','Śr','Cz','Pt','So','Nd'] as $day)
                        <label><input type="checkbox" name="days[]" value="{{ $loop->iteration }}" @checked(in_array($loop->iteration,old('days',range(1,7))))> {{ $day }}</label>
                    @endforeach
                </div>
                <label>Uwagi<input class="block w-full" name="notes" maxlength="1000" value="{{ old('notes') }}"></label>
                <button class="crm-btn self-end">Dodaj do listy</button>
            </form>
        </details>
    </section>
    @forelse($entries as $entry)
        <article class="crm-box">
            <h2><a href="{{ route('clients.card',$entry->client_id) }}">{{ $entry->client->name }}</a> · {{ $entry->client->phone }}</h2>
            <p>{{ $entry::STATES[$entry->state] }} · {{ $entry::PRIORITIES[$entry->priority] }} · {{ $entry->service->name }} · {{ $entry->worker?->name ?? 'Dowolny pracownik' }}</p>
            <p>{{ $entry->from_date }} – {{ $entry->to_date }} · {{ $entry->earliest }}–{{ $entry->latest }} · {{ collect($entry->days)->map(fn($d)=>['Pn','Wt','Śr','Cz','Pt','So','Nd'][$d-1])->join(', ') }}</p>
            @if($entry->appointment)<p>Obecny termin · {{ $entry->appointment->starts_at->format('d.m.Y H:i') }}</p>@endif
            <p>{{ $entry->notes }}</p>
            @if(in_array($entry->state,['waiting','offered']))
            <form method="POST" action="{{ route('wait.state',$entry) }}">@csrf @method('PATCH')
                <button class="crm-btn" name="state" value="{{ $entry->state==='waiting'?'offered':'waiting' }}">{{ $entry->state==='waiting'?'Oznacz jako zaproponowany':'Przywróć oczekiwanie' }}</button>
                <button class="ml-3" name="state" value="withdrawn">Wycofaj zgłoszenie</button>
            </form>
            @endif
        </article>
    @empty <p>Brak zgłoszeń.</p> @endforelse
    {{ $entries->links() }}
</div>
</x-app-layout>
