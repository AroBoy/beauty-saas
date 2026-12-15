@foreach($matches as $match)
    @php($entry=$match['entry'])
    @php($slot=$match['slot'])
    <form class="crm-row" action="{{ route('wait.book',$entry) }}" method="POST">
        @csrf
        <input type="hidden" name="worker" value="{{ $worker->id }}">
        <input type="hidden" name="start" value="{{ $slot->format('Y-m-d H:i') }}">
        <input type="hidden" name="slot" value="{{ $slot->format('Y-m-d H:i') }}">
        <input type="hidden" name="minutes" value="{{ $match['duration'] }}">
        <strong>{{ $entry->client->name }} · {{ $entry->client->phone }}</strong>
        <p>{{ $worker->name }} · {{ $slot->format('d.m.Y H:i') }} · {{ $entry->service->name }} · {{ $match['duration'] }} min</p>
        <p>{{ $entry::PRIORITIES[$entry->priority] }} · {{ $entry::STATES[$entry->state] }} · {{ $entry->notes }}</p>
        @if($entry->appointment)<p>Obecny termin · {{ $entry->appointment->starts_at->format('d.m.Y H:i') }}</p>@endif
        <button class="crm-btn mt-2">{{ $entry->appointment?'Przenieś wizytę':'Umów wizytę' }}</button>
    </form>
@endforeach
