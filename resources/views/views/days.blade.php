{{-- A week or a day on the clock. --}}
@php
    use Forumwright\Calendar\Dates\Day;
    use Forumwright\Calendar\Going\Crowd;
    use Forumwright\Calendar\Look\Column;
    use Forumwright\Calendar\Look\Lanes;
    $isDay = $spot->view === 'day';
    $n = $isDay ? 1 : 7;
    $a = $isDay ? $spot->day : $week;
    $b = $isDay ? $a : max($a, min($picked, $a + 4)); // a phone has room for three days, the chosen one first
    $columns = array_map(fn (int $i) => new Column($dates, $a + $i), range(0, $n - 1));
    // It opens where the day begins to fill, and not at midnight.
    $begins = array_filter(array_merge([], ...array_map(fn (Column $c) => array_map(fn (array $p) => $p[1], $c->placed), $columns)), fn (int $m) => $m >= 360);
    $whole = ['cal-wide' => new Lanes($dates, $a, $n), 'cal-phone' => new Lanes($dates, $b, $isDay ? 1 : 3)];
@endphp
<div class="cal-strip cal-phone" data-cal-swipe>
    @for ($i = 0; $i < 7; $i++)
        @php $d = $week + $i; $all = $byDay[$d] ?? []; @endphp
        <a @class(['is-picked' => $d === $picked, 'is-now' => $d === $reader->today]) {{ $road->link($spot->to('day', $d)) }} data-cal @if (! $isDay) data-cal-pick="{{ Day::text($d) }}" @endif @if ($d === $picked) aria-current="true" @endif aria-label="{{ trans_choice('calendar::messages.day_label', count($all), ['day' => $words->long($d), 'count' => $words->number(count($all))]) }}"><small data-w="{{ $words->day($d, 'EEEEE') }}"></small><b>{{ $words->day($d, 'd') }}</b><span class="cal-dots">@foreach (array_slice($all, 0, 3) as $o)<i style="{{ $categories->color($o->event) }}"></i>@endforeach</span></a>
    @endfor
</div>
<div @class(['cal-with' => $isDay])>
    <div class="cal-table" style="--n: {{ $n }}; --few: {{ $isDay ? 1 : 3 }}">
        <div class="cal-heads"><span></span>
            @foreach ($columns as $c)
                <a @class(['is-now' => $c->day === $reader->today, 'is-far' => $c->day < $b || $c->day > $b + 2]) {{ $road->link($spot->to('day', $c->day)) }} data-cal aria-label="{{ $words->long($c->day) }}" @if ($c->day === $reader->today) aria-current="date" @endif><small data-w="{{ $words->day($c->day, 'EEE') }}"></small><b>{{ $words->day($c->day, 'd') }}</b></a>
            @endforeach
        </div>
        @foreach ($whole as $where => $lanes)
            @if ($lanes->placed !== [])
                @php $long = array_filter($lanes->placed, fn (array $p) => $p[0]->isLong()); $from = $where === 'cal-wide' ? $a : $b; $days = $where === 'cal-wide' ? $n : ($isDay ? 1 : 3); @endphp
                @if ($long !== [])
                    <div class="cal-whole {{ $where }}" style="--rows: {{ max(array_column($long, 3)) + 1 }}"><small>{{ __('calendar::messages.all_day') }}</small>
                        @foreach ($long as [$o, $s, $e, $row])
                            <a @class(['cal-ev is-bar', 'is-mine' => $mine = ! $o->isCanceled() && (($said[Crowd::key($o)] ?? null)?->comes() ?? false), 'is-off' => $o->isCanceled(), 'is-draft' => $o->event->draft, 'is-from' => $o->first < $from, 'is-on' => $o->last > $from + $days - 1]) style="{{ $categories->color($o->event) }}; grid-column: {{ $s + 2 }}/{{ $e + 3 }}; grid-row: {{ $row + 1 }}" href="{{ $o->url() }}" @if ($look = $o->short()) data-cal-short="{{ $look }}" @endif aria-label="{{ $o->title() }}, {{ $words->when($o) }}@if ($mine), {{ __('calendar::going.going') }}@endif"><span dir="auto">{{ $o->title() }}</span>@if ($mine)<x-fw::icon name="check" size="13" class="cal-tick" />@endif</a>
                        @endforeach
                    </div>
                @endif
            @endif
        @endforeach
        <div class="cal-scroll" tabindex="0" role="group" aria-labelledby="cal-title" data-cal-scroll="{{ ($begins === [] ? 1080 : min($begins)) - 36 }}">
            <div class="cal-hours">
                <div class="cal-clock" aria-hidden="true">@for ($h = 1; $h < 24; $h++)<small style="--m: {{ $h * 60 }}">{{ $words->clock($h * 60) }}</small>@endfor @if ($reader->today >= $a && $reader->today < $a + $n)<i data-cal-now="{{ $reader->minute }}" style="--m: {{ $reader->minute }}">{!! preg_replace('/ [AP]M$/', '<span class="cal-wide">$0</span>', e($words->clock($reader->minute))) !!}</i>@endif</div>
                @foreach ($columns as $c)
                    <div @class(['cal-column', 'is-now' => $c->day === $reader->today, 'is-far' => $c->day < $b || $c->day > $b + 2]) @if ($quick) data-cal-free="{{ $c->day }}" data-cal-hours @endif>@if ($c->day === $reader->today)<span class="cal-at" data-cal-now="{{ $reader->minute }}" style="--m: {{ $reader->minute }}"></span>@endif
                        @foreach ($c->placed as [$o, $from, $to, $place, $places])
                            @php $low = $to - $from < 50; $slim = $places > ($isDay ? 2 : 1); $tip = $slim || $to - $from < 75; $moved = $o->moved && ! $o->isCanceled(); $time = $o->isCanceled() ? __('calendar::messages.canceled') : $words->span((int) $o->from, (int) $o->to); $mine = $o->isCanceled() ? null : ($said[Crowd::key($o)] ?? null)?->says(); @endphp
                            <a @class(['cal-block', 'is-mine' => $mine === 'going', 'is-off' => $o->isCanceled(), 'is-draft' => $o->event->draft, 'is-low' => $low, 'is-hour' => $to - $from < 75, 'is-slim' => $slim, 'is-mid' => ! $reader->own && $to - $from < 105]) style="{{ $categories->color($o->event) }}; --m: {{ $from }}; --d: {{ $to - $from }}; --p: {{ $place }}; --of: {{ $places }}; --l: {{ max(1, intdiv((int) (($to - $from) * 52 / 60) - ($slim || (! $reader->own && ! $tip) ? 44 : 27), 17)) }}" href="{{ $o->url() }}" @if ($look = $o->short()) data-cal-short="{{ $look }}" @endif><b dir="auto">{{ $o->title() }}</b> <small>@if ($moved)<em>{{ __('calendar::messages.moved') }}</em> · @endif{{ $time }}</small> @include('calendar::parts.yours', ['brief' => true, 'tip' => $tip]) @if ($o->isOn($reader->now))<span class="cal-pip"></span>@endif<span class="cal-said">, {{ $low ? ($moved ? __('calendar::messages.moved').', ' : '').$time.', ' : '' }}{{ $words->long($o->first) }}@if (! in_array($mine, [null, 'no', 'off_list'], true)), {{ __('calendar::going.'.$mine) }}@endif</span></a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @if ($isDay)
        <aside class="cal-aside cal-wide">
            @include('calendar::parts.mini', ['of' => $one, 'pick' => $spot->day])
            <h3 class="cal-h3">{{ $words->near($spot->day) ?? __('calendar::messages.that_day') }}</h3>
            @forelse ($onPicked as $o)
                @include('calendar::parts.line')
            @empty
                <p class="cal-muted">{{ __('calendar::messages.nothing_day') }}</p>
            @endforelse
            @if ($left > 0)<p class="cal-muted">{{ __('calendar::messages.more', ['count' => $words->number($left)]) }}</p>@endif
        </aside>
    @endif
</div>
<div class="cal-wide cal-below">@include('calendar::parts.zone')@if ($reader->user)<p class="cal-legend"><i aria-hidden="true"></i>{{ __('calendar::going.legend') }}</p>@endif</div>
