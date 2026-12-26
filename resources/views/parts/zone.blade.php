<p class="cal-zone"><x-fw::icon name="globe" size="16" /><span>{{ __($reader->own ? 'calendar::messages.zone_own' : 'calendar::messages.zone_site', ['city' => \Forumwright\Calendar\Reader::city($reader->zone)]) }}
    @if ($reader->user)<a href="{{ route('forumwright.settings.notifications') }}">{{ __('calendar::messages.zone_change') }}</a>
    @elseif (! $reader->own && $spot->view === 'month')<span data-cal-else="{{ $reader->zone }}" hidden>{{ __('calendar::messages.zone_yours') }}</span>@endif</span></p>
