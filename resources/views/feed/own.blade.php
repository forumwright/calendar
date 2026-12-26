{{-- One date, for the calendar somebody has already. Google and Outlook get it from the browser, and only when somebody asks for it. --}}
@php
    use Forumwright\Calendar\Dates\Day;
    $open = $placeOpen ? $place : $o->get('area');
    $about = trim(($event->line ? $event->line."\n\n" : '').($link !== null && $linkOpen ? __('calendar::feed.link', ['url' => $link])."\n\n" : '').$o->url());
    $google = $o->isWhole() ? str_replace('-', '', Day::text($o->first).'/'.Day::text($o->last + 1)) : gmdate('Ymd\THis\Z', $o->start).'/'.gmdate('Ymd\THis\Z', $o->end);
    $outlook = $o->isWhole() ? ['startdt' => Day::text($o->first), 'enddt' => Day::text($o->last + 1), 'allday' => 'true'] : ['startdt' => gmdate('Y-m-d\TH:i:s\Z', $o->start), 'enddt' => gmdate('Y-m-d\TH:i:s\Z', $o->end)];
    $to = fn (string $url, array $with): string => $url.http_build_query(array_filter($with, fn ($v) => $v !== null && $v !== ''), '', '&', PHP_QUERY_RFC3986);
    $file = route('calendar.ics', ['event' => $event->id, 'day' => Day::text($o->day)]);
@endphp
<section class="fw-card cal-own" aria-labelledby="cal-own-title">
    <h2 class="cal-h3" id="cal-own-title">{{ __('calendar::feed.own') }}</h2>
    <div class="cal-sub-to">
        <x-fw::button look="ghost" :href="$file">{{ __('calendar::feed.apple') }}</x-fw::button>
        <x-fw::button look="ghost" :href="$to('https://calendar.google.com/calendar/render?', ['action' => 'TEMPLATE', 'text' => $o->title(), 'dates' => $google, 'details' => $about, 'location' => $open])" target="_blank" rel="noopener noreferrer">{{ __('calendar::feed.google') }}</x-fw::button>
        <x-fw::button look="ghost" :href="$to('https://outlook.live.com/calendar/0/deeplink/compose?', ['path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $o->title(), 'body' => $about, 'location' => $open] + $outlook)" target="_blank" rel="noopener noreferrer">{{ __('calendar::feed.outlook') }}</x-fw::button>
    </div>
    <p class="cal-muted"><a class="cal-tl" href="{{ $file }}">{{ __('calendar::feed.save') }}</a>. {{ __('calendar::feed.or') }} <a class="cal-tl" href="{{ route('calendar.subscribe') }}" data-cal-box>{{ __('calendar::feed.subscribe') }}</a></p>
</section>
