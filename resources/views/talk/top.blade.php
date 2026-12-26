{{-- The event, on top of its discussion. $o, $card --}}
@include('calendar::files')
<div class="calendar cal-ontop-in" style="{{ $categories->color($o->event) }}"><a class="fw-card cal-ontop" href="{{ $o->url() }}">
    <span class="cal-ontop-art">{{ $art->of($o->event, $categories) }}@include('calendar::parts.tile', ['day' => $o->first, 'occurs' => $o])</span>
    <span class="cal-ontop-says"><b dir="auto" @class(['is-off' => $o->isCanceled()])>{{ $o->title() }}</b>@include('calendar::parts.when')</span>
    <span class="cal-ontop-end">@if ($card->people !== [])@include('calendar::going.faces', ['people' => $card->people, 'going' => $card->numbers->going])@endif
        @if ($o->isCanceled())<span class="cal-state is-off"><x-fw::icon name="calendar:ban" size="14" />{{ __('calendar::messages.canceled') }}</span>@elseif ($o->isOn($reader->now))<span class="cal-live"><i></i>{{ __('calendar::messages.now') }}</span>@else @include('calendar::going.state', ['place' => $card->said])@endif</span>
</a>{{ $art->all() }}</div>
