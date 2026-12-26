<x-filament-panels::page>
<div class="cala">
    <x-forumwright::admin.hero :hero="$hero" />
    @include('calendar::admin.style')
    @php $switch = function (string $key, string $name, string $says = '') use ($set) { return view('calendar::admin.switch', ['key' => $key, 'name' => $name, 'says' => $says, 'on' => (bool) $set[$key]]); }; @endphp
    <section class="cala-card"><h3 class="cala-head">How it looks</h3><div class="cala-form">
        <div><span class="cala-lab" id="cala-week">A week begins on</span><div class="cala-seg is-short" role="radiogroup" aria-labelledby="cala-week">@foreach ([0 => 'Sunday', 1 => 'Monday', 6 => 'Saturday'] as $day => $name)<button type="button" role="radio" aria-checked="{{ (int) $set['week'] === $day ? 'true' : 'false' }}" wire:click="$set('set.week', {{ $day }})">{{ $name }}</button>@endforeach</div></div>
        <p>Everything else follows the person looking: their time zone, their language’s way to write times, and the view they used last.</p>
        {{ $switch('menu', 'A link in the menu') }}
    </div></section>
    <section class="cala-card"><h3 class="cala-head">Who sees what</h3><div class="cala-form">
        {{ $switch('guests', 'Guests can open the calendar', 'Never events of private groups.') }}
        <div><span class="cala-lab" id="cala-people">Who’s coming is shown to</span><div class="cala-seg" role="radiogroup" aria-labelledby="cala-people">@foreach (['members' => 'Members', 'going' => 'People who are going', 'hosts' => 'Hosts only'] as $who => $name)<button type="button" role="radio" aria-checked="{{ $set['people'] === $who ? 'true' : 'false' }}" wire:click="$set('set.people', '{{ $who }}')">{{ $name }}</button>@endforeach</div>
            <p class="cala-help">Guests of the site see the number, never the names.</p></div>
        <div><span class="cala-lab" id="cala-who">Who adds events</span>@include('calendar::admin.who', ['value' => $set['add'], 'to' => 'set.add'])</div>
    </div></section>
    <div class="cala-acts"><button type="button" class="cala-btn is-main" wire:click="save" wire:loading.attr="disabled">Save</button></div>
</div>
</x-filament-panels::page>
