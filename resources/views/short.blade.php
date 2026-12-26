{{-- A short look over the calendar. --}}
<div style="{{ $categories->color($o->event) }}">
    <div class="cal-look-art">{{ $art->of($o->event, $categories) }}@include('calendar::parts.tile', ['day' => $o->first, 'occurs' => $o])@if ($o->isOn($reader->now))<span class="cal-live"><i></i>{{ __('calendar::messages.now') }}</span>@endif<button type="button" class="cal-round" data-cal-close aria-label="{{ __('calendar::messages.close') }}"><x-fw::icon name="close" size="20" /></button></div>
    <div class="cal-look-in">
        <h2 class="cal-h2" id="cal-dialog-title" tabindex="-1" dir="auto">{{ $o->title() }}</h2>
        @if ($o->event->draft)<p class="cal-note"><x-fw::icon name="edit" size="18" /><span>{{ __($o->event->asked_at !== null ? 'calendar::make.waits_help' : 'calendar::make.draft_line') }}</span></p>@endif
        @if ($o->isCanceled())<p class="cal-bad"><x-fw::icon name="calendar:ban" size="18" /><span><b>{{ __('calendar::messages.canceled_line') }}</b> {{ $o->why() }}</span></p>@endif
        <p class="cal-fact"><x-fw::icon name="clock" size="18" />@include('calendar::parts.when')</p>
        @if ($o->get('place') !== null || $o->isOnline() || $o->placeComes($reader->now))<p class="cal-fact">@include('calendar::parts.place', ['size' => 18])</p>@endif
        @if ($o->event->group)<p class="cal-fact"><x-fw::icon name="users" size="18" /><span>{{ $o->event->group->name }}</span></p>@endif
        @if ($o->event->line)<p class="cal-muted">{{ $o->event->line }}</p>@endif
        @if ($o->event->signup && ! $o->event->draft && ! $o->isCanceled())
            @php $going = $card->numbers->going; @endphp
            @if ($going > 0 || $o->event->places !== null)<p class="cal-fact">@if ($card->people !== [])@include('calendar::going.faces', ['people' => $card->people, 'size' => 30])@else<x-fw::icon name="users" size="18" />@endif<span>{{ $words->crowd($card->people, $going) }}@if ($o->event->places !== null)<small>{{ __('calendar::going.places', ['going' => $words->number($going), 'places' => $words->number($o->event->places)]) }}</small>@endif</span></p>@endif
            @if (! $card->isOver && $card->said?->by !== null)<p class="cal-fact"><x-fw::icon name="info" size="18" /><span><b>{{ $card->said->isTakenOff() ? __('calendar::going.taken_off') : ($card->host === null ? __('calendar::going.hosts_added') : __('calendar::going.host_added', ['name' => $card->host])) }}</b></span></p>@endif
            @if ($card->error)<p class="fw-error" role="alert">{{ $card->error }}</p>@endif
            @if ($reader->user === null && ! $card->isOver)<x-fw::button :href="route('register')">{{ __('calendar::going.join_short') }}</x-fw::button>
            @elseif (! $card->isOver && ($card->maySign || $card->said !== null))@include('calendar::going.answers', ['short' => true])@endif
        @endif
        <a class="cal-go" href="{{ $o->url() }}">{{ __('calendar::messages.open') }}<x-fw::icon name="arrow-right" size="17" /></a>
    </div>
    {{ $art->all() }}
</div>
