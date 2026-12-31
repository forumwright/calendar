@php
    use Forumwright\Calendar\Dates\Day;
    $category = $categories->get($event->category_id);
    $off = $o->isCanceled();
    $all = $event->canceled_at !== null || $o->time->canceled_at !== null; // the event or all later dates, and not only this one
    $by = $event->canceled_at !== null ? [$event->canceled_by, $event->canceled_at] : ($o->time->canceled_at !== null ? [$o->time->canceled_by, $o->time->canceled_at] : [$o->own?->canceled_by, $o->own?->canceled_at]);
    $who = $off && $by[0] !== null ? \Forumwright\Models\User::query()->active()->find($by[0])?->display_name : null;
    [$place, $link] = [$o->get('place'), $o->get('link')];
    $inside = $runs || $looks || $since || $card->isIn(); // whoever is on the waiting list isn't yet; the team reads what it says yes to
    $placeOpen = ! $o->get('place_hidden') || $inside;
    $linkOpen = $o->get('link_hidden') === false || $inside;
    $signup = $event->signup && ! $event->draft;
    // An address stands as people write it: its first part is what the place is called.
    $address = $place === null ? [] : array_map('trim', explode(',', $place, 2));
@endphp
@extends('forumwright::layouts.app', ['title' => $o->title(), 'description' => ($event->line ? $event->line.' ' : '').$words->when($o), 'wide' => true, 'canonical' => $canonical, 'ogType' => 'article', 'noindex' => $event->draft || $event->group_id !== null && $event->group?->isPrivate()])

@include('calendar::files')
@push('head')
    @if (! $event->draft && ($event->group_id === null || ! $event->group?->isPrivate()))<script type="application/ld+json">{!! \Forumwright\Calendar\Look\ForSearch::event($o, $placeOpen && ! $o->get('place_hidden')) !!}</script>@endif
@endpush

@section('content')
<div class="calendar" data-calendar-event style="{{ $categories->color($event) }}">
    <a class="cal-back" href="{{ $o->first <= $far ? route('calendar.view', ['view' => 'month', 'on' => substr(Day::text($o->first), 0, 7)]) : route('calendar.index') }}"><x-fw::icon name="chevron-left" size="17" />{{ __('calendar::messages.title') }}</a>
    <article class="fw-card cal-event">
        <header @class(['cal-cover', 'is-off' => $off])>{{ $art->of($event, $categories, false) }}
            <div class="cal-cover-in">@include('calendar::parts.tile', ['day' => $o->first, 'big' => true, 'occurs' => $o])
                <div><p class="cal-kinds">@if ($category)<span class="cal-kind">{{ $category->name }}</span>@endif @if ($event->group)<a class="cal-kind" href="{{ \Forumwright\Calendar\Pages\InGroup::url($event->group) }}"><x-fw::icon name="users" size="14" />{{ $event->group->name }}</a>@endif @if ($event->draft)<span class="cal-kind is-draft"><x-fw::icon name="edit" size="14" />{{ __('calendar::make.draft') }}</span>@elseif ($o->isOn($reader->now))<span class="cal-live"><i></i>{{ __('calendar::messages.now') }}</span>@endif @if ($signup && $card->isOver && ! $off && $card->numbers->going > 0)<span class="cal-kind"><x-fw::icon name="check" size="14" />{{ trans_choice('calendar::going.were_there', $card->numbers->going, ['count' => $words->number($card->numbers->going)]) }}</span>@endif @if ($off)<span class="cal-kind is-bad"><x-fw::icon name="calendar:ban" size="14" />{{ __('calendar::messages.canceled') }}</span>@endif</p>
                    <h1 dir="auto">{{ $o->title() }}</h1></div></div>
        </header>
        @if ($o->isOn($reader->now))
            <div class="cal-on"><span><b>{{ __('calendar::messages.on_now') }}</b><small>@if ($card->numbers->going > 0){{ trans_choice('calendar::going.there_now', $card->numbers->going, ['count' => $words->number($card->numbers->going)]) }} · @endif@include('calendar::parts.until')</small></span>@if ($link !== null && $linkOpen)<x-fw::button icon="video" :href="$link" target="_blank" rel="noopener noreferrer">{{ __('calendar::messages.go_there') }}</x-fw::button>@endif</div>
        @endif
        @if ($off)
            <div class="cal-bad is-wide"><x-fw::icon name="calendar:ban" size="21" /><div><p><b>{{ __('calendar::messages.canceled'.($all ? '' : '_date').($who === null ? '_on' : '_by'), ['name' => $who, 'day' => $words->ago($by[1]->getTimestamp())]) }}</b></p>@if ($o->why())<p>{{ $o->why() }}</p>@endif</div></div>
        @elseif ($o->moved)
            <div class="cal-moved"><x-fw::icon name="info" size="21" /><p>{{ $words->moved($o) }}</p></div>
        @endif
        <dl class="cal-facts">
            <div><x-fw::icon name="clock" size="21" /><dt>{{ __('calendar::messages.when') }}</dt><dd>
                @include('calendar::parts.when', ['lines' => true])</dd></div>
            @if ($place !== null || $o->isOnline() || $o->placeComes($reader->now))<div><x-fw::icon :name="$place === null && $o->isOnline() ? 'video' : 'pin'" size="21" /><dt>{{ __('calendar::messages.where') }}</dt><dd>
                @if ($place !== null && $placeOpen)<b>{{ $address[0] }}</b>@isset($address[1])<span>{{ $address[1] }}</span>@endisset @if ($o->get('place_hidden'))<small>{{ __('calendar::messages.hidden_hosts') }} @if ($mayChange && $o->get('area') !== null){{ __('calendar::make.area_seen', ['area' => $o->get('area')]) }}@endif</small>@endif<a href="https://www.openstreetmap.org/search?query={{ rawurlencode($place) }}" data-cal-maps="{{ $place }}" target="_blank" rel="noopener noreferrer">{{ __('calendar::messages.maps') }}</a>
                    @if ($o->isOnline())<span class="cal-also">{{ __('calendar::messages.also_online') }}@if ($link !== null && ! $linkOpen) {{ __('calendar::messages.link_hidden') }}@endif</span>@if ($link !== null && $linkOpen)<a href="{{ $link }}" target="_blank" rel="noopener noreferrer nofollow">{{ \Illuminate\Support\Str::limit(preg_replace('~^https?://(www\.)?~i', '', $link), 40) }}</a>@endif @endif
                @elseif ($place !== null)<b>{{ $o->get('area') ?? __('calendar::messages.address_hidden') }}</b>@if ($o->get('area') !== null)<span>{{ __('calendar::messages.address_hidden') }}</span>@endif
                @elseif ($link !== null)<b>{{ __('calendar::messages.online') }}</b>@if ($linkOpen)<a href="{{ $link }}" target="_blank" rel="noopener noreferrer nofollow">{{ \Illuminate\Support\Str::limit(preg_replace('~^https?://(www\.)?~i', '', $link), 40) }}</a>@if ($o->get('link_hidden') !== false)<small>{{ __('calendar::messages.hidden_hosts') }}</small>@endif @else<span>{{ __('calendar::messages.link_hidden') }}</span>@endif
                @elseif ($o->isOnline())<b>{{ __('calendar::messages.online') }}</b><span>{{ __('calendar::messages.link_later') }}</span>
                @else<b>{{ __('calendar::messages.place_later') }}</b>@endif</dd></div>@endif
            @if ($event->hosts->isNotEmpty() || $event->came === null)<div><x-fw::icon :name="$event->hosts->count() > 1 ? 'users' : 'user'" size="21" /><dt>{{ trans_choice('calendar::messages.host', max(1, $event->hosts->count())) }}</dt><dd class="cal-hosts">
                @forelse ($event->hosts as $host)<a href="{{ $host->profileUrl() }}"><x-fw::avatar :member="$host" size="30" alt="" /><b>{{ $host->display_name }}</b></a>@empty<span>{{ __('calendar::messages.no_host') }}</span>@endforelse</dd></div>@endif
        </dl>
    </article>
    @includeWhen($elsewhere !== [], 'calendar::parts.elsewhere')
    @includeWhen($since, 'calendar::parts.since', ['done' => false])
    @includeWhen($mayChange && ! $looks, 'calendar::parts.hosts')
    @if ($clocks && ! $off)
        <div class="cal-clocks"><x-fw::icon name="clock" size="22" /><p><b>{{ __('calendar::messages.'.($clocks['early'] ? 'earlier' : 'later'), ['is' => $clocks['is'] === 0 ? __('calendar::messages.midnight') : $words->clock($clocks['is']), 'was' => $clocks['was'] === 0 ? __('calendar::messages.midnight') : $words->clock($clocks['was'])]) }}</b>
            {{ __('calendar::messages.clocks_'.$clocks['who'], ['here' => \Forumwright\Calendar\Reader::city($reader->zone), 'there' => \Forumwright\Calendar\Reader::city((string) $o->when->zone), 'time' => $words->clock((int) $o->when->from)]) }}</p></div>
    @endif
    @includeWhen($talk !== null && $talk->pictures !== [], 'calendar::talk.pictures')
    @php $beside = $event->line || $event->body || ($next !== [] && ! $all) || $talk !== null; @endphp
    @php $own = ! $off && ! $event->draft && ! $card->isOver; @endphp
    @if ($signup)<div @class(['cal-two', 'is-alone' => ! $beside])><aside class="cal-col">@include('calendar::going.signup')@includeWhen($own, 'calendar::feed.own')</aside>@endif
    @if ($beside)<div class="cal-col">
    @if ($event->line || $event->body)
        <section class="fw-card cal-body">@if ($event->line)<p class="cal-lead" dir="auto">{{ $event->line }}</p>@endif @if ($event->body)<div class="fw-prose">{!! $event->body !!}</div>@endif</section>
    @endif
    @if ($next !== [] && ! $all)
        @php $rule = $o->time->unit !== null ? $o->time : $event->times->last(fn ($t) => $t->unit !== null); @endphp
        <section class="fw-card cal-dates"><h2 class="cal-h3"><x-fw::icon name="calendar:repeat" size="19" />{{ $rule === null ? __('calendar::messages.all_dates') : $words->rule($rule->when()->rule, $rule->first_on) }}</h2>
            <ul>@foreach ($next as $n)<li><a href="{{ $n->url() }}" @if (! $reader->own && ! $n->isWhole()) data-cal-spoken="{{ $n->start }}" data-cal-zone="{{ $reader->zone }}" @endif @if ($n->day === $o->day) aria-current="page" @endif @php $says = $n->isCanceled() ? __('calendar::messages.canceled') : ($n->moved ? __('calendar::messages.moved') : ($n->isWhole() ? '' : $words->clock((int) $n->from))); $comes = ($said[\Forumwright\Calendar\Going\Crowd::key($n)] ?? null)?->comes() && ! $n->isCanceled(); $plan = $n->planned($reader->zone); $other = array_map(fn ($w) => __('calendar::messages.other_'.$w), array_intersect(['title', 'place'], [...$n->unlike($plan), ...$plan->unlike($o->planned($reader->zone))])); @endphp aria-label="{{ implode(', ', [$words->long($n->first).' '.($comes && ! $n->moved ? __('calendar::going.going').', '.$says : $says.($comes ? ', '.__('calendar::going.going') : '')), ...$other]) }}">@include('calendar::parts.tile', ['day' => $n->first, 'big' => false, 'occurs' => $n])@if ($comes && ! $n->moved)<small class="is-going"><x-fw::icon name="check" size="12" />{{ __('calendar::going.going') }}</small>@else<small @if (! $reader->own && ! $n->isCanceled() && ! $n->moved && ! $n->isWhole()) data-cal-clock="{{ $n->start }}" @endif>{{ $says === '' ? "\u{a0}" : $says }}</small>@endif @foreach ($other as $w)<small>{{ $w }}</small>@endforeach</a></li>@endforeach</ul></section>
    @endif
    @includeWhen($talk !== null, 'calendar::talk.said')
    </div>@endif
    @if ($signup)</div>@else @includeWhen($own, 'calendar::feed.own') @endif
    {{-- Whoever decides about it comes to the buttons after they've read it. --}}
    @includeWhen($since, 'calendar::parts.since', ['done' => true])
    @includeWhen($looks, 'calendar::parts.hosts')
    <p class="cal-said" role="status" data-cal-aloud></p>
    {{ $art->all() }}
</div>
{{-- Outside of what changes with an answer: a box that's moved in the page isn't a box anymore, it lies in the text and Back leaves the page. --}}
@if ($signup && ! $o->isCanceled() && $card->names)<dialog class="cal-dialog cal-people-box" id="cal-people" aria-labelledby="cal-people-title"><livewire:forumwright-calendar-people lazy :event="$event->id" :day="Day::text($o->day)" /></dialog>@endif
@endsection
