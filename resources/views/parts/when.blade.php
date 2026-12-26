{{-- When one event is, in the large line, and small below it where it is when that's another time. $o; $lines: the day and the time below each other.
     A member's own time is known. For everybody else this is the community's and names its place, until the browser puts theirs there (calendar.js). --}}
@php $asks = ! $reader->own && ! $o->isWhole(); $there = $words->there($o, $asks); $in = $asks ? \Forumwright\Calendar\Reader::city($reader->zone) : null; @endphp
<span class="cal-when" @if ($asks) data-cal-when="{{ $o->start }},{{ $o->end }}" data-cal-zone="{{ $reader->zone }}" data-cal-there="{{ $o->when->zone }}" data-cal-span="{{ __('calendar::messages.from_to') }}" data-cal-in="{{ __('calendar::messages.in_city', ['when' => ':when', 'city' => \Forumwright\Calendar\Reader::city((string) $o->when->zone)]) }}" @endif>
@if (! ($lines ?? false) || ($o->isLong() && ! $o->isWhole()))<b>{{ $words->when($o, true) }}@if ($in !== null) <span class="cal-muted">({{ $in }})</span>@endif</b>
@elseif ($o->isWhole())<b>{{ $words->days($o->first, $o->last) }}</b><span>{{ __('calendar::messages.all_day') }}</span>
@else<b>{{ $words->long($o->first) }}</b><time datetime="{{ gmdate('Y-m-d\TH:i\Z', $o->start) }}">{{ $words->span((int) $o->from, (int) $o->to) }}@if ($in !== null) <span class="cal-muted">({{ $in }})</span>@endif</time>@endif
@if ($there !== null)<small @if ($asks && $words->there($o) === null) hidden @endif>{{ $there }}</small>@endif</span>
