{{-- On the sign-up card of somebody who's going: when they'll be reminded, and something else for this event. --}}
@php
    use Forumwright\Calendar\Dates\Day;
    use Forumwright\Calendar\Telling\Reminders;
    $only = Reminders::only($event->id, $me);
    $leads = $only ?? Reminders::of($me);
    $real = $o->isWhole() ? array_values(array_filter($leads, fn ($l) => $l >= 1440)) : $leads; // a whole day has no hour to be reminded an hour before
    $many = count($real) > 2; // "a day, an hour and 10 minutes before" would be one span of time
    $names = array_map(fn ($l) => __('calendar::tell.lead_in.'.$l).($many ? __('calendar::tell.each_before') : ''), $real);
    $last = array_pop($names);
@endphp
<details class="cal-remind"><summary><x-fw::icon name="bell" size="17" /><span>{{ $last === null ? __('calendar::tell.wont') : __('calendar::tell.will'.($many ? '_many' : ''), ['when' => $names === [] ? $last : __('calendar::messages.rule.and', ['days' => implode(', ', $names), 'last' => $last])]) }} <u>{{ __('calendar::tell.change') }}</u></span></summary>
    <form method="post" action="{{ route('calendar.remind', ['event' => $event->id, 'day' => Day::text($o->day)]) }}" data-cal-answer>@csrf
        @include('calendar::telling.leads', ['leads' => $leads])
        <p class="cal-muted cal-fine">{{ __('calendar::tell.ten') }} @if ($o->isWhole()){{ __('calendar::tell.whole') }}@endif</p>
        <div class="cal-acts">@if ($only !== null)<button type="submit" class="cal-tl" name="usual" value="1">{{ __('calendar::tell.usual') }}</button>@endif<x-fw::button type="submit" size="small">{{ __('calendar::tell.save_one') }}</x-fw::button></div>
        <p class="cal-muted cal-fine"><a class="cal-tl" href="{{ route('forumwright.settings.notifications') }}">{{ __('calendar::tell.for_all') }}</a></p>
    </form></details>
