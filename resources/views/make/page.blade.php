@php $says = $event === null ? __('calendar::make.new') : __('calendar::make.change'); @endphp
@extends('forumwright::layouts.app', ['title' => $says, 'noindex' => true, 'wide' => true])

@include('calendar::files')

@section('content')
<div class="calendar" data-calendar-event>
    <a class="cal-back" href="{{ $event === null ? route('calendar.index') : $event->url(\Forumwright\Calendar\Look\Spot::read($date)) }}"><x-fw::icon name="chevron-left" size="17" />{{ $event === null ? __('calendar::messages.title') : $event->title }}</a>
    <h1 class="cal-h1">{{ $says }}</h1>
    <livewire:forumwright-calendar-form :event="$event?->id" :date="$date" :group="$group" :like="$like" />
</div>
@endsection
