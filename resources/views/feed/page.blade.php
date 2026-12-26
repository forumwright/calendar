@extends('forumwright::layouts.app', ['title' => __('calendar::feed.subscribe'), 'noindex' => true])

@include('calendar::files')

@section('content')
<div class="calendar cal-people-page"><a class="cal-back" href="{{ route('calendar.index') }}"><x-fw::icon name="chevron-left" size="17" />{{ __('calendar::messages.title') }}</a>
    <section class="fw-card">@include('calendar::feed.subscribe', ['box' => false])</section></div>
@endsection
