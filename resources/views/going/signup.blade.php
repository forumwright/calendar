{{-- The card on an event's page. $o, $event, $card --}}
@php
    use Forumwright\Calendar\Dates\Day;
    $n = $card->numbers;
    $said = $card->said;
    $state = $said?->state();
    $says = $said?->says(); // the same, but for a host's word: they were added, or taken off
    $me = $reader->user;
    $free = $event->places === null ? null : max(0, $event->places - $n->going);
    $full = $free !== null && ($free === 0 || $n->waiting > 0);
    $repeats = $event->times->count() > 1 || $event->times->first()?->unit !== null;
    $title = match (true) {
        $card->isOver => $said?->comes() ? 'was_there' : 'its_over',
        $says === 'asked' => $card->host === null ? 'hosts_added' : 'host_added',
        $says === 'off_list' => 'taken_off',
        $card->isNews() => 'youre_in',
        $state === 'going' => 'you_go',
        $state === 'waiting' => 'you_wait',
        $state === 'no' => $card->every ? 'you_dont_this' : 'you_dont',
        $full && $card->isOpen => 'its_full',
        $state === 'maybe' => 'you_maybe',
        default => 'ask',
    };
    // One line below it, the one that matters most
    $help = match (true) {
        $card->isOver => null,
        $says === 'asked' => $state === 'waiting' ? __('calendar::going.added_wait', ['number' => $words->number($card->number)]) : __('calendar::going.added_help'),
        $says === 'off_list' => __('calendar::going.taken_off_help').($card->every ? ' '.__('calendar::going.still_every') : ''),
        $state === 'waiting' && $free > 0 && $card->number === 1 => trans_choice('calendar::going.wait_alone', $free),
        $state === 'waiting' => __('calendar::going.wait_help'),
        $card->isNews() => __('calendar::going.in_help'),
        ! $card->isOpen => __('calendar::going.has_closed'),
        $state === 'no' && $card->every => __('calendar::going.still_every'),
        $full && $state === 'going' => $n->waiting > 0 ? trans_choice('calendar::going.some_wait_in', $n->waiting, ['count' => $words->number($n->waiting)]) : null,
        $full && ! $event->waits => __('calendar::going.full_help'),
        $full => $n->waiting > 0 ? trans_choice('calendar::going.some_wait', $n->waiting, ['count' => $words->number($n->waiting)]) : __('calendar::going.nobody_waits'),
        $free !== null => trans_choice('calendar::going.left', $free, ['count' => $words->number($free)]),
        default => __('calendar::going.no_limit'),
    };
    $action = route('calendar.answer', ['event' => $event->id, 'day' => Day::text($o->day)]);
    $comes = $says === 'going' || $says === 'waiting';
@endphp
<section class="fw-card cal-signup" id="cal-signup" aria-labelledby="cal-signup-title">
@if ($o->isCanceled())
    <h2 class="cal-h3" id="cal-signup-title">{{ __('calendar::going.its_off') }}</h2>
    <p class="cal-muted">{{ $said?->answer === \Forumwright\Calendar\Going\Answer::Going ? __('calendar::going.off_help') : __('calendar::going.off_other') }}</p>
    <x-fw::button look="ghost" icon="calendar" :href="route('calendar.index')">{{ __('calendar::going.see_others') }}</x-fw::button>
@elseif ($me === null)
    <h2 class="cal-h3" id="cal-signup-title">{{ $card->isOver ? __('calendar::going.its_over') : __('calendar::going.ask') }}</h2>
    @if (! $card->isOver)
        <p class="cal-muted">{{ trans_choice('calendar::going.guest_help', $n->going, ['count' => $words->number($n->going)]) }}</p>
        <x-fw::button :href="route('register')">{{ __('calendar::going.join') }}</x-fw::button>
        <x-fw::button look="ghost" :href="route('login')">{{ __('calendar::going.sign_in') }}</x-fw::button>
    @endif
@else
    <div class="cal-signup-top"><span class="cal-ring" role="img" aria-label="{{ $event->places === null ? trans_choice('calendar::going.going_label', $n->going, ['count' => $words->number($n->going)]) : __('calendar::going.places_label', ['going' => $words->number($n->going), 'places' => $words->number($event->places)]) }}"><svg viewBox="0 0 82 82" aria-hidden="true"><circle cx="41" cy="41" r="37.5" /><circle cx="41" cy="41" r="37.5" pathLength="100" stroke-dasharray="{{ $event->places === null ? ($n->going > 0 ? 100 : 0) : min(100, (int) round($n->going / max(1, $event->places) * 100)) }} 100" /></svg><b>{{ $words->number($n->going) }}</b><small>{{ $event->places === null ? mb_strtolower(__('calendar::going.going')) : __('calendar::going.of', ['count' => $words->number($event->places)]) }}</small></span>
        <div><h2 class="cal-h3" id="cal-signup-title" tabindex="-1">{{ __('calendar::going.'.$title, ['number' => $words->number($card->number), 'name' => $card->host]) }}</h2>
            @if ($help !== null || $n->maybe > 0)<p class="cal-muted">{{ $help }}@if ($n->maybe > 0 && ! $full && ! in_array($says, ['waiting', 'asked', 'off_list'], true))@if ($help !== null) · @endif{{ trans_choice('calendar::going.maybe_count', $n->maybe, ['count' => $words->number($n->maybe)]) }}@endif</p>@endif</div></div>
    @if ($card->error)<p class="fw-error" role="alert">{{ $card->error }}</p>@endif
    @if ($card->isOver)
        @php $thanks = $event->hosts->reject(fn ($h) => $h->is($me))->values(); @endphp
        @if ($said?->comes() && $thanks->isNotEmpty())
            @if (\Illuminate\Support\Facades\DB::table('forumwright_calendar_thanks')->where('event_id', $event->id)->where('day', Day::text($o->day))->where('user_id', $me->id)->exists())<p class="cal-hint is-soft"><x-fw::icon name="heart" size="18" /><span>{{ __('calendar::tell.thanked') }}</span></p>
            @else<form method="post" action="{{ route('calendar.thank', ['event' => $event->id, 'day' => Day::text($o->day)]) }}" data-cal-answer>@csrf<x-fw::button type="submit" look="ghost" icon="heart" data-cal-key="thank">{{ $thanks->count() > 2 ? __('calendar::tell.thank_some') : __('calendar::tell.thank', ['names' => $thanks->count() === 1 ? $thanks[0]->display_name : __('calendar::messages.rule.and', ['days' => $thanks[0]->display_name, 'last' => $thanks[1]->display_name])]) }}</x-fw::button></form>@endif
        @endif
    @elseif (! $card->maySign && $said === null)
        <p class="cal-hint"><x-fw::icon name="info" size="19" /><span>@if (! $me->hasVerifiedEmail()){{ __('calendar::going.confirm_first') }}@elseif ($event->signup_for === 'hosts'){{ __('calendar::going.only_added') }}@else{{ __('calendar::going.only_some') }}@endif</span></p>
    @else
        @include('calendar::going.answers')
        @if ($repeats && $comes && $card->isOpen)
            <form method="post" action="{{ $action }}" class="cal-seg is-even" role="group" aria-label="{{ __('calendar::going.which') }}" data-cal-answer>@csrf
                <button type="submit" name="every" value="0" data-cal-key="one" aria-pressed="{{ $card->every ? 'false' : 'true' }}">{{ __('calendar::going.just_this') }}</button><button type="submit" name="every" value="1" data-cal-key="every" aria-pressed="{{ $card->every ? 'true' : 'false' }}">{{ ($rule = $o->time->when()->rule) === null ? __('calendar::going.every') : $words->rule($rule, $o->time->first_on) }}</button></form>
        @elseif ($card->every && $state === 'no')
            <form method="post" action="{{ $action }}" data-cal-answer>@csrf<button type="submit" class="cal-tl" name="every" value="0" data-cal-key="one">{{ __('calendar::going.stop_every') }}</button></form>
        @endif
        @if ($comes && max($event->guests, $said->guests) > 0)
            <form method="post" action="{{ $action }}" class="cal-bring" data-cal-answer>@csrf<input type="hidden" name="answer" value="going">
                <span><b id="cal-bring">{{ __('calendar::going.bringing') }}</b><small>{{ __('calendar::going.bringing_'.($event->places === null ? 'help' : 'limit')) }}</small></span>
                <span class="cal-step" role="group" aria-labelledby="cal-bring"><button type="submit" name="guests" value="{{ max(0, $said->guests - 1) }}" data-cal-key="fewer" aria-label="{{ __('calendar::going.fewer') }}" @disabled($said->guests === 0)>–</button><b>{{ $words->number($said->guests) }}</b><button type="submit" name="guests" value="{{ $said->guests + 1 }}" data-cal-key="more" aria-label="{{ __('calendar::going.more') }}" @disabled($said->guests >= $event->guests || ! $card->isOpen)>+</button></span></form>
        @endif
        @if ($says === 'going')@include('calendar::telling.line')@endif
        @if ($card->isOpen && $event->closes !== null)<p class="cal-muted cal-closes">{{ __('calendar::going.closes', ['when' => $words->moment($card->closes)]) }}</p>@endif
    @endif
@endif
</section>
@if (! $o->isCanceled())
<section class="fw-card cal-coming" aria-labelledby="cal-coming-title">
    <div class="cal-coming-top"><h2 class="cal-h3" id="cal-coming-title">{{ __('calendar::going.'.($card->isOver ? 'who_was' : 'who')) }}</h2>
        @if ($card->names && ($n->going > 0 || $n->waiting > 0 || $n->maybe > 0 || $mayChange))<a class="cal-tl" href="{{ route('calendar.people', ['event' => $event->id, 'day' => Day::text($o->day)]) }}" data-cal-open="cal-people">{{ __('calendar::going.see_all') }}</a>@endif</div>
    @if (! $card->names)<p class="cal-muted">{{ $me === null ? trans_choice('calendar::going.guest_names', $n->going, ['count' => $words->number($n->going)]) : ($n->going === 0 ? __('calendar::going.nobody_was') : trans_choice('calendar::going.only_number', $n->going, ['count' => $words->number($n->going)])) }}</p>
    @elseif ($card->people === [])<p class="cal-muted">{{ __('calendar::going.nobody'.($card->isOver ? '_was' : '')) }}</p>
    @else<ul>@foreach ($card->people as $p)<li><a href="{{ $p->user->profileUrl() }}"><x-fw::avatar :member="$p->user" size="36" alt="" /><b>{{ $p->user->display_name }}</b></a>@if ($p->asked)<small>{{ __('calendar::going.not_yet') }}</small>@elseif ($p->user->is($me))<span class="cal-chip">{{ __('calendar::going.you') }}</span>@elseif ($p->justMovedUp())<span class="cal-chip is-new">{{ __('calendar::going.just_up') }}</span>@endif @if ($p->guests > 0)<small>+{{ $words->number($p->guests) }}</small>@endif</li>@endforeach</ul>@endif
    @if ($card->waiting !== [])<h3>{{ __('calendar::going.list') }}</h3><ol>@foreach ($card->waiting as $i => $p)<li><em>{{ $words->number($i + 1) }}</em>@if ($p->hidden)<span class="cal-muted">{{ __('calendar::going.somebody') }}</span>@else<a href="{{ $p->user->profileUrl() }}"><x-fw::avatar :member="$p->user" size="30" alt="" /><span>{{ $p->user->display_name }}</span></a>@endif@if ($p->asked && ! $p->hidden && ! $p->user->is($me))<small>{{ __('calendar::going.not_yet') }}</small>@endif @if ($p->user->is($me))<span class="cal-chip">{{ __('calendar::going.you') }}</span>@endif @if ($p->guests > 0)<small>+{{ $words->number($p->guests) }}</small>@endif</li>@endforeach</ol>@endif
</section>
@endif
