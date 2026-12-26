@extends('forumwright::layouts.app', [
    'title' => $spot->view === 'month' || $spot->view === 'week' || $spot->view === 'day' ? $label.' · '.__('calendar::messages.title') : __('calendar::messages.title'),
    'description' => __('calendar::messages.about'), 'wide' => true, 'canonical' => route('calendar.index'),
    // There's no end to a calendar's pages. The events are what a search engine should have, and this one address leads to them.
    'noindex' => ! request()->routeIs('calendar.index') || request()->query() !== [],
])

@include('calendar::files')

@section('content')
<div class="calendar" data-calendar="{{ route('calendar.index') }}" data-cal-title="{{ $label }}">@include('calendar::body')</div>
@if ($quick)<dialog class="cal-dialog cal-quick-dialog" id="cal-quick" aria-labelledby="cal-quick-title" data-cal-days="{{ $reader->today }}"><livewire:forumwright-calendar-quick lazy /></dialog>@endif
<div class="cal-toast" role="status" data-cal-toast="{{ __('calendar::make.on_calendar') }}" hidden><x-fw::icon name="check" size="22" /><p><b></b><small>{{ __('calendar::make.on_calendar') }}</small></p><a class="cal-tl" href="">{{ __('calendar::make.open') }}</a><button type="button" class="cal-round" aria-label="{{ __('calendar::messages.close') }}"><x-fw::icon name="close" size="18" /></button></div>
@endsection
