<x-app-layout>
<div class="crm-wrap">
    <x-status />
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <header class="crm-box">
        <a href="{{ route('clients.index') }}">← Klienci</a>
        <div class="flex items-center gap-4">
            @if($client->avatar_url)
                <img src="{{ $client->avatar_url }}" alt="Zdjęcie profilowe" class="h-20 w-20 rounded-full object-cover">
            @endif
            <div>
                <h1>{{ $client->name }}</h1>
                <p>{{ $client->phone }} · {{ $client->email }}</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">@foreach($labels as $label)<span class="crm-tag">{{ $label }}</span>@endforeach</div>
        <div class="flex flex-wrap gap-3">
            <a class="crm-btn" href="{{ route('clients.edit',$client) }}">Edytuj dane</a>
            @if($options['waitlist'])<a class="crm-btn" href="{{ route('wait.index',['client'=>$client->id]) }}">{{ $waiting?'Zobacz listę':'Dodaj do listy rezerwowej' }}</a>@endif
        </div>
    </header>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['Zrealizowane wizyty'=>$count,'Nieobecności'=>$absent,'Średni odstęp'=>$interval!==null?$interval.' dni':'—','Najczęściej wybierany pracownik'=>$favorite??'—'] as $key=>$value)
            <div class="crm-box">{{ $key }}<h2>{{ $value }}</h2></div>
        @endforeach
    </div>
    <section class="crm-box">
        <p>Ostatnia zrealizowana wizyta · {{ $last ? \Carbon\Carbon::parse($last)->format('d.m.Y') : '—' }}</p>
        @if($admin)
            <p>Wydatki · <b>{{ number_format($total,2,',',' ') }} zł</b> · Średnia z wycenionych wizyt · <b>{{ $avg===null?'—':number_format($avg,2,',',' ').' zł' }}</b></p>
        @endif
        @if($options['discounts'])
            @if($admin)
            <form method="POST" action="{{ route('clients.discount',$client) }}">@csrf @method('PATCH')
                <label>Rabat indywidualny (%) <input name="discount" type="number" min="0" max="100" step=".01" required value="{{ $client->discount }}"></label>
                <button class="crm-btn">Zapisz rabat</button>
            </form>
            @else <p>Rabat indywidualny · {{ $client->discount }}%</p> @endif
        @endif
    </section>
    <section class="crm-box" x-data="{tab:'{{ request()->has('sms')?'sms':'visits' }}'}">
        <nav class="flex flex-wrap gap-2">
        @foreach(['visits'=>'Wizyty','note'=>'Notatki','recipe'=>'Receptury','sms'=>'SMS','consents'=>'Zgody'] as $key=>$title)
            @continue($key==='recipe' && !$options['recipes'])
            <button class="crm-tag" :aria-pressed="tab==='{{ $key }}'" @click="tab='{{ $key }}'">{{ $title }}</button>
        @endforeach
        </nav>
        <div x-show="tab==='visits'">
            @forelse($visits as $a)
                <div class="crm-row">
                <a href="{{ route('appointments.edit',$a) }}">{{ $a->starts_at->format('d.m.Y H:i') }} · {{ $a->service->name }} · {{ $a->worker->name }}</a>
                {{ \App\Models\Appointment::STATUSES[$a->status] ?? $a->status }}
                @if($admin && $a->status==='completed' && $a->price_charged!==null) · {{ $a->price_charged }} zł @endif
                </div>
            @empty Brak wizyt. @endforelse
            {{ $visits->links() }}
        </div>
        @foreach(['note'=>'Notatka wewnętrzna','recipe'=>'Receptura · produkty, proporcje, czas działania'] as $kind=>$label)
            @continue($kind==='recipe' && !$options['recipes'])
            <div x-show="tab==='{{ $kind }}'">
                @if($kind==='note')<p class="whitespace-pre-line">{{ $client->notes }}</p>@endif
                <form method="POST" action="{{ route('clients.entry',$client) }}">@csrf
                    <input type="hidden" name="kind" value="{{ $kind }}">
                    <label>{{ $label }}<textarea class="block w-full my-3" name="body" rows="3" maxlength="5000" required></textarea></label>
                    <button class="crm-btn">Dodaj wpis</button>
                </form>
                @foreach($entries->get($kind,[]) as $item)
                    <article class="crm-row">{{ $item->created_at->format('d.m.Y H:i') }} · {{ $item->user?->name ?? 'Pracownik' }}
                    <p class="whitespace-pre-line">{{ $item->body }}</p></article>
                @endforeach
            </div>
        @endforeach
        <div x-show="tab==='sms'">
            @forelse($sms as $message)
                <div class="crm-row">{{ ($message->sent_at ?? $message->send_at)?->format('d.m.Y H:i') }} · {{ ['pending'=>'Oczekuje','sent'=>'Wysłano','failed'=>'Błąd','cancelled'=>'Anulowano'][$message->status] ?? $message->status }}<p>{{ $message->message_body }}</p></div>
            @empty Brak wiadomości. @endforelse
            {{ $sms->links() }}
        </div>
        <div x-show="tab==='consents'">
            @forelse($client->consents as $consent)<p>{{ $consent->consent_type }} · {{ $consent->granted_at?->format('d.m.Y') }} {{ $consent->revoked_at?'· wycofana':'' }}</p>
            @empty Brak zarejestrowanych zgód. @endforelse
        </div>
    </section>
</div>
</x-app-layout>
