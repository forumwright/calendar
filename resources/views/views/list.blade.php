<div class="cal-list">
    @if ($onNow !== [])
        <section><div class="cal-list-day"><span class="cal-live"><i></i></span><h3>{{ __('calendar::messages.now_short') }}</h3></div>
            <div class="cal-list-in">@foreach ($onNow as $o)@include('calendar::parts.row')@endforeach</div></section>
    @endif
    @foreach ($days as $d => $dates)
        <section><div @class(['cal-list-day', 'is-now' => $d === $reader->today])><b aria-hidden="true">{{ $words->day($d, 'd') }}</b><h3 aria-label="{{ $words->long($d) }}">{{ $words->near($d) ?? $words->day($d, 'EEEE') }}<small>{{ $words->day($d, 'MMMM') }}</small></h3></div>
            <div class="cal-list-in">@foreach ($dates as $o)@include('calendar::parts.row')@endforeach</div></section>
    @endforeach
    @if ($onNow === [] && $days === [])
        <div class="fw-card cal-nothing"><x-fw::icon :name="$spot->search === '' ? 'calendar' : 'search'" size="34" /><h3>{{ $spot->search === '' ? __($spot->only === 'mine' ? 'calendar::going.nothing_mine' : 'calendar::messages.nothing_list') : __('calendar::messages.nothing_found', ['words' => $spot->search]) }}</h3><p>{{ $spot->search === '' ? __($spot->only === 'mine' ? 'calendar::going.nothing_mine_help' : 'calendar::messages.nothing_list_help') : __('calendar::messages.nothing_found_help') }}</p></div>
    @endif
    @if ($further && $road->leads($further))<p class="cal-further"><a class="fw-btn fw-btn-ghost" {{ $road->link($further) }} data-cal>{{ __('calendar::messages.show_more') }}</a></p>@endif
    @include('calendar::parts.zone')
</div>
