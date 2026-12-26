@php
    use Forumwright\Calendar\Dates\Day;
    use Forumwright\Calendar\Going\Crowd;
    use Forumwright\Calendar\Look\Lanes;
    $bars = [];
@endphp
<div class="cal-month" data-cal-swipe>
    <div class="cal-names" aria-hidden="true">@for ($i = 0; $i < 7; $i++)<span><span class="cal-wide">{{ $words->day($first + $i, 'EEE') }}</span><span class="cal-phone">{{ $words->day($first + $i, 'EEEEE') }}</span></span>@endfor</div>
    @for ($w = 0; $w < $weeks; $w++)
        @php
            $a = $first + $w * 7;
            $lanes = new Lanes($dates, $a, 7, 4);
            $by = [];
            foreach ($lanes->placed as $p) { $by[$p[1]][] = $p; }
        @endphp
        <div class="cal-week cal-wide" style="--k: {{ max(3, $lanes->rows) }}">
            @for ($i = 0; $i < 7; $i++)
                @php $d = $a + $i; @endphp
                <div @class(['cal-day', 'is-dim' => $d < $one || $d > $last, 'is-now' => $d === $reader->today, 'is-past' => $d < $reader->today]) style="grid-column: {{ $i + 1 }}" @if ($quick) data-cal-free="{{ $d }}" @endif><a class="cal-num" {{ $road->link($spot->to('day', $d)) }} data-cal @if ($d === $reader->today) aria-current="date" @endif aria-label="{{ $words->long($d) }}">{{ $words->day($d, 'd') }}</a></div>
                @foreach ($by[$i] ?? [] as [$o, $s, $e, $row])
                    @php $mine = $o->isCanceled() ? null : ($said[Crowd::key($o)] ?? null)?->says(); @endphp
                    <a @class(['cal-ev', 'is-bar' => $o->isLong(), 'is-mine' => $mine === 'going', 'is-off' => $o->isCanceled(), 'is-draft' => $o->event->draft, 'is-from' => $o->first < $a, 'is-on' => $o->shownUntil() > $a + 6]) style="{{ $categories->color($o->event) }}; grid-column: {{ $s + 1 }}/{{ $e + 2 }}; grid-row: {{ $row + 2 }}" href="{{ $o->url() }}" @if ($look = $o->short()) data-cal-short="{{ $look }}" @endif aria-label="{{ $o->isLong() ? '' : $words->clock((int) $o->from).' ' }}{{ $o->title() }}, {{ $words->when($o) }}@if ($o->isCanceled()), {{ __('calendar::messages.canceled') }}@endif @if (! in_array($mine, [null, 'no', 'off_list'], true)), {{ __('calendar::going.'.$mine) }}@endif">@if (! $o->isLong())<i></i><time datetime="{{ gmdate('Y-m-d\TH:i\Z', $o->start) }}">{{ $words->clock((int) $o->from) }}</time> @endif<span dir="auto">{{ $o->title() }}</span>@if ($o->event->group_id !== null)<x-fw::icon :name="$groups->get($o->event->group_id)?->isPrivate() ? 'lock' : 'users'" size="12" />@endif @if ($mine === 'going' || $mine === 'waiting')<x-fw::icon :name="$mine === 'going' ? 'check' : 'calendar:hourglass'" size="13" class="cal-tick" />@endif @include('calendar::parts.yours', ['tip' => true])</a>
                @endforeach
                @if ($n = $lanes->more[$i] ?? 0)<a class="cal-more" style="grid-column: {{ $i + 1 }}" {{ $road->link($spot->to('day', $d)) }} data-cal-all="{{ Day::text($d) }}" aria-label="{{ __('calendar::messages.more_label', ['day' => $words->long($d), 'count' => $words->number($n)]) }}">{{ __('calendar::messages.more', ['count' => $words->number($n)]) }}</a>@endif
            @endfor
        </div>
        {{-- On a phone the whole month fits: lines for what lasts, dots for the rest, and the chosen day's events below. --}}
        <div class="cal-week is-small cal-phone">
            @for ($i = 0; $i < 7; $i++)
                @php
                    $d = $a + $i;
                    $all = $byDay[$d] ?? [];
                    $dots = array_filter($all, fn ($o) => ! $o->isLong());
                @endphp
                <a @class(['cal-small', 'is-dim' => $d < $one || $d > $last, 'is-now' => $d === $reader->today, 'is-picked' => $d === $picked]) {{ $road->link($spot->to('day', $d)) }} data-cal data-cal-pick="{{ Day::text($d) }}" @if ($d === $picked) aria-current="true" @endif aria-label="{{ trans_choice('calendar::messages.day_label', count($all), ['day' => $words->long($d), 'count' => $words->number(count($all))]) }}"><b>{{ $words->day($d, 'd') }}</b>
                    <span class="cal-lines">@foreach (array_slice(array_filter($all, fn ($o) => $o->isLong()), 0, 2) as $o)<u @class(['is-from' => $o->first < $d, 'is-on' => $o->last > $d]) style="{{ $categories->color($o->event) }}"></u>@endforeach</span>
                    <span class="cal-dots">@foreach (array_slice($dots, 0, 3) as $o)<i @class(['is-off' => $o->isCanceled()]) style="{{ $categories->color($o->event) }}"></i>@endforeach @if (count($dots) > 3)<em>+</em>@endif</span></a>
            @endfor
        </div>
    @endfor
</div>
@if ($empty)<p class="cal-first"><x-fw::icon name="calendar" size="26" /><span><b>{{ __('calendar::messages.first_none', ['month' => $words->day($one, 'MMMM')]) }}</b>@if ($quick) <span class="cal-wide">{{ __('calendar::messages.first_click') }}</span><span class="cal-phone">{{ __('calendar::messages.first_tap') }}</span>@endif</span></p>@endif
<div class="cal-wide cal-below">@include('calendar::parts.zone')@if ($reader->user)<p class="cal-legend"><i aria-hidden="true"></i>{{ __('calendar::going.legend') }}</p>@endif</div>
