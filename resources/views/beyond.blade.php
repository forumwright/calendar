{{-- "Not found" for a day that a visitor's calendar doesn't reach. $early: before it begins, and not after it ends; $month: where that is --}}
@php $says = 'calendar::messages.beyond_'.($early ? 'early' : 'late'); @endphp
@extends('forumwright::layouts.app', ['title' => __($says), 'noindex' => true, 'wide' => true, 'canonical' => route('calendar.index')])
@include('calendar::files')

@section('content')
<div class="calendar"><div class="fw-card cal-nothing"><x-fw::icon name="calendar" size="34" /><h1 class="cal-h2">{{ __($says) }}</h1><p>{{ __($says.'_help', ['month' => $month]) }}</p>
    <p class="cal-ways"><x-fw::button :href="route('calendar.index')">{{ __('calendar::messages.beyond_open') }}</x-fw::button>
        <x-fw::button :href="route('login')" look="ghost">{{ __('calendar::going.sign_in') }}</x-fw::button></p></div></div>
@endsection
