{{-- For whoever may change it: its hosts, whoever runs its group, and the team. --}}
@php
    $day = \Forumwright\Calendar\Dates\Day::text($o->day);
    $others = $event->hosts->reject(fn ($h) => $h->is($reader->user))->pluck('display_name')->values();
    $several = $event->times->count() > 1 || $event->times->first()?->unit !== null;
    $on = $words->day($o->first, 'MMMMd');
@endphp
@if ($event->needs_host_at !== null && $event->hosts->isEmpty())<div class="cal-hint"><x-fw::icon name="warning" size="20" /><span>{{ __('calendar::make.needs_host') }}</span></div>@endif
@if ($since)<div class="cal-hint cal-since"><x-fw::icon name="help" size="20" /><span><b>{{ __('calendar::make.since_yes'.($event->changer === null ? '_none' : ''), ['name' => $event->changer?->display_name, 'what' => \Forumwright\Calendar\Making\Waiting::says($event)]) }}</b> {{ __('calendar::make.since_help') }}</span><form method="post" action="{{ route('calendar.fine', $event->id) }}">@csrf<input type="hidden" name="mark" value="{{ $mark }}"><x-fw::button type="submit" size="small">{{ __('calendar::make.do_fine') }}</x-fw::button></form></div>@endif
<section class="fw-card cal-host" aria-label="{{ __('calendar::make.hosts') }}"><p><x-fw::icon name="shield" size="20" /><span>
        <b>{{ $looks ? ($event->user === null ? __('calendar::make.suggested_none') : __('calendar::make.suggested', ['name' => $event->user->display_name])) : ($event->asked_at !== null ? __('calendar::make.waits_line') : ($event->refused !== null ? __('calendar::make.refused_line') : null)) ?? ($event->draft ? __('calendar::make.draft_line') : (! $runs ? __('calendar::make.you_can_change') : ($others->isEmpty() ? __('calendar::make.you_run_it') : __('calendar::make.you_run_it_with', ['names' => $others->count() === 1 ? $others[0] : __('calendar::messages.rule.and', ['days' => $others->slice(0, -1)->implode(', '), 'last' => $others->last()])])))) }}</b>
        @if ($looks || $event->asked_at !== null)<small>{{ __($looks ? 'calendar::make.suggested_help' : 'calendar::make.waits_help') }}</small>@elseif ($event->refused !== null)@if ($event->refused !== '')<span class="cal-why">{{ $event->refused }}</span>@endif<small>{{ __('calendar::make.refused_help') }}</small>
        @elseif ($card->unanswered > 0)<button type="button" class="cal-tl" data-cal-open="cal-people">{{ trans_choice('calendar::going.unanswered', $card->unanswered, ['count' => $words->number($card->unanswered)]) }}</button>@elseif ($held)<small>{{ __('calendar::talk.held') }}</small>@elseif ($runs && $others->isNotEmpty())<small>{{ __('calendar::make.can_all_change') }}</small>@endif</span></p>
    <div class="cal-acts">
        @if ($event->draft && $mayPublish && ($freely || $event->asked_at === null))<form method="post" action="{{ route('calendar.publish', $event->id) }}">@csrf<input type="hidden" name="mark" value="{{ $mark }}"><x-fw::button type="submit">{{ __('calendar::make.'.($freely ? 'publish' : 'do_ask')) }}</x-fw::button></form>@endif
        @if ($looks)<x-fw::button look="ghost" icon="undo" data-cal-open="cal-refuse">{{ __('calendar::make.do_no') }}</x-fw::button>@endif
        <x-fw::button :look="$event->draft ? 'ghost' : 'primary'" icon="edit" :href="route('calendar.change', ['event' => $event->id, 'day' => $day])">{{ __('calendar::make.do_change') }}</x-fw::button>
        @if ($event->signup && ! $event->draft && ! $off && $card->names)<x-fw::button look="ghost" icon="plus" data-cal-open="cal-people">{{ __('calendar::going.add') }}</x-fw::button>@endif
        @if (! $event->draft && ! $off && ! $card->isOver && $card->numbers->going > 0)<x-fw::button look="ghost" icon="mail" data-cal-open="cal-write">{{ __('calendar::tell.write') }}</x-fw::button>@endif
        @if ($mayOpen)<form method="post" action="{{ route('calendar.discuss', $event->id) }}">@csrf<x-fw::button type="submit" look="ghost" icon="chat">{{ __('calendar::talk.open') }}</x-fw::button></form>@endif
        @if ($event->draft || $event->canceled_at !== null)<x-fw::button look="quiet" icon="trash" data-cal-open="cal-delete">{{ __('calendar::make.do_delete') }}</x-fw::button>@endif
        @if ($off)<form method="post" action="{{ route('calendar.back', ['event' => $event->id, 'day' => $day]) }}">@csrf<x-fw::button type="submit" look="ghost" icon="undo">{{ __('calendar::make.do_back') }}</x-fw::button></form>
        @elseif (! $event->draft)<x-fw::button look="quiet" icon="calendar:ban" data-cal-open="cal-cancel">{{ __('calendar::make.do_cancel') }}</x-fw::button>@endif
    </div></section>
@error('words')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
@if (! $event->draft && ! $off && ! $card->isOver && $card->numbers->going > 0)
    <dialog class="cal-dialog cal-ask" id="cal-write" aria-labelledby="cal-write-title"><form method="post" action="{{ route('calendar.write', ['event' => $event->id, 'day' => $day]) }}" class="cal-look-in">@csrf
        <h2 class="cal-h2" id="cal-write-title" tabindex="-1">{{ __('calendar::tell.write_title') }}</h2>
        <p class="cal-muted">{{ __('calendar::tell.write_help') }}</p>
        <x-fw::field :label="__('calendar::tell.write_words')" name="words"><x-fw::textarea id="cal-words" rows="4" maxlength="500" required /></x-fw::field>
        <div class="cal-acts"><x-fw::button look="quiet" data-cal-close>{{ __('calendar::make.back') }}</x-fw::button><x-fw::button type="submit">{{ trans_choice('calendar::tell.write_do', $card->numbers->going, ['count' => $words->number($card->numbers->going)]) }}</x-fw::button></div></form></dialog>
@endif
@if ($looks)
    <dialog class="cal-dialog cal-ask" id="cal-refuse" aria-labelledby="cal-refuse-title"><form method="post" action="{{ route('calendar.refuse', $event->id) }}" class="cal-look-in">@csrf
        <h2 class="cal-h2" id="cal-refuse-title" tabindex="-1">{{ __('calendar::make.refuse_title', ['title' => $o->title()]) }}</h2>
        <p class="cal-muted">{{ __('calendar::make.refuse_help') }}</p>
        <x-fw::field :label="__('calendar::make.refuse_why')" name="why"><x-fw::textarea id="cal-refuse-why" rows="3" maxlength="500" /></x-fw::field>
        <div class="cal-acts"><x-fw::button look="quiet" data-cal-close>{{ __('calendar::make.back') }}</x-fw::button><x-fw::button type="submit">{{ __('calendar::make.refuse_do') }}</x-fw::button></div></form></dialog>
@endif
@if (! $off && ! $event->draft)
    <dialog class="cal-dialog cal-ask" id="cal-cancel" aria-labelledby="cal-cancel-title"><form method="post" action="{{ route('calendar.cancel', ['event' => $event->id, 'day' => $day]) }}" class="cal-look-in">@csrf<input type="hidden" name="mark" value="{{ $mark }}">
        <h2 class="cal-h2" id="cal-cancel-title" tabindex="-1">{{ __('calendar::make.cancel_title', ['title' => $o->title()]) }}</h2>
        <p class="cal-muted">{{ __('calendar::make.cancel_help') }}</p>
        @if ($several)<fieldset class="cal-scope"><legend>{{ __('calendar::make.cancel_which') }}</legend>@foreach (['one', 'following', 'all'] as $s)<label><input type="radio" name="scope" value="{{ $s }}" @checked($s === 'one')><i></i><span><b>{{ __('calendar::make.'.$s, ['day' => $on]) }}</b></span></label>@endforeach</fieldset>@endif
        <x-fw::field :label="__('calendar::make.cancel_why')" name="why"><x-fw::textarea id="cal-why" rows="3" maxlength="500" /></x-fw::field>
        @if ($card->numbers->going > 0)<p class="cal-note"><x-fw::icon name="users" size="19" /><span>{{ trans_choice('calendar::going.only_number', $card->numbers->going, ['count' => $words->number($card->numbers->going)]) }}</span></p>@endif
        <div class="cal-acts"><x-fw::button look="quiet" data-cal-close>{{ __('calendar::make.cancel_keep') }}</x-fw::button><x-fw::button type="submit" look="danger">{{ __('calendar::make.cancel_do') }}</x-fw::button></div></form></dialog>
@endif
@if ($event->draft || $event->canceled_at !== null)
    <dialog class="cal-dialog cal-ask" id="cal-delete" aria-labelledby="cal-delete-title"><form method="post" action="{{ route('calendar.delete', $event->id) }}" class="cal-look-in">@csrf @method('delete')
        <h2 class="cal-h2" id="cal-delete-title" tabindex="-1">{{ __('calendar::make.delete_title', ['title' => $o->title()]) }}</h2>
        <p class="cal-muted">{{ __('calendar::make.delete_help') }}</p>
        <div class="cal-acts"><x-fw::button look="quiet" data-cal-close>{{ __('calendar::make.cancel_keep') }}</x-fw::button><x-fw::button type="submit" look="danger">{{ __('calendar::make.do_delete') }}</x-fw::button></div></form></dialog>
@endif
