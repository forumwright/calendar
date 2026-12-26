<p class="cal-muted cal-year-help">{{ __('calendar::messages.year_help') }}</p>
<div class="cal-year">
    @for ($i = 1; $i <= 12; $i++)
        @include('calendar::parts.mini', ['of' => \Forumwright\Calendar\Dates\Day::make($year, $i, 1), 'pick' => null])
    @endfor
</div>
