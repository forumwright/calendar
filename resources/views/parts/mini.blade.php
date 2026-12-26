{{-- A small month, darker where more is on. $of: its first day; $pick: the chosen one, or null in a year, where the month is one link. $leads: where a day leads, when that's not the calendar. $road: how far there are links --}}
@php
    [$y, $m] = \Forumwright\Calendar\Dates\Day::parts($of);
    $length = \Forumwright\Calendar\Dates\Day::inMonth($y, $m);
    $lead = ($of - $reader->week($of)) + 1;
@endphp
<div class="cal-mini">
    @if ($pick === null)
        @php $n = $months[substr(\Forumwright\Calendar\Dates\Day::text($of), 0, 7)] ?? 0; @endphp
        <a class="cal-mini-top" {{ $road->link($spot->to('month', $of)) }} data-cal aria-label="{{ trans_choice('calendar::messages.month_events', $n, ['month' => $words->day($of, 'MMMMy'), 'count' => $words->number($n)]) }}"><b>{{ $words->day($of, 'MMMM') }}</b><small data-w="{{ $words->number($n) }}"></small></a>
    @endif
    <div class="cal-mini-days" @if ($pick === null) aria-hidden="true" @endif>
        @for ($i = 0; $i < 7; $i++)<small aria-hidden="true">{{ $words->day($reader->week($of) + $i, 'EEEEE') }}</small>@endfor
        @for ($d = $of; $d < $of + $length; $d++)
            @php $h = min(100, ($heat[$d] ?? 0) * $step = max(12, min(34, (int) (100 / max(3, max([0, ...$heat])))))); @endphp
            @if ($pick === null)<span @class(['is-now' => $d === $reader->today]) style="--h: {{ $h }}%@if ($d === $of); grid-column-start: {{ $lead }}@endif">{{ $words->day($d, 'd') }}</span>
            @else<a @class(['is-now' => $d === $reader->today, 'is-picked' => $d === $pick]) style="--h: {{ $h }}%@if ($d === $of); grid-column-start: {{ $lead }}@endif" {{ isset($leads) ? $leads($d) : $road->link($spot->to('day', $d)) }} @if (! isset($leads)) data-cal @endif @if ($d === $pick) aria-current="true" @endif aria-label="{{ trans_choice('calendar::messages.day_label', $heat[$d] ?? 0, ['day' => $words->long($d), 'count' => $words->number($heat[$d] ?? 0)]) }}">{{ $words->day($d, 'd') }}</a>
            @endif
        @endfor
    </div>
</div>
