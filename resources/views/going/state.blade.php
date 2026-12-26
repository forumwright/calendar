{{-- What the reader said about it. $place, and $icon: only the sign, as in a month --}}
@php $state = ($place ?? null)?->says(); $sign = ['going' => 'check', 'waiting' => 'calendar:hourglass', 'maybe' => 'help', 'asked' => 'help', 'no' => 'close', 'off_list' => 'close'][$state] ?? null; @endphp
@if ($sign !== null)<span class="cal-state is-{{ $state }}"><x-fw::icon :name="$sign" size="14" /><span>{{ __('calendar::going.'.$state) }}</span></span>@endif
