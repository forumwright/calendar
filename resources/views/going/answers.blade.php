{{-- Will you be there? $o, $card, and $short in the short look: then only that comes back. --}}
@php
    $state = $card->said?->state();
    $mine = $card->said?->says();
    $full = $o->event->places !== null && $state !== 'going' && ($card->numbers->waiting > 0 || $card->numbers->going >= $o->event->places);
    // Whoever waits, or could: the list comes first. "Can't go" is always possible.
    $buttons = $state === 'waiting' ? ['going' => 'on_list', 'no' => 'no'] : ($full ? ($o->event->waits ? ['going' => 'join_list', 'no' => 'no'] : ['maybe' => 'maybe', 'no' => 'no']) : ['going' => 'going', 'maybe' => 'maybe', 'no' => 'no']);
    if (! $card->isOpen) { $buttons = in_array($state, ['going', 'waiting', 'maybe'], true) ? [$state === 'maybe' ? 'maybe' : 'going' => $state === 'waiting' ? 'on_list' : $state, 'no' => 'no'] : []; }
    if ($mine === 'asked') { $buttons = $card->isOpen || $state === 'going' ? ['going' => 'going', 'no' => 'no'] : ['no' => 'no']; } // a host added them: yes or no?
    if ($mine === 'off_list') { $buttons = []; }
    $icons = ['going' => 'check', 'maybe' => 'help', 'no' => 'close', 'on_list' => 'calendar:hourglass', 'join_list' => 'calendar:hourglass'];
@endphp
@if ($buttons !== [])
<form method="post" action="{{ route('calendar.answer', ['event' => $o->event->id, 'day' => \Forumwright\Calendar\Dates\Day::text($o->day)]) }}" @class(['cal-answers', 'is-list' => isset($buttons['going']) && $buttons['going'] !== 'going']) role="group" aria-label="{{ __('calendar::going.group') }}" data-cal-answer>@csrf
    @isset($short)<input type="hidden" name="short" value="1">@endisset
    @foreach ($buttons as $answer => $says)<button type="submit" name="answer" value="{{ $answer }}" class="is-{{ $says }}" data-cal-key="{{ $answer }}" aria-pressed="{{ $mine === $answer || ($mine === 'waiting' && $answer === 'going') ? 'true' : 'false' }}"><x-fw::icon :name="$icons[$says]" size="17" />{{ __('calendar::going.'.$says) }}</button>@endforeach
</form>
@endif
