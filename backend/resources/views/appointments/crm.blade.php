<div class="space-y-2 text-sm">
    @if($prefix==='edit')
    <label>Status wizyty
        <select id="edit-status" class="rounded border-gray-300 ml-2">
            @foreach(\App\Models\Appointment::STATUSES as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
    </label>
    @endif
    <div class="flex items-center gap-3">
        <a id="{{ $prefix }}-card" hidden target="_blank" rel="noopener" class="underline">Karta klienta ↗</a>
        @if(auth()->user()->salon->options()['discounts'])
            <button type="button" class="underline" id="{{ $prefix }}-discount" hidden></button>
        @endif
    </div>
    @if(auth()->user()->salon->options()['waitlist'])
        <label class="block"><input type="checkbox" id="{{ $prefix }}-earlier"> Klient chce wcześniejszy termin</label>
        @if($prefix==='qa')<button id="find-waiting" type="button" class="underline">Znajdź klienta na ten termin</button>@endif
    @endif
</div>
