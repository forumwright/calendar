@extends('forumwright::layouts.app', ['title' => __('calendar::going.who').': '.$o->title(), 'noindex' => true])

@include('calendar::files')

@section('content')
<div class="calendar cal-people-page"><a class="cal-back" href="{{ $o->url() }}"><x-fw::icon name="chevron-left" size="17" />{{ $o->title() }}</a>
    <section class="fw-card"><livewire:forumwright-calendar-people :event="$o->event->id" :day="$day" /></section></div>
@endsection
