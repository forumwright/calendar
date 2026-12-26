{{-- A card in the member's settings, above what they're notified of. --}}
@php
    use Forumwright\Calendar\Telling\Reminders;
    $me = auth()->user();
    $hears = (bool) \Illuminate\Support\Facades\DB::table('forumwright_calendar_members')->where('user_id', $me->id)->value('new_events');
@endphp
@push('head')<link rel="stylesheet" href="{{ \Forumwright\Calendar\Pages\FilesController::url('look') }}">@endpush
<section class="fw-card calendar cal-usual" id="cal-remind" aria-labelledby="cal-usual-title"><form method="post" action="{{ route('calendar.usual') }}">@csrf
    <h2 class="cal-h3" id="cal-usual-title">{{ __('calendar::tell.remind') }}</h2>
    @include('calendar::telling.leads', ['leads' => Reminders::of($me)])
    <p class="cal-muted cal-fine">{{ __('calendar::tell.remind_help') }} {{ __('calendar::tell.ten') }}</p>
    <x-fw::switch :label="__('calendar::tell.hear')" :help="__('calendar::tell.hear_help')" name="new" :checked="$hears" />
    <div><x-fw::button type="submit">{{ __('calendar::tell.save') }}</x-fw::button></div></form></section>
